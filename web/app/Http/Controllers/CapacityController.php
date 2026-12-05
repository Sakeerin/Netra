<?php

namespace App\Http\Controllers;

use App\Services\CapacityForecastService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CapacityController extends Controller
{
    public function index(Request $request, CapacityForecastService $forecastService): Response
    {
        $windowDays = (int) $request->query('days', 30);
        if (! in_array($windowDays, [7, 30, 90], true)) {
            $windowDays = 30;
        }

        $analysis = $forecastService->analyze($windowDays);

        return Inertia::render('Capacity/Index', [
            'windowDays' => $analysis['window_days'],
            'summary' => $analysis['summary'],
            'items' => $analysis['items'],
        ]);
    }
}
