<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'usuario.activo' => \App\Http\Middleware\UsuarioActivo::class,
            'perfil.no_bloqueado' => \App\Http\Middleware\PerfilNoBloqueado::class,
            'admin' => \App\Http\Middleware\SoloAdministrador::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['detail' => 'Falta el token'], 401);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $detail = [];
                foreach ($e->errors() as $campo => $mensajes) {
                    foreach ($mensajes as $msg) {
                        $detail[] = [
                            'loc' => ['body', ...explode('.', (string) $campo)],
                            'msg' => $msg,
                            'type' => 'value_error',
                        ];
                    }
                }
                return response()->json(['detail' => $detail], 422);
            }
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['detail' => 'Recurso no encontrado'], 404);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = $e->getStatusCode();
                $mensaje = $e->getMessage();
                if ($mensaje === '' && $status === 404) {
                    $mensaje = 'Recurso no encontrado';
                } elseif ($mensaje === '' && $status === 403) {
                    $mensaje = 'No autorizado';
                } elseif ($mensaje === '' && $status === 401) {
                    $mensaje = 'Falta el token';
                }
                return response()->json(['detail' => $mensaje], $status, $e->getHeaders());
            }
        });
    })->create();
