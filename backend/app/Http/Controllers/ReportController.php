<?php

namespace App\Http\Controllers;

use App\Services\Reports\AggregatePdfReport;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function publicAggregate(AggregatePdfReport $report, PublicAggregateCache $cache): Response
    {
        $pdf = $cache->remember('public_aggregate_pdf', fn () => $report->publicPdf());

        return $this->pdf($pdf, 'laporan-publik-agregat.pdf')
            ->header('Cache-Control', $cache->cacheControl());
    }

    public function staffAggregate(AggregatePdfReport $report): Response
    {
        AuditLogger::record('report.staff_aggregate.export', 'reports', null, [], ['format' => 'pdf']);

        return $this->pdf($report->staffPdf(), 'laporan-staff-agregat.pdf');
    }

    private function pdf(string $content, string $filename): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
