<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;

Artisan::command('netra:ensure-seeded', function () {
    if (User::query()->count() === 0) {
        $this->info('Database is empty. Seeding initial Admin and Netra topology data...');
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
    } else {
        $this->info('Database already seeded. Skipping initial seed.');
    }
})->purpose('Seed initial admin user and sample devices if database is empty');
