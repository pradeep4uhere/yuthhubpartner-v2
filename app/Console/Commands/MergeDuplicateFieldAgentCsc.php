<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class MergeDuplicateFieldAgentCsc extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'field-agents:merge-duplicate-csc
                            {--apply : Actually migrate transactions and delete old records}';

    /**
     * The console command description.
     */
    protected $description = 'Merge confirmed duplicate field agent CSC records into the latest field agent ID';

    /**
     * CSC IDs confirmed for this specific cleanup.
     */
    private array $targetCscIds = [
        'Kishore Kumar-231174260016',
        'Somanath Rout-131190580013',
        'Sunita teli-243337670015',
        'TANMAY KUMAR CHAND-373500360015',
        'Trinath khuntia-656666660016',
    ];

    /**
     * Execute the console command in dry-run or apply mode.
     */
    public function handle(): int
    {
        $this->info('Starting duplicate Field Agent CSC migration...');

        try {
            $preview = $this->getMigrationPreview();

            if (empty($preview)) {
                $this->info('No duplicate CSC records found for the configured CSC IDs.');
                return self::SUCCESS;
            }

            $this->displayPreview($preview);

            if (!$this->option('apply')) {
                $this->warn('DRY RUN: No records were updated or deleted.');
                $this->line('Run with --apply to perform the migration.');
                return self::SUCCESS;
            }

            if (!$this->confirm(
                'Transfer transactions to latest IDs and permanently delete older Field Agent records?'
            )) {
                $this->warn('Operation cancelled. No records were changed.');
                return self::SUCCESS;
            }

            $result = DB::transaction(function () {
                return $this->performMigration();
            }, 3);

            $this->newLine();
            $this->info('Duplicate CSC migration completed successfully.');

            $this->table(
                ['Description', 'Count'],
                [
                    ['Transactions reassigned', $result['transactions_migrated']],
                    ['Old Field Agent records deleted', $result['records_deleted']],
                    ['Latest Field Agent records preserved', $result['records_kept']],
                ]
            );

            return self::SUCCESS;

        } catch (Throwable $exception) {
            $this->newLine();
            $this->error('Duplicate CSC migration failed.');
            $this->error($exception->getMessage());
            $this->error('Any changes made inside the transaction have been rolled back.');

            return self::FAILURE;
        }
    }

    /**
     * Build a preview of old IDs, latest IDs and transaction counts.
     */
    private function getMigrationPreview(): array
    {
        $preview = [];

        foreach ($this->targetCscIds as $cscId) {
            $agents = DB::table('field_agents')
                ->whereRaw('TRIM(csc_id) = ?', [$cscId])
                ->orderBy('id')
                ->get(['id', 'csc_id', 'name']);

            if ($agents->count() < 2) {
                continue;
            }

            $latestAgent = $agents->sortByDesc('id')->first();

            $oldIds = $agents
                ->where('id', '<', $latestAgent->id)
                ->pluck('id')
                ->values()
                ->all();

            if (empty($oldIds)) {
                continue;
            }

            $learnerCount = DB::table('learners')
                ->whereIn('field_agent_id', $oldIds)
                ->count();

            $transactionCount = DB::table('event_transactions')
                ->whereIn('field_agent_id', $oldIds)
                ->count();

            $preview[] = [
                'csc_id' => $cscId,
                'old_ids' => $oldIds,
                'latest_id' => $latestAgent->id,
                'old_record_count' => count($oldIds),
                'transaction_count' => $transactionCount,
                'learner_count' => $learnerCount,
            ];
        }

        return $preview;
    }

    /**
     * Display the migration preview without modifying database records.
     */
    private function displayPreview(array $preview): void
    {
        $rows = [];

        foreach ($preview as $item) {
            $rows[] = [
                $item['csc_id'],
                implode(', ', $item['old_ids']),
                $item['latest_id'],
                $item['transaction_count'],
                $item['learner_count'],
            ];
        }

        $this->table(
            [
                'CSC ID',
                'Old Field Agent IDs',
                'Keep Latest ID',
                'Transactions to Transfer',
                'Learner References',
            ],
            $rows
        );

        $this->line('Duplicate groups: ' . count($preview));
        $this->line(
            'Total transactions to transfer: ' .
            array_sum(array_column($preview, 'transaction_count'))
        );
    }

    /**
     * Transfer transactions and delete older Field Agent records safely.
     */
    private function performMigration(): array
    {
        $transactionsMigrated = 0;
        $recordsDeleted = 0;
        $recordsKept = 0;

        foreach ($this->targetCscIds as $cscId) {

            /*
             * Lock the matching Field Agent records before migration.
             */
            $agents = DB::table('field_agents')
                ->whereRaw('TRIM(csc_id) = ?', [$cscId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'csc_id']);

            if ($agents->count() < 2) {
                continue;
            }

            /*
             * Preserve the record having the highest ID.
             */
            $latestAgent = $agents->sortByDesc('id')->first();

            $latestId = (int) $latestAgent->id;

            $oldIds = $agents
                ->where('id', '<', $latestId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if (empty($oldIds)) {
                continue;
            }

            /*
             * Stop deletion if any old Field Agent ID is still assigned to learners.
             */
            $learnerCount = DB::table('learners')
                ->whereIn('field_agent_id', $oldIds)
                ->count();

            if ($learnerCount > 0) {
                throw new RuntimeException(
                    "CSC {$cscId}: {$learnerCount} learner records still reference old Field Agent IDs. Migration stopped."
                );
            }

            /*
             * Count transactions before transferring them.
             */
            $expectedTransactions = DB::table('event_transactions')
                ->whereIn('field_agent_id', $oldIds)
                ->count();

            /*
             * Reassign all old Field Agent transactions to the latest ID.
             */
            DB::table('event_transactions')
                ->whereIn('field_agent_id', $oldIds)
                ->update([
                    'field_agent_id' => $latestId,
                ]);

            /*
             * Verify that no transactions remain linked to old IDs.
             */
            $remainingTransactions = DB::table('event_transactions')
                ->whereIn('field_agent_id', $oldIds)
                ->count();

            if ($remainingTransactions !== 0) {
                throw new RuntimeException(
                    "CSC {$cscId}: Some transactions are still linked to old Field Agent IDs."
                );
            }

            /*
             * Verify the transaction transfer count before deleting old records.
             */
            $latestTransactionCount = DB::table('event_transactions')
                ->where('field_agent_id', $latestId)
                ->count();

            if ($latestTransactionCount < $expectedTransactions) {
                throw new RuntimeException(
                    "CSC {$cscId}: Transaction verification failed for latest Field Agent ID {$latestId}."
                );
            }

            /*
             * Delete only the older Field Agent records.
             * Foreign key restrictions from other tables will cause rollback.
             */
            $deleted = DB::table('field_agents')
                ->whereIn('id', $oldIds)
                ->delete();

            if ($deleted !== count($oldIds)) {
                throw new RuntimeException(
                    "CSC {$cscId}: Expected to delete " . count($oldIds) .
                    " old records but deleted {$deleted}."
                );
            }

            $transactionsMigrated += $expectedTransactions;
            $recordsDeleted += $deleted;
            $recordsKept++;
        }

        return [
            'transactions_migrated' => $transactionsMigrated,
            'records_deleted' => $recordsDeleted,
            'records_kept' => $recordsKept,
        ];
    }
}
