<?php

declare(strict_types=1);

namespace Tests\Feature\Docs;

use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Guards the published API documentation against drifting from the code:
 * every route must be documented, every reference must resolve, and the
 * Postman collection may only target documented endpoints.
 */
final class ApiDocumentationTest extends TestCase
{
    private const array HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * @return array<string, mixed>
     */
    private function spec(): array
    {
        $json = file_get_contents(storage_path('api-docs/api-docs.json'));
        $this->assertIsString($json, 'Run `php artisan l5-swagger:generate` to build the OpenAPI spec.');

        $spec = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($spec);

        return $spec;
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function paths(): array
    {
        $paths = $this->spec()['paths'] ?? null;
        $this->assertIsArray($paths);

        return $paths;
    }

    /**
     * "METHOD /path" for every documented operation.
     *
     * @return list<string>
     */
    private function documentedOperations(): array
    {
        $operations = [];

        foreach ($this->paths() as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                if (in_array($method, self::HTTP_METHODS, true)) {
                    $operations[] = strtoupper($method).' '.$path;
                }
            }
        }

        return $operations;
    }

    public function test_swagger_ui_and_spec_are_served(): void
    {
        $this->get('/api/documentation')->assertOk()->assertSee('Schedulify API');

        $this->get('/docs')->assertOk()->assertJsonPath('info.title', 'Schedulify API');
    }

    public function test_spec_targets_openapi_3_with_bearer_security(): void
    {
        $spec = $this->spec();

        $this->assertStringStartsWith('3.0', $spec['openapi']);
        $this->assertSame('http', $spec['components']['securitySchemes']['bearerAuth']['type']);
        $this->assertSame('bearer', $spec['components']['securitySchemes']['bearerAuth']['scheme']);
    }

    public function test_every_api_route_is_documented(): void
    {
        $documented = $this->documentedOperations();
        $missing = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $uri = '/'.$route->uri();

            if (! str_starts_with($uri, '/api/') || in_array($uri, ['/api/documentation', '/api/oauth2-callback'], true)) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                // apiResource registers PUT and PATCH for updates; PATCH is the documented verb.
                if ($method === 'PUT' && in_array("PATCH {$uri}", $documented, true)) {
                    continue;
                }

                if (! in_array("{$method} {$uri}", $documented, true)) {
                    $missing[] = "{$method} {$uri}";
                }
            }
        }

        $this->assertSame([], $missing, 'Undocumented routes: annotate them and run `php artisan l5-swagger:generate`.');
    }

    public function test_every_protected_operation_requires_a_bearer_token_and_documents_401(): void
    {
        $public = ['login'];

        foreach ($this->paths() as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! in_array($method, self::HTTP_METHODS, true) || in_array($operation['operationId'], $public, true)) {
                    continue;
                }

                $this->assertSame([['bearerAuth' => []]], $operation['security'] ?? null, "{$method} {$path} must require bearerAuth.");
                $this->assertArrayHasKey('401', $operation['responses'], "{$method} {$path} must document 401.");
            }
        }
    }

    public function test_every_operation_has_a_unique_id_summary_and_tag(): void
    {
        $ids = [];

        foreach ($this->paths() as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! in_array($method, self::HTTP_METHODS, true)) {
                    continue;
                }

                $this->assertNotEmpty($operation['summary'] ?? null, "{$method} {$path} needs a summary.");
                $this->assertNotEmpty($operation['tags'] ?? null, "{$method} {$path} needs a tag.");
                $ids[] = $operation['operationId'];
            }
        }

        $this->assertSame(array_unique($ids), $ids, 'operationId values must be unique.');
    }

    public function test_every_reference_resolves(): void
    {
        $spec = $this->spec();
        $unresolved = [];

        array_walk_recursive($spec, function (mixed $value, string|int $key) use ($spec, &$unresolved): void {
            if ($key !== '$ref' || ! is_string($value)) {
                return;
            }

            $node = $spec;

            foreach (explode('/', substr($value, 2)) as $segment) {
                if (! is_array($node) || ! array_key_exists($segment, $node)) {
                    $unresolved[] = $value;

                    return;
                }

                $node = $node[$segment];
            }
        });

        $this->assertSame([], array_values(array_unique($unresolved)));
    }

    public function test_postman_collection_only_targets_documented_endpoints(): void
    {
        $json = file_get_contents(base_path('docs/postman/schedulify-api.postman_collection.json'));
        $this->assertIsString($json);
        $collection = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($collection);

        $documented = $this->documentedOperations();
        $requests = 0;

        foreach ($collection['item'] as $folder) {
            foreach ($folder['item'] as $item) {
                $requests++;
                $path = '/'.implode('/', $item['request']['url']['path']);
                // Postman variables ({{providerId}}) stand in for OpenAPI path parameters ({provider}).
                $pattern = '#^'.preg_replace('/\\\\\{\\\\\{\w+\\\\\}\\\\\}/', '\{\w+\}', preg_quote($path, '#')).'$#';
                $method = $item['request']['method'];

                $match = array_filter(
                    $documented,
                    static fn (string $operation): bool => str_starts_with($operation, "{$method} ")
                        && preg_match($pattern, substr($operation, strlen($method) + 1)) === 1,
                );

                $this->assertNotEmpty($match, "Postman request \"{$item['name']}\" ({$method} {$path}) is not documented.");
            }
        }

        $this->assertGreaterThanOrEqual(count($documented), $requests, 'Every documented operation should have a Postman request.');
    }
}
