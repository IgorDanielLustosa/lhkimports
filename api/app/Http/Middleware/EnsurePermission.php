<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Equipe interna: exige a permissão e a verificação em duas etapas ativa. */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        abort_unless($user->hasPermission($permission), 403, 'Você não tem permissão para esta ação.');
        abort_unless($user->hasMfa(), 403, 'Ative a verificação em duas etapas para acessar o painel.');

        return $next($request);
    }
}
