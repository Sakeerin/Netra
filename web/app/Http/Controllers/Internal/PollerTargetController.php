<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Resources\PollerTargetResource;
use App\Models\Device;
use Illuminate\Http\JsonResponse;

class PollerTargetController extends Controller
{
    public function index(): JsonResponse
    {
        $targets = Device::query()
            ->where('is_managed', true)
            ->whereNotNull('ip_address')
            ->orderBy('id')
            ->get();

        return response()->json([
            'poll_interval_sec' => (int) config('netra.poll_interval_sec', 60),
            'topology_interval_sec' => (int) config('netra.topology_interval_sec', 300),
            'targets' => PollerTargetResource::collection($targets)->resolve(),
        ]);
    }
}
