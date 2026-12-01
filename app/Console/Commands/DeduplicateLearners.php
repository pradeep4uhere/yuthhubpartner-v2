<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeduplicateLearners extends Command
{
    protected $signature = 'learners:deduplicate
                            {--apply : Apply transaction migration instead of dry run}';

    protected $description = 'Merge duplicate learner transaction references into the latest learner ID';

    /**
     * Execute the learner duplicate migration command.
     */
    public function handle(): int
    {
        $db = DB::connection();

        $duplicateGroups = $db->query()
            ->fromSub($this->buildDuplicateGroupsQuery($db), 'duplicate_groups')
            ->count();

        $mappingQuery = $this->buildMappingQuery($db);

        $learnersToMerge = $db->query()
            ->fromSub(clone $mappingQuery, 'learner_mapping')
            ->count();

        $transactionsToMove = $db->table('event_transactions as et')
            ->joinSub(
                clone $mappingQuery,
                'mapping',
                fn (JoinClause $join) => $join->on(
                    'et.learner_id',
                    '=',
                    'mapping.old_learner_id'
                )
            )
            ->count();

        $this->newLine();

        $this->table(
            ['Description', 'Count'],
            [
                ['Duplicate mobile groups', $duplicateGroups],
                ['Old learner records to merge', $learnersToMerge],
                ['Transactions to migrate', $transactionsToMove],
            ]
        );

        if (! $this->option('apply')) {
            $this->newLine();

            $this->info('DRY RUN completed. No database records were changed.');

            $this->comment(
                'To apply this migration, run: php artisan learners:deduplicate --apply'
            );

            return self::SUCCESS;
        }

        if ($learnersToMerge === 0) {
            $this->info('No duplicate learner records require migration.');

            return self::SUCCESS;
        }

        if (! $this->confirm(
            'Are you sure you want to transfer transactions to the latest learner IDs?',
            false
        )) {
            $this->warn('Migration cancelled. No database changes made.');

            return self::SUCCESS;
        }

        try {
            $updatedRows = $db->transaction(function () use (
                $db,
                $mappingQuery
            ) {
                // Update all old learner transaction references.
                $updated = $db->table('event_transactions as et')
                    ->joinSub(
                        clone $mappingQuery,
                        'mapping',
                        fn (JoinClause $join) => $join->on(
                            'et.learner_id',
                            '=',
                            'mapping.old_learner_id'
                        )
                    )
                    ->update([
                        'et.learner_id' => $db->raw(
                            'mapping.latest_learner_id'
                        ),
                    ]);

                // Verify that no event transaction remains on an old learner.
                $remainingTransactions = $db->table('event_transactions as et')
                    ->joinSub(
                        clone $mappingQuery,
                        'mapping',
                        fn (JoinClause $join) => $join->on(
                            'et.learner_id',
                            '=',
                            'mapping.old_learner_id'
                        )
                    )
                    ->count();

                if ($remainingTransactions > 0) {
                    throw new RuntimeException(
                        "Migration verification failed. {$remainingTransactions} transactions still reference old learner IDs."
                    );
                }

                return $updated;
            });

            $this->newLine();

            $this->info('Learner transaction migration completed successfully.');

            $this->table(
                ['Result', 'Count'],
                [
                    ['Transactions updated', $updatedRows],
                    ['Transactions remaining on old learners', 0],
                ]
            );

            $this->warn(
                'Old learner records have NOT been deleted. Review other learner references before deletion.'
            );

            return self::SUCCESS;

        } catch (\Throwable $exception) {
            $this->newLine();

            $this->error('Learner migration failed.');

            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Build the query containing duplicate normalized mobile groups.
     */
    private function buildDuplicateGroupsQuery(Connection $db): Builder
    {
        return $db->table('learners')
            ->select('normalized_mobile')
            ->whereNotNull('normalized_mobile')
            ->whereRaw("TRIM(normalized_mobile) <> ''")
            ->groupBy('normalized_mobile')
            ->havingRaw('COUNT(*) > 1');
    }

    /**
     * Build the mapping between old learner IDs and latest learner IDs.
     */
    private function buildMappingQuery(Connection $db): Builder
    {
        $latestLearners = $db->table('learners')
            ->selectRaw(
                'normalized_mobile, MAX(id) AS latest_learner_id'
            )
            ->whereNotNull('normalized_mobile')
            ->whereRaw("TRIM(normalized_mobile) <> ''")
            ->groupBy('normalized_mobile')
            ->havingRaw('COUNT(*) > 1');

        return $db->table('learners as l')
            ->joinSub(
                $latestLearners,
                'latest',
                fn (JoinClause $join) => $join->on(
                    'l.normalized_mobile',
                    '=',
                    'latest.normalized_mobile'
                )
            )
            ->whereColumn('l.id', '<', 'latest.latest_learner_id')
            ->select([
                'l.id as old_learner_id',
                'latest.latest_learner_id',
            ]);
    }
}
