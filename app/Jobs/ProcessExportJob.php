<?php

namespace App\Jobs;

use App\Models\Admin;
use App\Models\Export;
use App\Models\Partner;
use App\Services\Exports\AdminEventTransactionExporter;
use App\Services\Exports\FieldAgentExporter;
use App\Services\Exports\LearnerExporter;
use App\Services\Exports\PartnerEventTransactionExporter;
use App\Services\Exports\PartnerFieldAgentExporter;
use App\Services\Exports\PartnerLearnerExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessExportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    /**
     * Initialize the central export job with its export record ID.
     */
    public function __construct(
        public int $exportId
    ) {
    }

    /**
     * Process the requested export using the appropriate exporter.
     */
    public function handle(
        LearnerExporter $learnerExporter,
        FieldAgentExporter $fieldAgentExporter,
        PartnerLearnerExporter $partnerLearnerExporter,
        PartnerFieldAgentExporter $partnerFieldAgentExporter,
        PartnerEventTransactionExporter $partnerEventTransactionExporter,
        AdminEventTransactionExporter $adminEventTransactionExporter
    ): void {
        $export = Export::findOrFail($this->exportId);

        $export->update([
            'status' => 'processing',
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $result = match ($export->type) {
                'learners' => $export->requestedBy instanceof Partner
                    ? $partnerLearnerExporter->export($export)
                    : $learnerExporter->export($export),

                'field_agents' => $export->requestedBy instanceof Partner
                    ? $partnerFieldAgentExporter->export($export)
                    : $fieldAgentExporter->export($export),

                'transactions' => match (true) {
                    $export->requestedBy instanceof Admin =>
                        $adminEventTransactionExporter->export($export),

                    $export->requestedBy instanceof Partner =>
                        $partnerEventTransactionExporter->export($export),

                    default => throw new \RuntimeException(
                        'Transaction exports are currently supported for Admin and Partner accounts only.'
                    ),
                },

                default => throw new \RuntimeException(
                    'Unsupported export type: ' . $export->type
                ),
            };

            $export->update([
                'status' => 'completed',
                'file_name' => $result['file_name'],
                'file_path' => $result['file_path'],
                'total_records' => $result['total_records'],
                'completed_at' => now(),
                'error_message' => null,
                'processed_records' => 0,
                'estimated_seconds_remaining' => null,
            ]);

            logger()->info(
                'Central export completed.',
                [
                    'export_id' => $export->id,
                    'type' => $export->type,
                    'total_records' => $result['total_records'],
                    'file_path' => $result['file_path'],
                ]
            );
        } catch (Throwable $e) {
            $export->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            logger()->error(
                'Central export failed.',
                [
                    'export_id' => $export->id,
                    'type' => $export->type,
                    'error' => $e->getMessage(),
                ]
            );

            throw $e;
        }
    }

    /**
     * Mark the export as failed after all queue attempts are exhausted.
     */
    public function failed(Throwable $exception): void
    {
        Export::whereKey($this->exportId)
            ->update([
                'estimated_seconds_remaining' => 0,
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
    }
}
