<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Notifications\LineMessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LineWebhookController extends Controller
{
    public const DISCOVERED_TARGETS_CACHE_KEY = 'netra:line:discovered_targets';

    public function handle(Request $request, LineMessagingService $lineService): JsonResponse
    {
        $events = $request->input('events', []);
        $accessToken = (string) $request->attributes->get('line_access_token', config('netra.line.channel_access_token', ''));

        $discoveredNow = [];

        foreach ($events as $event) {
            $type = (string) ($event['type'] ?? '');
            $source = $event['source'] ?? [];
            $sourceType = (string) ($source['type'] ?? 'user');
            $targetId = (string) ($source['groupId'] ?? $source['roomId'] ?? $source['userId'] ?? '');
            $replyToken = (string) ($event['replyToken'] ?? '');

            $isNetraIdCommand = $type === 'message'
                && ($event['message']['type'] ?? '') === 'text'
                && strtolower(trim((string) ($event['message']['text'] ?? ''))) === '/netra-id';

            if (($type === 'join' || $isNetraIdCommand) && $targetId !== '') {
                $this->storeDiscoveredTarget($targetId, $sourceType);
                $discoveredNow[] = $targetId;

                if ($replyToken !== '' && $accessToken !== '') {
                    $label = strtoupper($sourceType);
                    $replyText = "✅ Netra NOC Bot เชื่อมต่อสำเร็จ!\n"
                        ."ประเภทเป้าหมาย: {$label}\n"
                        ."Target ID: {$targetId}\n\n"
                        ."คุณสามารถกดปุ่มเลือก Target ID นี้ในหน้า Settings > ช่องทางแจ้งเตือน (LINE) ได้ทันที";

                    $lineService->replyTextMessage($accessToken, $replyToken, $replyText);
                }
            }
        }

        return response()->json([
            'ok' => true,
            'discovered_targets' => $discoveredNow,
        ]);
    }

    private function storeDiscoveredTarget(string $targetId, string $sourceType): void
    {
        $existing = Cache::get(self::DISCOVERED_TARGETS_CACHE_KEY, []);
        $items = is_array($existing) ? $existing : [];

        $items[$targetId] = [
            'target_id' => $targetId,
            'source_type' => $sourceType,
            'discovered_at' => now()->toIso8601String(),
        ];

        // Keep most recent 20 discovered targets for 7 days
        $items = array_slice($items, -20, 20, true);
        Cache::put(self::DISCOVERED_TARGETS_CACHE_KEY, $items, now()->addDays(7));
    }
}
