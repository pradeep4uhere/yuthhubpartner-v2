
<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeleteDuplicateLearners extends Command
{
    protected $signature = 'learners:delete-duplicates
                            {--apply : Actually delete eligible duplicate learners}';

    protected $description = 'Delete old duplicate learners without event transactions while retaining the latest learner';

    /**
     * Execute the duplicate learner deletion command.
     */
    public function handle(): int
    {
        $db = DB::connection();

        $tempTable = 'tmp_duplicate_learner_delete_ids';

        try {
            // Build duplicate learner mapping and count eligible records.
            $eligibleCount = $this->getEligibleDuplicateQuery()->count();

            $this->newLine();

            $this->info('Duplicate Learner Deletion Report');

            $this->table(
                ['Description', 'Count'],
                [
                    ['Eligible duplicate learners', $eligibleCount],
                ]
            );

            // Stop when no eligible duplicate learner exists.
            if ($eligibleCount === 0) {
                $this->info('No eligible duplicate learners found.');

                return self::SUCCESS;
            }

            // Show preview without changing database records.
            if (! $this->option('apply')) {
                $this->warn('DRY RUN: No records have been deleted.');

                $this->comment(
                    'Run php artisan learners:delete-duplicates --apply to delete these records.'
                );

                return self::SUCCESS;
            }

            // Ask for confirmation before deleting learner records.
            if (! $this->confirm(
                "Delete {$eligibleCount} old duplicate learners without event transactions?",
                false
            )) {
                $this->warn('Deletion cancelled. No records deleted.');

                return self::SUCCESS;
            }

            // Remove any previous temporary table from this connection.
            $db->statement(
                "DROP TEMPORARY TABLE IF EXISTS {$tempTable}"
            );

            // Create a temporary table to avoid MySQL error 1093.
            $db->statement("
                CREATE TEMPORARY TABLE {$tempTable} (
                    id BIGINT UNSIGNED NOT NULL PRIMARY KEY
                ) ENGINE=InnoDB
            ");

            try {
                // Delete eligible duplicate learners inside a transaction.
                $deletedCount = $db->transaction(function () use (
                    $db,
                    $tempTable
                ) {

                    // Store old duplicate learner IDs in the temporary table.
                    $db->statement("
                        INSERT INTO {$tempTable} (id)
                        SELECT learner.id
                        FROM learners AS learner
                        INNER JOIN (
                            SELECT
                                normalized_mobile,
                                MAX(id) AS latest_learner_id
                            FROM learners
                            WHERE normalized_mobile IS NOT NULL
                              AND TRIM(normalized_mobile) <> ''
                            GROUP BY normalized_mobile
                            HAVING COUNT(*) > 1
                        ) AS duplicate_groups
                            ON duplicate_groups.normalized_mobile =
                               learner.normalized_mobile
                        WHERE learner.id < duplicate_groups.latest_learner_id
                          AND NOT EXISTS (
                              SELECT 1
                              FROM event_transactions AS et
                              WHERE et.learner_id = learner.id
                          )
                    ");

                    // Count the actual candidates selected for deletion.
                    $candidateCount = $db->table($tempTable)->count();

                    if ($candidateCount === 0) {
                        return 0;
                    }

                    // Delete only old duplicate learners without event transactions.
                    // The event transaction condition is checked again before deletion.
                    $deleted = $db->affectingStatement("
                        DELETE learner
                        FROM learners AS learner
                        INNER JOIN {$tempTable} AS candidates
                            ON candidates.id = learner.id
                        WHERE NOT EXISTS (
                            SELECT 1
                            FROM event_transactions AS et
                            WHERE et.learner_id = learner.id
                        )
                    ");

                    return $deleted;
                });

                $this->newLine();

                $this->info(
                    'Duplicate learner deletion completed successfully.'
                );

                $this->table(
                    ['Result', 'Count'],
                    [
                        ['Eligible candidates', $eligibleCount],
                        ['Deleted duplicate learners', $deletedCount],
                    ]
                );

                return self::SUCCESS;

            } finally {
                // Drop the temporary table after the operation.
                $db->statement(
                    "DROP TEMPORARY TABLE IF EXISTS {$tempTable}"
                );
            }

        } catch (Throwable $exception) {

            // Display the error when deletion fails.
            $this->newLine();

            $this->error('Duplicate learner deletion failed.');

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Build the query for duplicate learners while retaining the highest ID.
     */
    private function getDuplicateLearnerQuery()
    {
        $latestLearners = DB::table('learners')
            ->selectRaw(
                'normalized_mobile, MAX(id) AS latest_learner_id'
            )
            ->whereNotNull('normalized_mobile')
            ->whereRaw("TRIM(normalized_mobile) <> ''")
            ->groupBy('normalized_mobile')
            ->havingRaw('COUNT(*) > 1');

        return DB::table('learners as learner')
            ->joinSub(
                $latestLearners,
                'duplicate_groups',
                function ($join) {
                    $join->on(
                        'learner.normalized_mobile',
                        '=',
                        'duplicate_groups.normalized_mobile'
                    );
                }
            )
            ->whereColumn(
                'learner.id',
                '<',
                'duplicate_groups.latest_learner_id'
            )
            ->select('learner.id');
    }

    /**
     * Return duplicate learner IDs that have no linked event transactions.
     */
    private function getEligibleDuplicateQuery()
    {
        return DB::table('learners')
            ->whereIn('id', $this->getDuplicateLearnerQuery())
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('event_transactions as et')
                    ->whereColumn('et.learner_id', 'learners.id');
            });
    }
}
