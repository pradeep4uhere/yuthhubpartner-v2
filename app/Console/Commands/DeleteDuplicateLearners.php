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

        try {
            $mapping = $this->buildDuplicateQuery();

            $eligibleQuery = $db->table('learners')
                ->whereIn('id', clone $mapping)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('event_transactions as et')
                        ->whereColumn('et.learner_id', 'learners.id');
                });

            $eligibleCount = (clone $eligibleQuery)->count();

            $this->newLine();
            $this->info('Duplicate Learner Deletion Report');

            $this->table(
                ['Description', 'Count'],
                [
                    ['Eligible duplicate learners', $eligibleCount],
                ]
            );

            if (! $this->option('apply')) {
                $this->warn('DRY RUN: No records have been deleted.');

                $this->comment(
                    'Run with --apply to delete eligible duplicate learners.'
                );

                return self::SUCCESS;
            }

            if ($eligibleCount === 0) {
                $this->info('No eligible duplicate learners found.');

                return self::SUCCESS;
            }

            if (! $this->confirm(
                "Delete {$eligibleCount} old duplicate learners?",
                false
            )) {
                $this->warn('Deletion cancelled.');

                return self::SUCCESS;
            }

            $deletedCount = $db->transaction(function () use ($db) {

                $mapping = $this->buildDuplicateQuery();

                return $db->table('learners')
                    ->whereIn('id', $mapping)
                    ->whereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('event_transactions as et')
                            ->whereColumn(
                                'et.learner_id',
                                'learners.id'
                            );
                    })
                    ->delete();

            });

            $this->newLine();

            $this->info('Duplicate learner deletion completed successfully.');

            $this->table(
                ['Result', 'Count'],
                [
                    ['Deleted duplicate learners', $deletedCount],
                ]
            );

            return self::SUCCESS;

        } catch (Throwable $exception) {

            $this->newLine();

            $this->error('Duplicate learner deletion failed.');
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Build duplicate mapping while retaining the highest learner ID.
     */
    private function buildDuplicateQuery()
    {
        $latestLearners = DB::table('learners')
            ->selectRaw(
                'normalized_mobile, MAX(id) AS retained_learner_id'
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
                'duplicate_groups.retained_learner_id'
            )
            ->select('learner.id');
    }
}
