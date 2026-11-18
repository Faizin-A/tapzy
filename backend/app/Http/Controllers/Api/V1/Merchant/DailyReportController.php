<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\Report\DailyReportRequest;
use App\Http\Resources\MerchantDailyReportResource;
use App\Models\Store;
use App\Services\Merchant\DailyReportService;
use App\Services\Merchant\DailyReportXlsxExporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyReportController extends Controller
{
    public function __construct(private readonly DailyReportService $service) {}

    public function show(DailyReportRequest $request): MerchantDailyReportResource
    {
        [$startDate, $endDate] = $request->reportPeriod();

        return MerchantDailyReportResource::make(
            $this->service->summary($this->store($request), $startDate, $endDate)
        );
    }

    public function export(DailyReportRequest $request): StreamedResponse
    {
        [$startDate, $endDate] = $request->reportPeriod();
        $report = $this->service->summary($this->store($request), $startDate, $endDate);
        $delimiter = $request->reportDelimiter();

        $fileName = $startDate === $endDate
            ? 'rekap-harian-'.$startDate.'.csv'
            : 'rekap-harian-'.$startDate.'_sd_'.$endDate.'.csv';

        return response()->streamDownload(function () use ($report, $delimiter): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");

            foreach ($this->service->csvRows($report) as $row) {
                fputcsv($stream, $row, $delimiter);
            }

            fclose($stream);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }


    public function exportExcel(DailyReportRequest $request): StreamedResponse
    {
        [$startDate, $endDate] = $request->reportPeriod();
        $report = $this->service->summary($this->store($request), $startDate, $endDate);
        $exporter = new DailyReportXlsxExporter();

        $fileName = $startDate === $endDate
            ? 'rekap-tapzy-'.$startDate.'.xlsx'
            : 'rekap-tapzy-'.$startDate.'_sd_'.$endDate.'.xlsx';

        return response()->streamDownload(function () use ($exporter, $report): void {
            echo $exporter->content($report);
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function store(DailyReportRequest $request): Store
    {
        $store = $request->attributes->get('active_merchant_store');
        abort_unless($store instanceof Store, 403, 'Akses toko tidak tersedia.');

        return $store;
    }
}
