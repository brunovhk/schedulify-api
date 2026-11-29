<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

final class UserRoleTest extends TestCase
{
    public function test_every_role_has_a_label(): void
    {
        $this->assertSame('Administrator', UserRole::Admin->label());
        $this->assertSame('Staff', UserRole::Staff->label());
    }

    public function test_backing_values_are_stable(): void
    {
        $this->assertSame(UserRole::Admin, UserRole::from('admin'));
        $this->assertSame(UserRole::Staff, UserRole::from('staff'));
        $this->assertNull(UserRole::tryFrom('owner'));
    }
}
