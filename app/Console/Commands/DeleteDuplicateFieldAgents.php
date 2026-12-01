<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeleteDuplicateFieldAgents extends Command
{
    protected $signature = 'field-agents:delete-duplicate-csc
                            {--apply : Actually delete eligible duplicate records}';

    protected $description = 'Delete older duplicate CSC field agents without event transactions or learner assignments';

    /**
     * Find and optionally delete eligible duplicate field agents.
     */
    public function handle(): int
    {
        $this->info('Checking duplicate field agent CSC IDs...');

        try {
            $candidateIds = $this->getDeletableIds();

            $this->info('Eligible duplicate records for deletion: ' . count($candidateIds));

            if (empty($candidateIds)) {
                $this->info('No eligible duplicate records found.');
                return self::SUCCESS;
            }

            $this->table(
                ['Field Agent ID', 'CSC ID'],
                DB::table('field_agents')
                    ->whereIn('id', $candidateIds)
                    ->orderBy('csc_id')
                    ->get(['id', 'csc_id'])
                    ->map(fn ($row) => [$row->id, $row->csc_id])
                    ->toArray()
            );

            if (!$this->option('apply')) {
                $this->warn('DRY RUN: No records deleted.');
                $this->info('Run with --apply to delete these records.');

                return self::SUCCESS;
            }

            if (!$this->confirm(
                'Are you sure you want to delete these ' . count($candidateIds) . ' field agent records?',
                false
            )) {
                $this->warn('Deletion cancelled.');
                return self::SUCCESS;
            }

            /*
            |--------------------------------------------------------------------------
            | Delete Eligible Records Inside Transaction
            |--------------------------------------------------------------------------
            */

            $deletedCount = DB::transaction(function () {

                // Recheck candidates immediately before deletion.
                $ids = $this->getDeletableIds();

                if (empty($ids)) {
                    return 0;
                }

                return DB::table('field_agents')
                    ->whereIn('id', $ids)
                    ->delete();
            });

            $this->info("Successfully deleted field agents: {$deletedCount}");

            Log::info('Duplicate field agent cleanup completed.', [
                'deleted_records' => $deletedCount,
            ]);

            return self::SUCCESS;

        } catch (Throwable $e) {

            Log::error('Duplicate field agent cleanup failed.', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $this->error('Deletion failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Get older duplicate field agent IDs that have no event transactions
     * and are not assigned to any learner.
     */
    private function getDeletableIds(): array
    {
        // Find the latest ID for each duplicate CSC ID group.
        $duplicateGroups = DB::table('field_agents')
            ->selectRaw('TRIM(csc_id) AS normalized_csc_id')
            ->selectRaw('MAX(id) AS latest_id')
            ->whereNotNull('csc_id')
            ->whereRaw("TRIM(csc_id) <> ''")
            ->groupByRaw('TRIM(csc_id)')
            ->havingRaw('COUNT(*) > 1');

        // Select only older duplicate records with no dependent records.
        return DB::table('field_agents as fa')
            ->joinSub(
                $duplicateGroups,
                'duplicates',
                function ($join) {
                    $join->on(
                        DB::raw('TRIM(fa.csc_id)'),
                        '=',
                        'duplicates.normalized_csc_id'
                    )->whereColumn('fa.id', '<', 'duplicates.latest_id');
                }
            )
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('event_transactions as et')
                    ->whereColumn('et.field_agent_id', 'fa.id');
            })
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('learners as l')
                    ->whereColumn('l.field_agent_id', 'fa.id');
            })
            ->orderBy('fa.id')
            ->pluck('fa.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
