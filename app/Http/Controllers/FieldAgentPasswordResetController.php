<?php

namespace App\Http\Controllers;

use App\Models\FieldAgent;
use App\Services\SMSService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class FieldAgentPasswordResetController extends Controller
{
    /**
     * Display the forgot password mobile number page.
     */
    public function showForgotPassword(): View
    {
        return view('portals.field-agent.forgot-password');
    }

    /**
     * Validate the registered mobile number and send an OTP.
     */
    public function sendOtp(Request $request, SMSService $smsService): RedirectResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'regex:/^[0-9]{10}$/'],
        ], [
            'mobile.required' => 'Please enter your registered mobile number.',
            'mobile.regex' => 'Mobile number must contain exactly 10 digits.',
        ]);

        $mobile = $validated['mobile'];

        // Save mobile in session for the OTP verification page.
        $request->session()->put('field_agent_password_mobile', $mobile);

        // Only active Field Agents with a matching registered mobile are eligible.
        $agents = FieldAgent::where('contact_number', $mobile)
            ->where('status', 'active')
            ->get();

        // Use a generic response to avoid revealing whether an account exists.
        if ($agents->count() !== 1) {
            return redirect()
                ->route('field-agent.password.otp')
                ->with('status', 'If an eligible account exists, an OTP will be sent to its registered mobile number.');
        }

        $agent = $agents->first();

        $reset = DB::table('field_agent_password_resets')
            ->where('field_agent_id', $agent->id)
            ->first();

        // Enforce a 60-second resend cooldown.
        if ($reset && $reset->last_sent_at) {
            $lastSentAt = \Illuminate\Support\Carbon::parse($reset->last_sent_at);

            if ($lastSentAt->addSeconds(60)->isFuture()) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'mobile' => 'Please wait 60 seconds before requesting another OTP.',
                    ]);
            }
        }

        // Generate a cryptographically secure six-digit OTP.
        $otp = (string) random_int(100000, 999999);

        $message = "Dear User, your OTP for mobile verification on UNICEF Youthhub Partner App is {$otp}. This OTP is sent by Inverted Mushrooms (DLT registered entity). Do not share it with anyone. - YUTPAT";
        try {
            // Send OTP to the registered 10-digit mobile number.
            $smsResponse = $smsService->sendSMS('91' . $mobile, $message);

            if (
                !($smsResponse['success'] ?? false) ||
                !isset($smsResponse['response']['ErrorCode']) ||
                (string) $smsResponse['response']['ErrorCode'] !== '000'
            ) {
                throw new \RuntimeException(
                    'SMS Gateway rejected the OTP message: ' .
                    ($smsResponse['response']['ErrorMessage'] ?? 'Unknown gateway error')
                );
            }

            // Store only the hashed OTP after the SMS request succeeds.
            DB::table('field_agent_password_resets')->updateOrInsert(
                ['field_agent_id' => $agent->id],
                [
                    'mobile' => $mobile,
                    'otp_hash' => Hash::make($otp),
                    'expires_at' => now()->addMinutes(5),
                    'last_sent_at' => now(),
                    'attempts' => 0,
                    'verified_at' => null,
                    'reset_token_hash' => null,
                    'reset_token_expires_at' => null,
                    'created_at' => $reset?->created_at ?? now(),
                    'updated_at' => now(),
                ]
            );

            return redirect()
                ->route('field-agent.password.otp')
                ->with('status', 'If an eligible account exists, an OTP will be sent to its registered mobile number.');

        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput()
                ->withErrors([
                    'mobile' => 'Unable to send OTP right now. Please try again later.',
                ]);
        }
    }

    /**
     * Display the OTP verification page.
     */
    public function showVerifyOtp(Request $request): View|RedirectResponse
    {
        $mobile = $request->session()->get('field_agent_password_mobile');

        if (!$mobile) {
            return redirect()
                ->route('field-agent.password.request')
                ->withErrors([
                    'mobile' => 'Please enter your registered mobile number first.',
                ]);
        }

        return view('portals.field-agent.verify-otp', [
            'mobile' => $mobile,
        ]);
    }

    /**
     * Verify the OTP and create a short-lived password reset token.
     */
    public function verifyOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $mobile = $request->session()->get('field_agent_password_mobile');

        if (!$mobile) {
            return redirect()->route('field-agent.password.request');
        }

        $agents = FieldAgent::where('contact_number', $mobile)
            ->where('status', 'active')
            ->get();

        if ($agents->count() !== 1) {
            return back()->withErrors([
                'otp' => 'Invalid or expired OTP. Please request a new OTP.',
            ]);
        }

        $agent = $agents->first();

        $reset = DB::table('field_agent_password_resets')
            ->where('field_agent_id', $agent->id)
            ->where('mobile', $mobile)
            ->first();

        if (
            !$reset ||
            $reset->verified_at ||
            !$reset->expires_at ||
            now()->greaterThan(\Illuminate\Support\Carbon::parse($reset->expires_at)) ||
            $reset->attempts >= 5
        ) {
            return back()->withErrors([
                'otp' => 'Invalid or expired OTP. Please request a new OTP.',
            ]);
        }

        // Count each OTP verification attempt.
        DB::table('field_agent_password_resets')
            ->where('id', $reset->id)
            ->increment('attempts');

        if (!Hash::check($validated['otp'], $reset->otp_hash)) {
            return back()->withErrors([
                'otp' => 'The OTP you entered is incorrect.',
            ]);
        }

        // Generate a one-time reset token after successful OTP verification.
        $resetToken = Str::random(64);

        DB::table('field_agent_password_resets')
            ->where('id', $reset->id)
            ->update([
                'verified_at' => now(),
                'reset_token_hash' => Hash::make($resetToken),
                'reset_token_expires_at' => now()->addMinutes(10),
                'updated_at' => now(),
            ]);

        // Regenerate the session after successful OTP verification.
        $request->session()->regenerate();

        $request->session()->put([
            'field_agent_password_reset_id' => $reset->id,
            'field_agent_password_reset_token' => $resetToken,
        ]);

        return redirect()->route('field-agent.password.reset');
    }

    /**
     * Display the new password form after successful OTP verification.
     */
    public function showResetPassword(Request $request): View|RedirectResponse
    {
        $reset = $this->getValidResetRecord($request);

        if (!$reset) {
            return redirect()
                ->route('field-agent.password.request')
                ->withErrors([
                    'mobile' => 'Your password reset session has expired. Please start again.',
                ]);
        }

        return view('portals.field-agent.reset-password');
    }

    /**
     * Validate the reset token and update the Field Agent password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $reset = $this->getValidResetRecord($request);

        if (!$reset) {
            return redirect()
                ->route('field-agent.password.request')
                ->withErrors([
                    'mobile' => 'Your password reset session has expired. Please start again.',
                ]);
        }

        DB::transaction(function () use ($reset, $validated, $request): void {

            $agent = FieldAgent::findOrFail($reset->field_agent_id);

            // The FieldAgent model's hashed cast securely hashes this password.
            $agent->password = $validated['password'];

            // Rotate remember token to invalidate existing remember-me tokens.
            $agent->setRememberToken(Str::random(60));

            $agent->save();

            // Delete the used reset record so the token cannot be reused.
            DB::table('field_agent_password_resets')
                ->where('id', $reset->id)
                ->delete();
        });

        // Clear password reset session data.
        $request->session()->forget([
            'field_agent_password_mobile',
            'field_agent_password_reset_id',
            'field_agent_password_reset_token',
        ]);

        $request->session()->regenerate();

        return redirect()
            ->route('field-agent.login')
            ->with('status', 'Your password has been changed successfully. Please log in with your new password.');
    }

    /**
     * Retrieve and validate the current password reset session.
     */
    private function getValidResetRecord(Request $request): ?object
    {
        $resetId = $request->session()->get('field_agent_password_reset_id');
        $resetToken = $request->session()->get('field_agent_password_reset_token');

        if (!$resetId || !$resetToken) {
            return null;
        }

        $reset = DB::table('field_agent_password_resets')
            ->where('id', $resetId)
            ->whereNotNull('verified_at')
            ->whereNotNull('reset_token_hash')
            ->first();

        if (
            !$reset ||
            !$reset->reset_token_expires_at ||
            now()->greaterThan(\Illuminate\Support\Carbon::parse($reset->reset_token_expires_at)) ||
            !Hash::check($resetToken, $reset->reset_token_hash)
        ) {
            return null;
        }

        return $reset;
    }
}
