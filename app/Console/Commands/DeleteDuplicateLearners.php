<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeleteDuplicateLearners extends Command
{
    protected $signature = 'learners:delete-duplicates
                            {--apply : Actually delete eligible duplicate learners}';

    protected $description = 'Delete duplicate learners that have no linked event transactions';

    /**
     * Execute the duplicate learner deletion command.
     */
    public function handle(): int
    {
        $db = DB::connection();

        $mapping = $this->buildDuplicateQuery();

        $eligibleQuery = $db->table('learners as l')
            ->joinSub(
                clone $mapping,
                'duplicates',
                'duplicates.old_learner_id',
                '=',
                'l.id'
            )
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('event_transactions as et')
                    ->whereColumn('et.learner_id', 'l.id');
            });

        $eligibleCount = (clone $eligibleQuery)->count();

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
                'To delete eligible records, run: php artisan learners:delete-duplicates --apply'
            );

            return self::SUCCESS;
        }

        if ($eligibleCount === 0) {
            $this->info('No eligible duplicate learners found.');

            return self::SUCCESS;
        }

        if (! $this->confirm(
            "Delete {$eligibleCount} duplicate learners without event transactions?",
            false
        )) {
            $this->warn('Deletion cancelled.');

            return self::SUCCESS;
        }

        try {
            $deletedCount = $db->transaction(function () use ($db) {

                $mapping = $this->buildDuplicateQuery();

                $deleteQuery = $db->table('learners as l')
                    ->joinSub(
                        $mapping,
                        'duplicates',
                        'duplicates.old_learner_id',
                        '=',
                        'l.id'
                    )
                    ->whereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('event_transactions as et')
                            ->whereColumn('et.learner_id', 'l.id');
                    });

                return $deleteQuery->delete();
            });

            $this->newLine();

            $this->info('Duplicate learner deletion completed.');

            $this->table(
                ['Result', 'Count'],
                [
                    ['Deleted duplicate learners', $deletedCount],
                ]
            );

            return self::SUCCESS;

        } catch (Throwable $exception) {
            $this->error('Duplicate learner deletion failed.');
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Build duplicate learner mapping while retaining the lowest learner ID.
     */
    private function buildDuplicateQuery()
    {
        $latest = DB::table('learners')
            ->selectRaw(
                'normalized_mobile, MIN(id) AS retained_learner_id'
            )
            ->whereNotNull('normalized_mobile')
            ->whereRaw("TRIM(normalized_mobile) <> ''")
            ->groupBy('normalized_mobile')
            ->havingRaw('COUNT(*) > 1');

        return DB::table('learners as learner')
            ->joinSub(
                $latest,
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
                '>',
                'duplicate_groups.retained_learner_id'
            )
            ->selectRaw('learner.id AS old_learner_id');
    }
}
