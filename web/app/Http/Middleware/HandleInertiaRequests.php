<?php

namespace App\Http\Middleware;

use App\Models\Alert;
use App\Models\Device;
use App\Models\ServiceProbe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $navCounts = [
            'openAlerts' => 0,
            'totalDevices' => 0,
            'downDevices' => 0,
            'probeIssues' => 0,
        ];

        if ($request->user()) {
            try {
                if (Schema::hasTable('devices')) {
                    $navCounts['totalDevices'] = Device::query()->count();
                    $navCounts['downDevices'] = Device::query()->whereIn('status', ['down', 'critical'])->count();
                    $navCounts['openAlerts'] = Alert::query()->where('status', 'open')->count();
                }
                if (Schema::hasTable('service_probes')) {
                    $navCounts['probeIssues'] = ServiceProbe::query()
                        ->where('is_active', true)
                        ->whereIn('status', ['warning', 'critical'])
                        ->count();
                }
            } catch (Throwable) {
                // Ignore if database not yet migrated
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role,
                ] : null,
            ],
            'navCounts' => $navCounts,
            'pollIntervalSec' => (int) config('netra.poll_interval_sec', 60),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
