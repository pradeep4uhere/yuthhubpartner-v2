<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FieldAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FieldAgentImpersonationController extends Controller
{
    /**
     * Start an Admin-authorized Field Agent impersonation session.
     *
     * The Admin guard remains authenticated while the Field Agent guard
     * is authenticated as the selected active Field Agent.
     */
    public function start(
        Request $request,
        FieldAgent $fieldAgent
    ): RedirectResponse {
        $admin = Auth::guard('admin')->user();

        abort_unless($admin, 403, 'Admin authentication required.');

        if ($fieldAgent->status !== 'active') {
            return back()->with(
                'error',
                'You can only access active Field Agent accounts.'
            );
        }

        if ($request->session()->has('admin_field_agent_impersonation')) {
            return back()->with(
                'error',
                'An impersonation session is already active. Exit it first.'
            );
        }

        $logId = DB::table('field_agent_impersonation_logs')->insertGetId([
            'admin_id' => $admin->getAuthIdentifier(),
            'field_agent_id' => $fieldAgent->id,
            'started_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => substr(
                (string) $request->userAgent(),
                0,
                65535
            ),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request->session()->put('admin_field_agent_impersonation', [
            'admin_id' => $admin->getAuthIdentifier(),
            'field_agent_id' => $fieldAgent->id,
            'log_id' => $logId,
        ]);

        Auth::guard('field_agent')->login($fieldAgent);

        $request->session()->regenerate();

        return redirect()
            ->route('field-agent.dashboard')
            ->with(
                'status',
                'You are now viewing the Field Agent dashboard.'
            );
    }

    /**
     * End impersonation and restore the authenticated Admin workspace.
     *
     * Only the Admin who started the current impersonation session can
     * exit it. The whole session is not invalidated while Admin is active.
     */
    public function stop(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        $fieldAgent = Auth::guard('field_agent')->user();

        $impersonation = $request->session()->get(
            'admin_field_agent_impersonation'
        );

        if (
            ! $admin ||
            ! $fieldAgent ||
            ! is_array($impersonation) ||
            (string) ($impersonation['admin_id'] ?? '') !==
                (string) $admin->getAuthIdentifier() ||
            (int) ($impersonation['field_agent_id'] ?? 0) !==
                (int) $fieldAgent->id
        ) {
            abort(403, 'No valid Admin impersonation session was found.');
        }

        $this->closeAuditLog($impersonation['log_id'] ?? null);

        Auth::guard('field_agent')->logout();

        $request->session()->forget([
            'admin_field_agent_impersonation',
            'field_agent_mpin_pending',
            'field_agent_mpin_verified',
        ]);

        $request->session()->regenerate();

        return redirect()
            ->route('admin.field-agents.index')
            ->with('status', 'You have returned to the Admin panel.');
    }

    /**
     * Close the audit record for the current impersonation session.
     */
    public function closeAuditLog(?int $logId): void
    {
        if (! $logId) {
            return;
        }

        DB::table('field_agent_impersonation_logs')
            ->where('id', $logId)
            ->whereNull('ended_at')
            ->update([
                'ended_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
