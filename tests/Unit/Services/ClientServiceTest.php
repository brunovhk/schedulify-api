<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\ResourceInUseException;
use App\Filters\ClientFilters;
use App\Models\Appointment;
use App\Models\Client;
use App\Services\ClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ClientServiceTest extends TestCase
{
    use RefreshDatabase;

    private ClientService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ClientService;
    }

    public function test_paginate_orders_by_name_and_respects_page_size(): void
    {
        Client::factory()->create(['name' => 'Zara']);
        Client::factory()->create(['name' => 'Ana']);
        Client::factory()->create(['name' => 'Mia']);

        $page = $this->service->paginate(new ClientFilters, 2);

        $this->assertSame(['Ana', 'Mia'], array_map(static fn (Client $client): string => $client->name, $page->items()));
        $this->assertSame(3, $page->total());
    }

    public function test_paginate_filters_by_name_email_or_phone(): void
    {
        Client::factory()->create(['name' => 'Jane Doe', 'email' => 'jane@mail.test', 'phone' => '+1 555 0100']);
        Client::factory()->create(['name' => 'John Roe', 'email' => 'john@mail.test', 'phone' => '+1 555 0200']);

        $this->assertSame(['Jane Doe'], $this->names(new ClientFilters(search: 'doe')));
        $this->assertSame(['John Roe'], $this->names(new ClientFilters(search: 'john@')));
        $this->assertSame(['John Roe'], $this->names(new ClientFilters(search: '0200')));
        $this->assertSame([], $this->names(new ClientFilters(search: 'nobody')));
    }

    public function test_create_persists_client(): void
    {
        $client = $this->service->create(['name' => 'Jane Doe', 'email' => 'jane@mail.test']);

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'email' => 'jane@mail.test']);
    }

    public function test_update_changes_only_given_attributes(): void
    {
        $client = Client::factory()->create(['name' => 'Jane Doe', 'phone' => '+1 555 0100']);

        $updated = $this->service->update($client, ['phone' => '+1 555 0199']);

        $this->assertSame('+1 555 0199', $updated->phone);
        $this->assertSame('Jane Doe', $updated->name);
    }

    public function test_delete_removes_client_without_appointments(): void
    {
        $client = Client::factory()->create();

        $this->service->delete($client);

        $this->assertModelMissing($client);
    }

    public function test_delete_refuses_client_with_appointments(): void
    {
        $client = Client::factory()->create();
        Appointment::factory()->for($client)->create();

        $this->expectException(ResourceInUseException::class);

        try {
            $this->service->delete($client);
        } finally {
            $this->assertModelExists($client);
        }
    }

    /**
     * @return list<string>
     */
    private function names(ClientFilters $filters): array
    {
        return array_values(array_map(
            static fn (Client $client): string => $client->name,
            $this->service->paginate($filters, 15)->items(),
        ));
    }
}
