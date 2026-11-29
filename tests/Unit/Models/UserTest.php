<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class UserTest extends TestCase
{
    public function test_password_is_hashed_when_assigned(): void
    {
        $user = new User(['name' => 'Jane Doe', 'email' => 'jane@example.com', 'password' => 'secret-password']);

        $this->assertNotSame('secret-password', $user->password);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_email_verified_at_is_cast_to_datetime(): void
    {
        $user = new User;
        $user->email_verified_at = Carbon::parse('2026-01-15 10:00:00');

        $this->assertInstanceOf(Carbon::class, $user->email_verified_at);
    }

    public function test_sensitive_attributes_are_hidden_from_serialization(): void
    {
        $user = new User(['name' => 'Jane Doe', 'email' => 'jane@example.com', 'password' => 'secret-password']);

        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }
}
