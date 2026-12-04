<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\NotificationChannelController;
use App\Http\Controllers\PortMacController;
use App\Http\Controllers\TopologyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/topology');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Phase 1: Device Inventory & SNMP Connection Test
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::put('/devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
    Route::post('/devices/test-snmp', [DeviceController::class, 'testConnection'])->name('devices.test-snmp');

    // Phase 2 & 3: Interactive Auto-Topology Network Diagram, Layout & TimescaleDB Metrics
    Route::get('/topology', [TopologyController::class, 'index'])->name('topology.index');
    Route::get('/api/topology', [TopologyController::class, 'data'])->name('api.topology.data');
    Route::post('/api/topology/layout', [TopologyController::class, 'saveLayout'])->name('api.topology.layout');
    Route::get('/api/topology/metrics', [TopologyController::class, 'metrics'])->name('api.topology.metrics');

    // Phase 3: Port / MAC / ARP Lookup Table
    Route::get('/network/port-mac', [PortMacController::class, 'index'])->name('network.port-mac');

    // Phase 3: NOC Alerts Center & Delivery Audit
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::post('/alerts/acknowledge-all', [AlertController::class, 'acknowledgeAll'])->name('alerts.acknowledge-all');
    Route::post('/alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->name('alerts.acknowledge');
    Route::post('/alerts/{alert}/resolve', [AlertController::class, 'resolve'])->name('alerts.resolve');

    // Phase 3: LINE Messaging API & Notification Channel Settings
    Route::get('/settings/notifications', [NotificationChannelController::class, 'index'])->name('settings.notifications');
    Route::post('/settings/notifications', [NotificationChannelController::class, 'store'])->name('settings.notifications.store');
    Route::put('/settings/notifications/{channel}', [NotificationChannelController::class, 'update'])->name('settings.notifications.update');
    Route::delete('/settings/notifications/{channel}', [NotificationChannelController::class, 'destroy'])->name('settings.notifications.destroy');
    Route::post('/settings/notifications/{channel}/test', [NotificationChannelController::class, 'sendTest'])->name('settings.notifications.test');
});
