<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with a complete demo dataset.
     *
     * Demo credentials are documented in {@see DemoUserSeeder}.
     */
    public function run(): void
    {
        $this->call([
            DemoUserSeeder::class,
            ServiceSeeder::class,
            ProviderSeeder::class,
            ClientSeeder::class,
            AppointmentSeeder::class,
        ]);
    }
}
