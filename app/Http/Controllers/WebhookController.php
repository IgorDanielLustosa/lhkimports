<?php

namespace App\Http\Controllers;

use App\Payments\MercadoPagoGateway;
use App\Payments\PaymentGateway;
use App\Services\Audit;
use App\Services\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function mercadoPago(Request $request, PaymentGateway $gateway, Payments $payments): JsonResponse
    {
        abort_unless($gateway instanceof MercadoPagoGateway, 404);

        // O PHP troca "data.id" por "data_id" nos parâmetros do endereço.
        $paymentId = $request->query('data_id');
        if (! is_string($paymentId) || ! $gateway->validSignature($request, $paymentId)) {
            Audit::limited('webhook', 20, fn () => Audit::log('webhook.recusado', null, ['aviso' => is_string($paymentId) ? mb_substr($paymentId, 0, 40) : null], result: 'negado'));
            abort(401);
        }

        if ($request->input('type') === 'payment' && ctype_digit($paymentId)) {
            $eventId = $request->input('id');
            $payments->receive(is_scalar($eventId) ? mb_substr((string) $eventId, 0, 150) : hash('sha256', $request->getContent()), $paymentId);
        }

        return response()->json(['received' => true]);
    }
}
