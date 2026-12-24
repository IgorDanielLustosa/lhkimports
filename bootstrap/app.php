<?php

use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\LimitStaffSession;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VisitorIp;
use App\Services\Audit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(VisitorIp::class);
        $middleware->append(SecurityHeaders::class);
        // Sessão por cookie e CSRF para o site; nenhum token fica no navegador.
        $middleware->statefulApi();
        $middleware->throttleApi();
        $middleware->alias([
            'ativo' => EnsureActive::class,
            'sessao' => LimitStaffSession::class,
            'permissao' => EnsurePermission::class,
        ]);
        // Não há página de login na API: visitantes recebem 401.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            $user = $request->user();
            $action = match (true) {
                ! $request->is('v1/*') => null,
                $response->getStatusCode() === 403 && $user !== null => 'acesso.negado',
                $response->getStatusCode() === 401 && $request->is('v1/admin/*') => 'acesso.sem_login',
                default => null,
            };
            if ($action) {
                rescue(fn () => Audit::limited($action.':'.($user?->id ?? $request->ip()), 10, fn () => Audit::log($action, null,
                    ['metodo' => $request->method(), 'endereco' => mb_substr($request->path(), 0, 200)], result: 'negado')));
            }

            return $response;
        });
    })->create();
