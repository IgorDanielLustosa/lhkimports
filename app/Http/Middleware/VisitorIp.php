<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Os pedidos dos visitantes chegam pelo servidor da loja. Com a chave certa, vale o endereço
 * informado por ele; sem isso, todos dividiriam o mesmo limite de tentativas.
 */
class VisitorIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('app.proxy_key');
        $ip = $request->header('X-LHK-Client-IP');

        if ($key !== '' && hash_equals($key, (string) $request->header('X-LHK-Proxy-Key')) && filter_var($ip, FILTER_VALIDATE_IP)) {
            $request->server->set('REMOTE_ADDR', $ip);
        }

        return $next($request);
    }
}
