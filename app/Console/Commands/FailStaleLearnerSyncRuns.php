<?php

namespace App\Console\Commands;

use App\Models\LearnerSyncLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FailStaleLearnerSyncRuns extends Command
{
    protected $signature = 'learners:fail-stale-runs {--minutes=15 : Heartbeat timeout in minutes}';

    protected $description = 'Mark learner sync runs as failed when their heartbeat becomes stale.';

    /**
     * Find running learner syncs whose heartbeat has expired and mark them failed.
     */
    public function handle(): int
    {
        $staleMinutes = max(1, (int) $this->option('minutes'));
        $staleBefore = now()->subMinutes($staleMinutes);

        $staleRuns = LearnerSyncLog::query()
            ->where('status', 'running')
            ->where('updated_at', '<', $staleBefore)
            ->get();

        $failedCount = 0;

        foreach ($staleRuns as $syncRun) {
            $now = now();

            $duration = $syncRun->started_at
                ? max(
                    0,
                    $now->timestamp - Carbon::parse($syncRun->started_at)->timestamp
                )
                : 0;

            $errorMessage = "Synchronization stopped unexpectedly. No heartbeat received for {$staleMinutes} minutes. The worker may have stopped, crashed, or timed out.";

            // Fail only if the run is still running and its heartbeat is still stale.
            $updated = LearnerSyncLog::query()
                ->where('id', $syncRun->id)
                ->where('status', 'running')
                ->where('updated_at', '<', $staleBefore)
                ->update([
                    'status' => 'failed',
                    'completed_at' => $now,
                    'duration_seconds' => $duration,
                    'error_message' => $errorMessage,
                    'updated_at' => $now,
                ]);

            if (!$updated) {
                continue;
            }

            $failedCount++;

            // Release the global sync lock only if it belongs to this run.
            if (
                $syncRun->run_id &&
                Cache::get('learner_sync_active_run') === $syncRun->run_id
            ) {
                Cache::forget('learner_sync_active_run');
            }

            Log::warning('Stale learner sync automatically marked as failed.', [
                'sync_log_id' => $syncRun->id,
                'run_id' => $syncRun->run_id,
                'last_heartbeat' => $syncRun->updated_at,
                'duration_seconds' => $duration,
                'error' => $errorMessage,
            ]);

            $this->warn(
                "Learner sync ID {$syncRun->id} (Run ID: {$syncRun->run_id}) marked as FAILED."
            );
        }

        $this->info(
            "Stale sync check completed. {$failedCount} run(s) marked as failed."
        );

        return self::SUCCESS;
    }
}
