<?php

namespace App\Http\Controllers\Scoring;

use App\Services\Scoring\DerbyScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DerbyScoringPdfController
{
    public function exportStandings(Request $request, int $derbyId, DerbyScoringService $service)
    {
        $data = $service->getStandingsPdfData($derbyId);

        if ($request->has('preview') || $request->has('html')) {
            return view('pdf.derby-standings', $data);
        }

        $slug = Str::slug($data['derby']['title'] ?? 'derby');
        $filename = "standings-{$slug}.pdf";

        try {
            $pdfContent = \Spatie\LaravelPdf\Support\pdf()
                ->view('pdf.derby-standings', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            // Fallback to printable HTML if Browsershot binary is not found in local environment
            return view('pdf.derby-standings', $data);
        }
    }

    public function exportResults(Request $request, int $derbyId, DerbyScoringService $service)
    {
        $data = $service->getMatchResultsPdfData($derbyId);

        if ($request->has('preview') || $request->has('html')) {
            return view('pdf.derby-match-results', $data);
        }

        $slug = Str::slug($data['derby']['title'] ?? 'derby');
        $filename = "match-results-{$slug}.pdf";

        try {
            $pdfContent = \Spatie\LaravelPdf\Support\pdf()
                ->view('pdf.derby-match-results', $data)
                ->format('a4')
                ->generatePdfContent();

            return response()->streamDownload(function () use ($pdfContent) {
                echo $pdfContent;
            }, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            // Fallback to printable HTML if Browsershot binary is not found in local environment
            return view('pdf.derby-match-results', $data);
        }
    }
}
