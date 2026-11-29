<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Appointment;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_has_appointments(): void
    {
        $client = Client::factory()->create();
        Appointment::factory()->for($client)->count(3)->create();

        $this->assertCount(3, $client->appointments);
    }
}
