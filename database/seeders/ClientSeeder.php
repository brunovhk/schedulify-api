<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;

class ClientSeeder extends Seeder
{
    public const int COUNT = 30;

    public function run(): void
    {
        Client::factory()->count(self::COUNT)->create();
    }
}
