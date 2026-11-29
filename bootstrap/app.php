<?php

declare(strict_types=1);

use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [ForceJsonResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Route-model-binding misses: answer "Provider not found." instead of
        // leaking the fully-qualified model class name.
        $exceptions->render(function (NotFoundHttpException $e, Request $request): ?JsonResponse {
            $previous = $e->getPrevious();

            if (! $request->is('api/*') || ! $previous instanceof ModelNotFoundException) {
                return null;
            }

            return new JsonResponse([
                'message' => class_basename($previous->getModel()).' not found.',
                'code' => 'not_found',
            ], JsonResponse::HTTP_NOT_FOUND);
        });
    })->create();
