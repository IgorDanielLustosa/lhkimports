<?php

namespace App\Http\Middleware;

use App\Services\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Conta da equipe entra de novo a cada 12 horas, mesmo em uso contínuo. */
class LimitStaffSession
{
    public const KEY = 'entrou_em';

    private const SECONDS = 12 * 3600;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->user()?->isStaff()) {
            $session = $request->session();
            $since = $session->get(self::KEY);
            if ($since === null) {
                $session->put(self::KEY, now()->unix());
            } elseif (now()->unix() - $since > self::SECONDS) {
                Audit::log('logout', $request->user(), ['motivo' => 'limite de 12 horas']);
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();
                abort(401, 'Sua sessão terminou. Entre de novo.');
            }
        }

        return $next($request);
    }
}
