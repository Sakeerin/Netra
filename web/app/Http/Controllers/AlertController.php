<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AlertDeliveryLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        $severity = (string) $request->query('severity', 'all');

        $query = Alert::query()
            ->with([
                'device:id,name,ip_address,device_type',
                'link:id,src_device_id,dst_device_id,speed_mbps,is_lag',
            ])
            ->orderByDesc('triggered_at');

        if ($status !== 'all' && $status !== '') {
            $query->where('status', $status);
        }

        if ($severity !== 'all' && $severity !== '') {
            $query->where('severity', $severity);
        }

        $alerts = $query->limit(200)->get()->map(fn (Alert $a) => [
            'id' => $a->id,
            'fingerprint' => $a->fingerprint,
            'device_id' => $a->device_id,
            'device_name' => $a->device?->name,
            'device_ip' => $a->device?->ip_address,
            'link_id' => $a->link_id,
            'severity' => $a->severity,
            'rule_type' => $a->rule_type,
            'message' => $a->message,
            'metadata' => $a->metadata,
            'status' => $a->status,
            'triggered_at' => $a->triggered_at?->toIso8601String(),
            'acknowledged_at' => $a->acknowledged_at?->toIso8601String(),
            'resolved_at' => $a->resolved_at?->toIso8601String(),
        ]);

        $counts = [
            'open' => Alert::where('status', 'open')->count(),
            'acknowledged' => Alert::where('status', 'acknowledged')->count(),
            'resolved' => Alert::where('status', 'resolved')->count(),
            'critical_open' => Alert::where('status', 'open')->where('severity', 'critical')->count(),
        ];

        $deliveryLogs = AlertDeliveryLog::query()
            ->with('channel:id,name,driver')
            ->orderByDesc('sent_at')
            ->limit(40)
            ->get()
            ->map(fn (AlertDeliveryLog $log) => [
                'id' => $log->id,
                'alert_id' => $log->alert_id,
                'channel_name' => $log->channel?->name ?? 'Channel #'.$log->channel_id,
                'event_type' => $log->event_type,
                'target_id' => $log->target_id,
                'retry_key' => $log->retry_key,
                'status' => $log->status,
                'http_status' => $log->http_status,
                'provider_request_id' => $log->provider_request_id,
                'error_message' => $log->error_message,
                'sent_at' => $log->sent_at?->toIso8601String(),
            ]);

        return Inertia::render('Alerts/Index', [
            'alerts' => $alerts,
            'counts' => $counts,
            'deliveryLogs' => $deliveryLogs,
            'filters' => [
                'status' => $status,
                'severity' => $severity,
            ],
        ]);
    }

    public function acknowledge(Request $request, Alert $alert): RedirectResponse
    {
        if ($alert->status === 'open') {
            $alert->update([
                'status' => 'acknowledged',
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()?->id,
            ]);
        }

        return back()->with('success', 'รับทราบรายการแจ้งเตือนเรียบร้อยแล้ว');
    }

    public function resolve(Alert $alert): RedirectResponse
    {
        if ($alert->status !== 'resolved') {
            $alert->update([
                'status' => 'resolved',
                'resolved_at' => now(),
            ]);
        }

        return back()->with('success', 'เปลี่ยนสถานะแจ้งเตือนเป็นแก้ไขแล้ว (Resolved)');
    }

    public function acknowledgeAll(Request $request): RedirectResponse
    {
        $updated = Alert::query()
            ->where('status', 'open')
            ->update([
                'status' => 'acknowledged',
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()?->id,
            ]);

        return back()->with('success', "รับทราบเหตุขัดข้องทั้งหมด {$updated} รายการแล้ว");
    }
}
