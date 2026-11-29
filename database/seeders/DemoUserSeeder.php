<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeds the documented demo accounts used to evaluate the API.
 *
 * | Role  | Email                  | Password |
 * |-------|------------------------|----------|
 * | Admin | admin@schedulify.test  | password |
 * | Staff | staff@schedulify.test  | password |
 */
class DemoUserSeeder extends Seeder
{
    public const string ADMIN_EMAIL = 'admin@schedulify.test';

    public const string STAFF_EMAIL = 'staff@schedulify.test';

    public const string PASSWORD = 'password';

    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Demo Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => self::PASSWORD,
        ]);

        User::factory()->create([
            'name' => 'Demo Staff',
            'email' => self::STAFF_EMAIL,
            'password' => self::PASSWORD,
        ]);
    }
}
