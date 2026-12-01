<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncLearnerFieldAgentAssignments extends Command
{
    protected $signature = 'learners:sync-field-agent-assignments
                            {--dry-run : Preview changes without updating records}
                            {--chunk=1000 : Number of learners to process per batch}';

    protected $description = 'Sync learner assignments using unique Field Agent CSC IDs';

    /**
     * Execute the learner field agent assignment synchronization.
     *
     * Processes learners in batches, commits each batch separately,
     * skips duplicate CSC IDs, and supports safe re-execution.
     */
    public function handle(): int
    {
        $connection = DB::connection();

        $processedLearners = 0;
        $matchedLearners = 0;
        $recordsToUpdate = 0;
        $updatedRecords = 0;
        $duplicateCscCount = 0;
        $progressBar = null;

        try {
            $this->info('Starting optimized learner assignment sync...');

            /*
            |--------------------------------------------------------------------------
            | Validate Chunk Size
            |--------------------------------------------------------------------------
            */

            $chunkSize = (int) $this->option('chunk');

            if ($chunkSize < 1 || $chunkSize > 10000) {
                $this->error('Chunk size must be between 1 and 10000.');

                return self::FAILURE;
            }

            $isDryRun = $this->option('dry-run');

            /*
            |--------------------------------------------------------------------------
            | Build CSC Groups
            |--------------------------------------------------------------------------
            |
            | Fetch Field Agents once.
            | Normalize CSC IDs in PHP.
            | Duplicate CSC IDs will not be used for mapping.
            |
            */

            $this->info('Loading Field Agent CSC mapping...');

            $fieldAgents = $connection->table('field_agents')
                ->select([
                    'id',
                    'csc_id',
                    'partner_id',
                    'partner_center_id',
                ])
                ->whereNotNull('csc_id')
                ->get();

            $cscGroups = [];

            foreach ($fieldAgents as $agent) {
                $normalizedCsc = mb_strtolower(
                    trim((string) $agent->csc_id),
                    'UTF-8'
                );

                if ($normalizedCsc === '') {
                    continue;
                }

                $cscGroups[$normalizedCsc][] = $agent;
            }

            /*
            |--------------------------------------------------------------------------
            | Build Unique CSC Mapping
            |--------------------------------------------------------------------------
            */

            $uniqueCscMapping = [];

            foreach ($cscGroups as $normalizedCsc => $agents) {
                if (count($agents) > 1) {
                    $duplicateCscCount++;

                    continue;
                }

                $agent = $agents[0];

                $uniqueCscMapping[$normalizedCsc] = [
                    'field_agent_id' => $agent->id,
                    'partner_id' => $agent->partner_id,
                    'partner_center_id' => $agent->partner_center_id,
                ];
            }

            $this->info(
                'Unique Field Agent CSC IDs: ' .
                count($uniqueCscMapping)
            );

            $this->warn(
                'Duplicate CSC ID groups skipped: ' .
                $duplicateCscCount
            );

            /*
            |--------------------------------------------------------------------------
            | Count Learners To Process
            |--------------------------------------------------------------------------
            */

            $totalLearners = $connection->table('learners')
                ->whereNotNull('unit')
                ->where('unit', '<>', '')
                ->count();

            $this->info(
                "Learners to scan: {$totalLearners}"
            );

            if ($totalLearners === 0) {
                $this->info('No learners found for synchronization.');

                return self::SUCCESS;
            }

            /*
            |--------------------------------------------------------------------------
            | Initialize Progress Bar
            |--------------------------------------------------------------------------
            */

            $this->newLine();

            $progressBar = $this->output->createProgressBar(
                $totalLearners
            );

            $progressBar->setFormat(
                ' %current%/%max% [%bar%] %percent:3s%%'
            );

            $progressBar->start();

            /*
            |--------------------------------------------------------------------------
            | Process Learners In Chunks
            |--------------------------------------------------------------------------
            |
            | Primary key based chunking avoids OFFSET pagination.
            | Only required learner columns are selected.
            |
            */

            $connection->table('learners')
                ->select([
                    'id',
                    'unit',
                    'field_agent_id',
                    'partner_id',
                    'partner_center_id',
                ])
                ->whereNotNull('unit')
                ->where('unit', '<>', '')
                ->chunkById(
                    $chunkSize,
                    function ($learners) use (
                        $connection,
                        $uniqueCscMapping,
                        $isDryRun,
                        &$processedLearners,
                        &$matchedLearners,
                        &$recordsToUpdate,
                        &$updatedRecords,
                        $progressBar
                    ) {
                        $batchUpdates = [];

                        /*
                        |--------------------------------------------------------------------------
                        | Match Learners With Unique CSC IDs
                        |--------------------------------------------------------------------------
                        */

                        foreach ($learners as $learner) {
                            $normalizedUnit = mb_strtolower(
                                trim((string) $learner->unit),
                                'UTF-8'
                            );

                            $processedLearners++;

                            if ($normalizedUnit === '') {
                                continue;
                            }

                            if (!isset($uniqueCscMapping[$normalizedUnit])) {
                                continue;
                            }

                            $matchedLearners++;

                            $mapping = $uniqueCscMapping[$normalizedUnit];

                            /*
                            |--------------------------------------------------------------------------
                            | Check Existing Assignment Values
                            |--------------------------------------------------------------------------
                            */

                            $fieldAgentChanged = !$this->valuesAreEqual(
                                $learner->field_agent_id,
                                $mapping['field_agent_id']
                            );

                            $partnerChanged = !$this->valuesAreEqual(
                                $learner->partner_id,
                                $mapping['partner_id']
                            );

                            $centerChanged = !$this->valuesAreEqual(
                                $learner->partner_center_id,
                                $mapping['partner_center_id']
                            );

                            if (
                                !$fieldAgentChanged &&
                                !$partnerChanged &&
                                !$centerChanged
                            ) {
                                continue;
                            }

                            $recordsToUpdate++;

                            /*
                            |--------------------------------------------------------------------------
                            | Prepare Batch Update
                            |--------------------------------------------------------------------------
                            */

                            $batchUpdates[] = [
                                'id' => $learner->id,
                                'field_agent_id' => $mapping['field_agent_id'],
                                'partner_id' => $mapping['partner_id'],
                                'partner_center_id' => $mapping['partner_center_id'],
                                'updated_at' => now()->toDateTimeString(),
                            ];
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Commit Current Batch
                        |--------------------------------------------------------------------------
                        |
                        | Every batch has its own transaction.
                        | Failed batches roll back independently.
                        |
                        */

                        if (!$isDryRun && !empty($batchUpdates)) {
                            $batchCount = count($batchUpdates);

                            $connection->transaction(
                                function () use (
                                    $connection,
                                    $batchUpdates
                                ) {
                                    $connection->table('learners')->upsert(
                                        $batchUpdates,
                                        ['id'],
                                        [
                                            'field_agent_id',
                                            'partner_id',
                                            'partner_center_id',
                                            'updated_at',
                                        ]
                                    );
                                },
                                3
                            );

                            $updatedRecords += $batchCount;
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Update Progress Bar
                        |--------------------------------------------------------------------------
                        */

                        $progressBar->advance($learners->count());
                    },
                    'id'
                );

            /*
            |--------------------------------------------------------------------------
            | Finish Progress Bar
            |--------------------------------------------------------------------------
            */

            $progressBar->finish();

            $this->newLine(2);

            /*
            |--------------------------------------------------------------------------
            | Display Completion Report
            |--------------------------------------------------------------------------
            */

            $this->info('Learner Assignment Synchronization Report');

            $this->table(
                ['Description', 'Count'],
                [
                    ['Learners scanned', $processedLearners],
                    ['Matching learners', $matchedLearners],
                    ['Learners requiring updates', $recordsToUpdate],
                    [
                        'Successfully updated learners',
                        $isDryRun ? 0 : $updatedRecords,
                    ],
                    ['Duplicate CSC groups skipped', $duplicateCscCount],
                ]
            );

            /*
            |--------------------------------------------------------------------------
            | Dry Run Completion
            |--------------------------------------------------------------------------
            */

            if ($isDryRun) {
                $this->warn(
                    'DRY RUN: No database records were updated.'
                );

                return self::SUCCESS;
            }

            /*
            |--------------------------------------------------------------------------
            | Log Successful Synchronization
            |--------------------------------------------------------------------------
            */

            Log::info(
                'Learner assignment synchronization completed.',
                [
                    'learners_scanned' => $processedLearners,
                    'matching_learners' => $matchedLearners,
                    'records_requiring_updates' => $recordsToUpdate,
                    'updated_records' => $updatedRecords,
                    'duplicate_csc_groups_skipped' => $duplicateCscCount,
                    'chunk_size' => $chunkSize,
                ]
            );

            $this->info(
                'Learner assignment sync completed successfully.'
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            /*
            |--------------------------------------------------------------------------
            | Error Logging
            |--------------------------------------------------------------------------
            */

            Log::error(
                'Learner assignment synchronization failed.',
                [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'learners_scanned' => $processedLearners,
                    'updated_records' => $updatedRecords,
                ]
            );

            $this->newLine(2);

            $this->error('Learner assignment sync failed.');

            $this->error($e->getMessage());

            $this->warn(
                "Learners scanned before failure: {$processedLearners}"
            );

            $this->warn(
                "Successfully committed updates: {$updatedRecords}"
            );

            $this->warn(
                'You can safely run this command again after resolving the error.'
            );

            return self::FAILURE;
        }
    }

    /**
     * Compare current database values with expected assignment values.
     *
     * Handles nullable database columns and integer/string ID differences.
     */
    private function valuesAreEqual(
        mixed $current,
        mixed $expected
    ): bool {
        if ($current === null || $expected === null) {
            return $current === $expected;
        }

        return (string) $current === (string) $expected;
    }
}
