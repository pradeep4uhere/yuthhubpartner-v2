<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncEventTransactionStatuses extends Command
{
    protected $signature = 'sync:event-transaction-statuses
                            {--chunk=1000 : Number of records per chunk}
                            {--limit=0 : Maximum number of old records to process; 0 means all}
                            {--dry-run : Run without updating records}';

    protected $description = 'Synchronize event transaction statuses and create migration event logs';

    private string $oldConnection = 'old_mysql';

    private string $newConnection = 'mysql';

    private string $defaultComment =
        'Event transaction status synchronized from legacy database.';

    private int $total = 0;
    private int $updated = 0;
    private int $unchanged = 0;
    private int $skipped = 0;
    private int $failed = 0;
    private int $logsCreated = 0;
    private int $logsAlreadyExists = 0;

    /**
     * Execute the event transaction status and event log synchronization.
     */
    public function handle(): int
    {
        $chunkSize = (int) $this->option('chunk');
        $limit = (int) $this->option('limit');
        $dryRun = (bool) $this->option('dry-run');

        // Validate the chunk size.
        if ($chunkSize <= 0) {
            $this->error('Chunk size must be greater than 0.');

            return self::FAILURE;
        }

        // Validate the record limit.
        if ($limit < 0) {
            $this->error('Limit cannot be negative.');

            return self::FAILURE;
        }

        $this->info('==============================================');
        $this->info(' Event Transaction Status + Log Synchronization');
        $this->info('==============================================');

        if ($dryRun) {
            $this->warn('DRY RUN MODE - No database changes will be made.');
        }

        /*
        |--------------------------------------------------------------------------
        | Test Database Connections
        |--------------------------------------------------------------------------
        */

        try {
            DB::connection($this->oldConnection)->getPdo();
            $this->info('Old database connection successful.');

            DB::connection($this->newConnection)->getPdo();
            $this->info('New database connection successful.');
        } catch (Throwable $e) {
            $this->error('Database connection failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Build Eligible Old Transaction Query
        |--------------------------------------------------------------------------
        */

        $oldQuery = DB::connection($this->oldConnection)
            ->table('event_transactions')
            ->whereIn('review_status', [
                'Accepted',
                'Rejected',
                'Open',
            ]);

        /*
        |--------------------------------------------------------------------------
        | Apply Limit Safely
        |--------------------------------------------------------------------------
        | For limited testing, first select the exact Old DB IDs.
        | This avoids processing more records than the requested limit
        | when chunkById() fetches records in multiple batches.
        |--------------------------------------------------------------------------
        */

        $oldIds = [];

        if ($limit > 0) {
            $oldIds = (clone $oldQuery)
                ->orderBy('id')
                ->limit($limit)
                ->pluck('id')
                ->all();

            $this->total = count($oldIds);
        } else {
            $this->total = (clone $oldQuery)->count();
        }

        $this->info("Eligible Old Records: {$this->total}");
        $this->newLine();

        if ($this->total === 0) {
            $this->warn('No matching records found.');

            return self::SUCCESS;
        }

        /*
        |--------------------------------------------------------------------------
        | Prepare Query for Chunk Processing
        |--------------------------------------------------------------------------
        */

        $processQuery = clone $oldQuery;

        if ($limit > 0) {
            $processQuery->whereIn('id', $oldIds);
        }

        /*
        |--------------------------------------------------------------------------
        | Process Records in Chunks
        |--------------------------------------------------------------------------
        */

        $processed = 0;

        $processQuery
            ->select(['id', 'review_status'])
            ->orderBy('id')
            ->chunkById(
                $chunkSize,
                function ($records) use ($dryRun, &$processed) {
                    foreach ($records as $old) {
                        $processed++;

                        try {
                            $result = $this->syncRecord($old, $dryRun);

                            if ($result['skipped']) {
                                $this->skipped++;

                                continue;
                            }

                            if ($result['updated']) {
                                $this->updated++;
                            } else {
                                $this->unchanged++;
                            }

                            if ($result['log_created']) {
                                $this->logsCreated++;
                            } else {
                                $this->logsAlreadyExists++;
                            }
                        } catch (Throwable $e) {
                            $this->failed++;

                            $this->error(
                                "Failed ID {$old->id}: " . $e->getMessage()
                            );
                        }
                    }

                    $this->output->write(
                        "\rProgress: {$processed}/{$this->total}"
                    );
                },
                'id'
            );

        $this->newLine(2);

        /*
        |--------------------------------------------------------------------------
        | Display Final Summary
        |--------------------------------------------------------------------------
        */

        $this->displaySummary($dryRun);

        return $this->failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    /**
     * Synchronize one transaction and create its migration event log.
     */
    private function syncRecord(object $old, bool $dryRun): array
    {
        $statusMap = [
            'Accepted' => [
                'review_status' => 'Accepted',
                'workflow_status' => 'approved',
            ],
            'Rejected' => [
                'review_status' => 'Rejected',
                'workflow_status' => 'approved',
            ],
            'Open' => [
                'review_status' => 'under_review',
                'workflow_status' => 'submitted',
            ],
        ];

        $oldStatus = trim((string) $old->review_status);

        if (!isset($statusMap[$oldStatus])) {
            return [
                'skipped' => true,
                'updated' => false,
                'log_created' => false,
            ];
        }

        $target = $statusMap[$oldStatus];

        /*
        |--------------------------------------------------------------------------
        | Process Update and Log in One Database Transaction
        |--------------------------------------------------------------------------
        */

        return DB::connection($this->newConnection)->transaction(
            function () use ($old, $target, $dryRun) {
                $connection = DB::connection($this->newConnection);

                /*
                |--------------------------------------------------------------------------
                | Find Matching New Transaction
                |--------------------------------------------------------------------------
                */

                $transaction = $connection
                    ->table('event_transactions')
                    ->where('id', $old->id)
                    ->lockForUpdate()
                    ->first([
                        'id',
                        'review_status',
                        'workflow_status',
                    ]);

                if (!$transaction) {
                    return [
                        'skipped' => true,
                        'updated' => false,
                        'log_created' => false,
                    ];
                }

                /*
                |--------------------------------------------------------------------------
                | Capture Existing New Database Values
                |--------------------------------------------------------------------------
                */

                $oldReviewStatus = $transaction->review_status;
                $oldWorkflowStatus = $transaction->workflow_status;

                $newReviewStatus = $target['review_status'];
                $newWorkflowStatus = $target['workflow_status'];

                $needsUpdate =
                    $oldReviewStatus !== $newReviewStatus ||
                    $oldWorkflowStatus !== $newWorkflowStatus;

                /*
                |--------------------------------------------------------------------------
                | Check Existing Migration Log
                |--------------------------------------------------------------------------
                */

                $logExists = $connection
                    ->table('event_transaction_logs')
                    ->where('event_transaction_id', $transaction->id)
                    ->where('action', 'status_updated')
                    ->where('actor_type', 'migration')
                    ->exists();

                /*
                |--------------------------------------------------------------------------
                | Prepare Audit Values
                |--------------------------------------------------------------------------
                */

                $oldValues = [
                    'workflow_status' => $oldWorkflowStatus,
                    'review_status' => $oldReviewStatus,
                ];

                $newValues = [
                    'workflow_status' => $newWorkflowStatus,
                    'review_status' => $newReviewStatus,
                ];

                /*
                |--------------------------------------------------------------------------
                | Dry Run - Do Not Update or Insert Anything
                |--------------------------------------------------------------------------
                */

                if ($dryRun) {

                // Display transaction details when status update is required.
                if ($needsUpdate) {
                    $this->line(
                        "UPDATE REQUIRED | ID: {$transaction->id}"
                        . " | Old Review: {$oldReviewStatus}"
                        . " | New Review: {$newReviewStatus}"
                        . " | Old Workflow: {$oldWorkflowStatus}"
                        . " | New Workflow: {$newWorkflowStatus}"
                    );
                }

                return [
                    'skipped' => false,
                    'updated' => $needsUpdate,
                    'log_created' => !$logExists,
                ];
            }

                /*
                |--------------------------------------------------------------------------
                | Update Only Review and Workflow Status
                |--------------------------------------------------------------------------
                */

                if ($needsUpdate) {
                    $connection
                        ->table('event_transactions')
                        ->where('id', $transaction->id)
                        ->update([
                            'review_status' => $newReviewStatus,
                            'workflow_status' => $newWorkflowStatus,
                        ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Create Migration Event Log
                |--------------------------------------------------------------------------
                */

                if (!$logExists) {
                    $now = now();

                    $connection
                        ->table('event_transaction_logs')
                        ->insert([
                            'event_transaction_id' => $transaction->id,
                            'action' => 'status_updated',
                            'old_status' => $oldWorkflowStatus,
                            'new_status' => $newWorkflowStatus,
                            'actor_type' => 'migration',
                            'actor_name' => 'Old Database Migration',
                            'user_id' => null,
                            'user_type' => null,
                            'comment' => $this->defaultComment,
                            'old_values' => json_encode($oldValues),
                            'new_values' => json_encode($newValues),
                            'ip_address' => null,
                            'user_agent' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                return [
                    'skipped' => false,
                    'updated' => $needsUpdate,
                    'log_created' => !$logExists,
                ];
            }
        );
    }

    /**
     * Display status synchronization and event log counters.
     */
    private function displaySummary(bool $dryRun): void
    {
        $this->info('==============================================');
        $this->info(' Synchronization Summary');
        $this->info('==============================================');

        $this->line("Total Eligible Records : {$this->total}");
        $this->line("Updated                : {$this->updated}");
        $this->line("Already Correct        : {$this->unchanged}");
        $this->line("Skipped                : {$this->skipped}");
        $this->line("Failed                 : {$this->failed}");

        $this->newLine();

        $this->info('Event Log Summary');
        $this->line("Logs To Create/Created : {$this->logsCreated}");
        $this->line("Logs Already Exist     : {$this->logsAlreadyExists}");

        $this->newLine();

        if ($dryRun) {
            $this->warn('DRY RUN completed. No database changes were made.');
        } else {
            $this->info('Status and Event Log synchronization completed.');
        }
    }
}
