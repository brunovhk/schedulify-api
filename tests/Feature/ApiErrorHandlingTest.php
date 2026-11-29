<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ApiErrorHandlingTest extends TestCase
{
    public function test_unknown_api_route_returns_json_404_without_accept_header(): void
    {
        $this->get('/api/does-not-exist')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    public function test_unsupported_http_method_returns_json_405(): void
    {
        $this->get('/api/auth/login')
            ->assertMethodNotAllowed()
            ->assertJsonStructure(['message']);
    }
}
