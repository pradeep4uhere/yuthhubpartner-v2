<?php

namespace App\Console\Commands;

use App\Jobs\LearnerSyncJob;
use App\Models\LearnerSyncLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DispatchScheduledLearnerSync extends Command
{
    protected $signature = 'learners:dispatch-incremental';

    protected $description = 'Dispatch the daily incremental YouthHub learner synchronization job';

    /**
     * Create a new incremental run and dispatch it to the learner-sync queue.
     */
    public function handle(): int
    {
        $runId = (string) Str::uuid();
        $lockKey = 'learner_sync_active_run';

        try {
            // Prevent a scheduled sync from starting while another sync is active.
            if (!Cache::add($lockKey, $runId, 21720)) {
                $activeRunId = Cache::get($lockKey);

                $activeRun = $activeRunId
                    ? LearnerSyncLog::where('run_id', $activeRunId)->first()
                    : null;

                if ($activeRun && $activeRun->status === 'running') {
                    $this->warn(
                        "Learner sync skipped. Run {$activeRunId} is already running."
                    );

                    return Command::SUCCESS;
                }

                // Remove an orphaned lock before trying once more.
                Cache::forget($lockKey);

                if (!Cache::add($lockKey, $runId, 21720)) {
                    $this->warn('Learner sync skipped because another process acquired the lock.');

                    return Command::SUCCESS;
                }
            }

            // Create a fresh incremental synchronization log.
            $syncLog = LearnerSyncLog::create([
                'run_id' => $runId,
                'sync_type' => 'incremental',
                'status' => 'running',
                'started_at' => now(),
                'total_fetched' => 0,
                'total_inserted' => 0,
                'total_updated' => 0,
                'total_unchanged' => 0,
                'total_duplicates' => 0,
                'total_failed' => 0,
                'total_processed' => 0,
                'total_success' => 0,
                'total_pages' => 0,
            ]);

            // Dispatch the existing queue job in incremental mode.
            LearnerSyncJob::dispatch($runId, false);

            Log::info('Daily incremental learner sync dispatched.', [
                'run_id' => $runId,
                'sync_log_id' => $syncLog->id,
            ]);

            $this->info('Incremental learner sync dispatched successfully.');
            $this->info('Run ID: ' . $runId);

            return Command::SUCCESS;

        } catch (Throwable $e) {
            // Mark the newly created run failed if dispatching itself fails.
            LearnerSyncLog::where('run_id', $runId)
                ->where('status', 'running')
                ->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                    'error_message' => $e->getMessage(),
                    'updated_at' => now(),
                ]);

            // Release only this command's lock.
            if (Cache::get($lockKey) === $runId) {
                Cache::forget($lockKey);
            }

            Log::error('Daily incremental learner sync dispatch failed.', [
                'run_id' => $runId,
                'error' => $e->getMessage(),
            ]);

            $this->error($e->getMessage());

            return Command::FAILURE;
        }
    }
}
