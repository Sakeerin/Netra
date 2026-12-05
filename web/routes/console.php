<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('netra:ensure-seeded', function () {
    if (User::query()->count() === 0) {
        $this->info('Database is empty. Seeding initial Admin and Netra topology data...');
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
    } else {
        $this->info('Database already seeded. Skipping initial seed.');
    }
})->purpose('Seed initial admin user and sample devices if database is empty');

// Phase 4 Enterprise Schedules:
// 1. Run Application, Hardware Sensor, Proxmox & SSL Expiry probes every 5 minutes
Schedule::command('netra:run-probes')->everyFiveMinutes()->withoutOverlapping();

// 2. Push Weekly Network Health Summary Flex Message to LINE Groups every Monday at 08:00 (Asia/Bangkok)
Schedule::command('netra:send-weekly-report')
    ->weeklyOn(1, '08:00')
    ->timezone(config('app.timezone', 'Asia/Bangkok'));
