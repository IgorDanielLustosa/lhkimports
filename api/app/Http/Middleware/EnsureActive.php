<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->suspended_at !== null, 403, 'Conta suspensa. Fale com o atendimento.');

        return $next($request);
    }
}
