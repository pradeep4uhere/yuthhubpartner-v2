<?php

namespace App\Http\Controllers;

use App\Services\SMSService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class FieldAgentMpinResetController extends Controller
{
    /**
     * Show the MPIN reset request page for the authenticated Field Agent.
     */
    public function showRequest()
    {
        $agent = Auth::guard('field_agent')->user();

        if (!$agent || !$agent->contact_number) {
            return redirect()
                ->route('field-agent.mpin.verify')
                ->with('error', 'Registered mobile number is not available.');
        }

        $mobile = (string) $agent->contact_number;

        return view('portals.field-agent.mpin-reset-request', [
            'maskedMobile' => $this->maskMobile($mobile),
        ]);
    }

    /**
     * Send an OTP to the Field Agent's registered mobile number.
     */
    public function sendOtp(Request $request, SMSService $smsService)
    {
        $agent = Auth::guard('field_agent')->user();

        if (!$agent || !preg_match('/^[6-9]\d{9}$/', (string) $agent->contact_number)) {
            return back()->with('error', 'Valid registered mobile number is not available.');
        }

        $existing = DB::table('field_agent_mpin_resets')
            ->where('field_agent_id', $agent->id)
            ->first();

        if (
            $existing &&
            $existing->last_sent_at &&
            Carbon::parse($existing->last_sent_at)->addSeconds(60)->isFuture()
        ) {
            return back()->with(
                'error',
                'Please wait 60 seconds before requesting another OTP.'
            );
        }

        $mobile = (string) $agent->contact_number;
        $otp = (string) random_int(100000, 999999);

        $message = "Dear User, your OTP for mobile verification on UNICEF Youthhub Partner App is {$otp}. This OTP is sent by Inverted Mushrooms (DLT registered entity). Do not share it with anyone. - YUTPAT";

        try {
            $smsResult = $smsService->sendSMS('91' . $mobile, $message);

            $providerResponse = $smsResult['response'] ?? [];
            $errorCode = (string) ($providerResponse['ErrorCode'] ?? '');

            // Accept only provider-confirmed success codes configured in services.php.
            $successCodes = config('services.sms.success_codes', []);

            if (!in_array($errorCode, $successCodes, true)) {
                Log::warning('Field Agent MPIN OTP provider rejected the SMS.', [
                    'field_agent_id' => $agent->id,
                    'http_status' => $smsResult['http_status'] ?? null,
                    'provider_error_code' => $errorCode,
                ]);

                return back()->with(
                    'error',
                    'OTP could not be sent. Please contact support or try again later.'
                );
            }

            DB::table('field_agent_mpin_resets')->updateOrInsert(
                ['field_agent_id' => $agent->id],
                [
                    'mobile' => $mobile,
                    'otp_hash' => Hash::make($otp),
                    'expires_at' => Carbon::now()->addMinutes(10),
                    'last_sent_at' => Carbon::now(),
                    'attempts' => 0,
                    'verified_at' => null,
                    'reset_token_hash' => null,
                    'reset_token_expires_at' => null,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]
            );

            $request->session()->forget([
                'field_agent_mpin_reset_id',
                'field_agent_mpin_reset_token',
            ]);

            return redirect()
                ->route('field-agent.mpin.reset.otp')
                ->with('success', 'OTP sent successfully to your registered mobile number.');

        } catch (Throwable $e) {
            Log::error('Field Agent MPIN OTP sending failed.', [
                'field_agent_id' => $agent->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with(
                'error',
                'Something went wrong while sending OTP. Please try again.'
            );
        }
    }

    /**
     * Show the OTP verification page.
     */
    public function showVerifyOtp()
    {
        $agent = Auth::guard('field_agent')->user();

        $reset = DB::table('field_agent_mpin_resets')
            ->where('field_agent_id', $agent->id)
            ->first();

        if (
            !$reset ||
            !$reset->expires_at ||
            Carbon::parse($reset->expires_at)->isPast()
        ) {
            return redirect()
                ->route('field-agent.mpin.reset.request')
                ->with('error', 'Your OTP has expired. Please request a new OTP.');
        }

        return view('portals.field-agent.mpin-reset-verify-otp', [
            'maskedMobile' => $this->maskMobile($reset->mobile),
        ]);
    }

    /**
     * Verify the OTP and create a short-lived MPIN reset token.
     */
    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Please enter the OTP.',
            'otp.digits' => 'OTP must be exactly 6 digits.',
        ]);

        $agent = Auth::guard('field_agent')->user();

        $reset = DB::table('field_agent_mpin_resets')
            ->where('field_agent_id', $agent->id)
            ->first();

        if (
            !$reset ||
            !$reset->expires_at ||
            Carbon::parse($reset->expires_at)->isPast()
        ) {
            return redirect()
                ->route('field-agent.mpin.reset.request')
                ->with('error', 'OTP expired. Please request a new OTP.');
        }

        if ((int) $reset->attempts >= 5) {
            return redirect()
                ->route('field-agent.mpin.reset.request')
                ->with('error', 'Maximum OTP attempts reached. Please request a new OTP.');
        }

        DB::table('field_agent_mpin_resets')
            ->where('id', $reset->id)
            ->increment('attempts');

        if (!Hash::check($validated['otp'], $reset->otp_hash)) {
            return back()->withErrors([
                'otp' => 'Incorrect OTP. Please try again.',
            ]);
        }

        $plainToken = Str::random(64);

        DB::table('field_agent_mpin_resets')
            ->where('id', $reset->id)
            ->update([
                'verified_at' => Carbon::now(),
                'reset_token_hash' => Hash::make($plainToken),
                'reset_token_expires_at' => Carbon::now()->addMinutes(10),
                'updated_at' => Carbon::now(),
            ]);

        $request->session()->put([
            'field_agent_mpin_reset_id' => $reset->id,
            'field_agent_mpin_reset_token' => $plainToken,
        ]);

        $request->session()->regenerate();

        return redirect()->route('field-agent.mpin.reset.new');
    }

    /**
     * Show the form to create a new six-digit MPIN after OTP verification.
     */
    public function showResetMpin(Request $request)
    {
        $reset = $this->getVerifiedReset($request);

        if (!$reset) {
            return redirect()
                ->route('field-agent.mpin.reset.request')
                ->with('error', 'Please verify your OTP first.');
        }

        return view('portals.field-agent.mpin-reset-new');
    }

    /**
     * Update the Field Agent MPIN after validating the OTP reset token.
     */
    public function updateMpin(Request $request)
    {
        $validated = $request->validate([
            'mpin' => ['required', 'digits:6', 'confirmed'],
            'mpin_confirmation' => ['required', 'digits:6'],
        ], [
            'mpin.required' => 'Please enter your new MPIN.',
            'mpin.digits' => 'MPIN must be exactly 6 digits.',
            'mpin.confirmed' => 'MPIN confirmation does not match.',
        ]);

        $agent = Auth::guard('field_agent')->user();
        $reset = $this->getVerifiedReset($request);

        if (!$reset) {
            return redirect()
                ->route('field-agent.mpin.reset.request')
                ->with('error', 'Your reset session has expired. Please verify OTP again.');
        }

        DB::transaction(function () use ($agent, $reset, $validated) {
            $lockedReset = DB::table('field_agent_mpin_resets')
                ->where('id', $reset->id)
                ->lockForUpdate()
                ->first();

            if (
                !$lockedReset ||
                !$lockedReset->verified_at ||
                !$lockedReset->reset_token_expires_at ||
                Carbon::parse($lockedReset->reset_token_expires_at)->isPast()
            ) {
                throw ValidationException::withMessages([
                    'mpin' => 'Your reset session has expired. Please verify OTP again.',
                ]);
            }

            $sessionToken = session('field_agent_mpin_reset_token');

            if (
                !$sessionToken ||
                !$lockedReset->reset_token_hash ||
                !Hash::check($sessionToken, $lockedReset->reset_token_hash)
            ) {
                throw ValidationException::withMessages([
                    'mpin' => 'Invalid reset session. Please verify OTP again.',
                ]);
            }

            $agent->mpin_hash = $validated['mpin'];
            $agent->save();

            DB::table('field_agent_mpin_resets')
                ->where('id', $lockedReset->id)
                ->delete();
        });

        $request->session()->forget([
            'field_agent_mpin_reset_id',
            'field_agent_mpin_reset_token',
            'field_agent_mpin_pending',
        ]);

        $request->session()->regenerate();

        // OTP verification plus authenticated login completes the MPIN challenge.
        $request->session()->put('field_agent_mpin_verified', true);

        return redirect()
            ->route('field-agent.dashboard')
            ->with('success', 'Your MPIN has been reset successfully.');
    }

    /**
     * Retrieve the current authenticated Field Agent's valid OTP-verified reset.
     */
    private function getVerifiedReset(Request $request): ?object
    {
        $agent = Auth::guard('field_agent')->user();
        $resetId = $request->session()->get('field_agent_mpin_reset_id');
        $token = $request->session()->get('field_agent_mpin_reset_token');

        if (!$agent || !$resetId || !$token) {
            return null;
        }

        $reset = DB::table('field_agent_mpin_resets')
            ->where('id', $resetId)
            ->where('field_agent_id', $agent->id)
            ->first();

        if (
            !$reset ||
            !$reset->verified_at ||
            !$reset->reset_token_hash ||
            !$reset->reset_token_expires_at ||
            Carbon::parse($reset->reset_token_expires_at)->isPast() ||
            !Hash::check($token, $reset->reset_token_hash)
        ) {
            return null;
        }

        return $reset;
    }

    /**
     * Mask a mobile number while keeping its last four digits visible.
     */
    private function maskMobile(string $mobile): string
    {
        return 'XXXXXX' . substr($mobile, -4);
    }
}
