<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Models\Alert;
use App\Models\Device;
use App\Models\TopologyLink;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/devices');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Phase 1 Core: Device Inventory & SNMP Connection Test
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::put('/devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
    Route::post('/devices/test-snmp', [DeviceController::class, 'testConnection'])->name('devices.test-snmp');

    // Phase 2 & 3 Preview Routes (Sidebar navigation ready)
    Route::get('/topology', function () {
        return Inertia::render('PlaceholderPhase', [
            'title' => 'Network Diagram (Auto-Topology)',
            'phase' => 'Phase 2',
            'description' => 'Interactive Vue Flow + ELK.js NOC Topology Canvas พร้อมแสดงลิงก์จาก LLDP/CDP และ MAC+ARP',
            'stats' => [
                'devices' => Device::count(),
                'links' => TopologyLink::count(),
            ],
        ]);
    })->name('topology.index');

    Route::get('/network/port-mac', function () {
        return Inertia::render('PlaceholderPhase', [
            'title' => 'เครือข่าย: พอร์ต / MAC / ARP',
            'phase' => 'Phase 3',
            'description' => 'ตารางค้นหาอุปกรณ์ปลายทางจาก MAC Address, IP Address และพอร์ตสวิตช์ทั่วทั้งองค์กร',
            'stats' => [
                'devices' => Device::count(),
                'links' => TopologyLink::count(),
            ],
        ]);
    })->name('network.port-mac');

    Route::get('/alerts', function () {
        return Inertia::render('PlaceholderPhase', [
            'title' => 'การแจ้งเตือน (NOC Alerts)',
            'phase' => 'Phase 3',
            'description' => 'ศูนย์รวมเหตุขัดข้องเครือข่าย Acknowledge / Resolve และประวัติการส่งแจ้งเตือนผ่าน LINE Flex Message',
            'stats' => [
                'devices' => Alert::where('status', 'open')->count(),
                'links' => Alert::count(),
            ],
        ]);
    })->name('alerts.index');

    Route::get('/settings/notifications', function () {
        return Inertia::render('PlaceholderPhase', [
            'title' => 'ตั้งค่าช่องทางแจ้งเตือน (LINE Messaging API)',
            'phase' => 'Phase 3',
            'description' => 'เชื่อมต่อ LINE Official Account, ดึง Group ID อัตโนมัติผ่าน Webhook และตั้งค่า Cooldown / Quiet Hours',
            'stats' => [
                'devices' => Device::count(),
                'links' => TopologyLink::count(),
            ],
        ]);
    })->name('settings.notifications');
});
