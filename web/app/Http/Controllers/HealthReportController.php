<?php

namespace App\Http\Controllers;

use App\Models\NotificationChannel;
use App\Services\WeeklyHealthReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class HealthReportController extends Controller
{
    public function index(WeeklyHealthReportService $reportService): Response
    {
        $report = $reportService->generate(7);
        $lineChannels = NotificationChannel::query()
            ->where('driver', 'line_messaging')
            ->orderBy('id')
            ->get(['id', 'name', 'is_active']);

        return Inertia::render('Reports/Weekly', [
            'report' => $report,
            'lineChannels' => $lineChannels,
        ]);
    }

    public function exportPdfView(Request $request, WeeklyHealthReportService $reportService): View
    {
        $report = $reportService->generate(7);
        $autoPrint = $request->boolean('print', true);

        return view('reports.weekly-print', [
            'report' => $report,
            'autoPrint' => $autoPrint,
        ]);
    }

    public function sendLineNow(Request $request, WeeklyHealthReportService $reportService): JsonResponse
    {
        $channelId = $request->filled('channel_id') ? (int) $request->input('channel_id') : null;
        $result = $reportService->sendSummaryToLineChannels($channelId);

        return response()->json([
            'ok' => $result['sent_targets'] > 0,
            'sent_targets' => $result['sent_targets'],
            'failed_targets' => $result['failed_targets'],
            'message' => $result['message'],
        ]);
    }
}
