<?php

namespace App\Jobs;

use App\Models\LearnerSyncLog;
use Illuminate\Bus\Queueable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class LearnerSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Maximum execution time for a complete synchronization run.
     */
    public int $timeout = 21600;

    /**
     * Allow only one execution attempt to avoid duplicate synchronization.
     */
    public int $tries = 1;

    /**
     * Create a new learner synchronization job.
     */
    public function __construct(
        public string $runId,
        public bool $fullSync = false
    ) {
        $this->onQueue('learner-sync');
    }

    /**
     * Execute the existing Artisan learner synchronization command.
     */
    public function handle(): void
    {
        try {
            $syncLog = LearnerSyncLog::where('run_id', $this->runId)
                ->firstOrFail();

            // Do not execute a run that is no longer active.
            if ($syncLog->status !== 'running') {
                return;
            }

            $arguments = [
                '--run-id' => $this->runId,
            ];

            if ($this->fullSync) {
                $arguments['--full'] = true;
            }

            // Execute the learner synchronization command.
            $exitCode = Artisan::call('learners:sync', $arguments);

            // Use Laravel Command constants, not Artisan facade constants.
            if ($exitCode !== Command::SUCCESS) {
                $syncLog->refresh();

                if ($syncLog->status === 'running') {
                    $startedAt = $syncLog->started_at
                        ? \Carbon\Carbon::parse($syncLog->started_at)
                        : now();

                    $syncLog->update([
                        'status' => 'failed',
                        'completed_at' => now(),
                        'duration_seconds' => max(
                            0,
                            now()->timestamp - $startedAt->timestamp
                        ),
                        'error_message' => $syncLog->error_message
                            ?: 'Learner synchronization command returned a failure status.',
                    ]);
                }

                throw new \RuntimeException(
                    'Learner synchronization failed. Check the synchronization log for details.'
                );
            }

            // Verify that the command actually completed the run.
            $syncLog->refresh();

            if ($syncLog->status !== 'completed') {
                throw new \RuntimeException(
                    'Learner synchronization command exited successfully, but the run is not marked completed.'
                );
            }
        } finally {
            // Release the synchronization lock only when it belongs to this run.
            $this->releaseSyncLock();
        }
    }

    /**
     * Mark the synchronization as failed if the queued job fails.
     */
    public function failed(Throwable $exception): void
    {
        $syncLog = LearnerSyncLog::where('run_id', $this->runId)
            ->where('status', 'running')
            ->first();

        if ($syncLog) {
            $startedAt = $syncLog->started_at
                ? \Carbon\Carbon::parse($syncLog->started_at)
                : now();

            $syncLog->update([
                'status' => 'failed',
                'completed_at' => now(),
                'duration_seconds' => max(
                    0,
                    now()->timestamp - $startedAt->timestamp
                ),
                'error_message' => $exception->getMessage(),
            ]);
        }

        Log::error('Learner synchronization queue job failed.', [
            'run_id' => $this->runId,
            'error' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);

        // Release the lock when the queued job fails.
        $this->releaseSyncLock();
    }

    /**
     * Release the active synchronization lock only if it belongs to this run.
     */
    private function releaseSyncLock(): void
    {
        if (Cache::get('learner_sync_active_run') === $this->runId) {
            Cache::forget('learner_sync_active_run');
        }
    }
}
