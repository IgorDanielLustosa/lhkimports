<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSeller
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->store?->isApproved(), 403, 'Sua loja ainda não está aprovada.');

        return $next($request);
    }
}
