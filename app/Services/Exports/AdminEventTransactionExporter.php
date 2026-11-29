<?php

namespace App\Services\Exports;

use App\Models\Admin;
use App\Models\Export;
use App\Services\AdminEventTransactionFilterService;
use App\Services\ExportScopeService;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;
use PhpOffice\PhpSpreadsheet\Settings;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;

class AdminEventTransactionExporter
{
    public function __construct(
        protected ExportScopeService $scopeService,
        protected AdminEventTransactionFilterService $filterService
    ) {
    }

    /**
     * Generate an XLSX file containing all matching active Admin event transactions.
     */
    public function export(Export $export): array
    {
        $admin = $export->requestedBy;

        if (!$admin instanceof Admin) {
            throw new RuntimeException(
                'Admin event transaction exports require an Admin requester.'
            );
        }

        // Resolve the Admin-authorized transaction query.
        $query = $this->scopeService
            ->eventActivityQuery($admin)
            ->active()
            ->with([
                'partner:id,name',
                'partnerCenter:id,name',
                'partnerPlacementUser:id,name',
                'fieldAgent:id,name,sakhi_id',
            ]);

        // Apply exactly the same filters used by the Admin listing.
        $this->filterService->apply(
            $query,
            $export->filters ?? []
        );

        // Count every matching record before processing chunks.
        $totalToExport = (clone $query)->count();

        $startedAt = microtime(true);

        Export::whereKey($export->id)->update([
            'total_records' => $totalToExport,
            'processed_records' => 0,
            'estimated_seconds_remaining' => null,
        ]);

        $directory = 'exports/admin-event-transactions';

        $fileName = 'admin-event-transactions-' .
            $export->id . '-' . now()->format('YmdHis') . '.xlsx';

        $filePath = $directory . '/' . $fileName;

        Storage::disk('local')->makeDirectory($directory);
        // Configure disk-based cell caching before creating the spreadsheet.
        $cacheAdapter = new FilesystemAdapter(
            'phpspreadsheet_export_' . $export->id,
            0,
            storage_path('framework/cache/phpspreadsheet')
        );

        Settings::setCache(new Psr16Cache($cacheAdapter));

        // Create the spreadsheet after configuring cell caching.


        $spreadsheet = new Spreadsheet();

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Event Transactions');

            $headers = [
                'Transaction ID',
                'Beneficiary Name',
                'Beneficiary Mobile',
                'Event Type',
                'Event Category',
                'Partner',
                'Partner Center',
                'Placement Partner',
                'Field Agent',
                'Sakhi ID',
                'Event Create Date',
                'Event Value',
                'Workflow Status',
                'Review Status',
            ];

            // Write the Excel header row.
            foreach ($headers as $index => $header) {
                $cell = Coordinate::stringFromColumnIndex(
                    $index + 1
                ) . '1';

                $sheet->setCellValue($cell, $header);
            }

            // Apply the standard YouthHub export header styling.
            $sheet->getStyle('A1:N1')->getFont()->setBold(true);

            $sheet->getStyle('A1:N1')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()
                ->setARGB('FF101E43');

            $sheet->getStyle('A1:N1')->getFont()
                ->getColor()
                ->setARGB('FFFFFFFF');

            $sheet->freezePane('A2');
            $sheet->setAutoFilter('A1:N1');

            $row = 2;
            $totalRecords = 0;

            // Export every matching record in manageable chunks.
            $query
                ->select([
                    'id',
                    'beneficiary_name',
                    'beneficiary_phone_number',
                    'event_type_name',
                    'event_category_name',
                    'partner_id',
                    'partner_center_id',
                    'partner_placement_user_id',
                    'field_agent_id',
                    'event_create_date',
                    'event_value',
                    'workflow_status',
                    'review_status',
                ])
                ->chunkById(1000, function ($transactions) use (
                    $sheet,
                    &$row,
                    &$totalRecords,
                    $export,
                    $totalToExport,
                    $startedAt
                ) {
                    foreach ($transactions as $transaction) {
                        $values = [
                            $transaction->id,
                            $transaction->beneficiary_name,
                            $transaction->beneficiary_phone_number,
                            $transaction->event_type_name,
                            $transaction->event_category_name,
                            $transaction->partner?->name,
                            $transaction->partnerCenter?->name,
                            $transaction->partnerPlacementUser?->name,
                            $transaction->fieldAgent?->name,
                            $transaction->fieldAgent?->sakhi_id,
                            $transaction->event_create_date,
                            $transaction->event_value,
                            $transaction->workflow_status,
                            $transaction->review_status,
                        ];

                        foreach ($values as $index => $value) {
                            $cell = Coordinate::stringFromColumnIndex(
                                $index + 1
                            ) . $row;

                            // Keep event value numeric for Excel calculations.
                            if ($index === 11 && is_numeric($value)) {
                                $sheet->setCellValue(
                                    $cell,
                                    (float) $value
                                );

                                continue;
                            }

                            $text = $value === null
                                ? ''
                                : (string) $value;

                            $sheet->setCellValueExplicit(
                                $cell,
                                $text,
                                DataType::TYPE_STRING
                            );
                        }

                        $row++;
                        $totalRecords++;
                    }

                    // Estimate remaining export time from actual processing speed.
                    $elapsedSeconds = max(
                        0.001,
                        microtime(true) - $startedAt
                    );

                    $remainingRecords = max(
                        0,
                        $totalToExport - $totalRecords
                    );

                    $estimatedSeconds = $totalRecords > 0
                        ? (int) ceil(
                            ($elapsedSeconds / $totalRecords)
                            * $remainingRecords
                        )
                        : null;

                    // Save current export progress.
                    Export::whereKey($export->id)->update([
                        'processed_records' => $totalRecords,
                        'estimated_seconds_remaining' => $estimatedSeconds,
                    ]);
                }, 'id');

            // Automatically adjust all Excel column widths.
            for ($column = 1; $column <= count($headers); $column++) {
                $letter = Coordinate::stringFromColumnIndex($column);

                $sheet->getColumnDimension($letter)->setAutoSize(true);
            }

            // Save the generated XLSX file to local storage.
            $fullPath = Storage::disk('local')->path($filePath);

            (new Xlsx($spreadsheet))->save($fullPath);

            return [
                'file_name' => $fileName,
                'file_path' => $filePath,
                'total_records' => $totalRecords,
            ];
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($filePath);

            throw $exception;
        } finally {
            // Disconnect worksheet objects and release spreadsheet memory.
            $spreadsheet->disconnectWorksheets();

            // Remove temporary cached cell data after the XLSX is saved.
            $cacheAdapter->clear();
        }
    }
}
