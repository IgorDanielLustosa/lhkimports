<?php

namespace App\Payments;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SensitiveParameter;

class MercadoPagoGateway implements PaymentGateway
{
    public function __construct(#[SensitiveParameter] private string $token, #[SensitiveParameter] private string $webhookSecret) {}

    public function name(): string
    {
        return 'mercadopago';
    }

    public function createCheckout(Order $order): array
    {
        $back = config('app.frontend_url').'/pedido/'.$order->id;

        $preference = $this->http()->withHeader('X-Idempotency-Key', 'checkout-'.$order->id)->post('/checkout/preferences', [
            'items' => [[
                'id' => $order->id,
                'title' => 'Pedido LHK Imports',
                'quantity' => 1,
                'currency_id' => 'BRL',
                'unit_price' => $order->total_cents / 100,
            ]],
            'external_reference' => $order->id,
            'notification_url' => config('app.url').'/v1/webhooks/mercadopago',
            // A volta do cliente não confirma nada: só o webhook confirma.
            'back_urls' => ['success' => $back, 'pending' => $back, 'failure' => $back],
            'expires' => true,
            'expiration_date_to' => $order->expires_at->format('Y-m-d\TH:i:s.vP'),
        ])->throw()->json();

        return ['id' => $preference['id'], 'url' => $preference['init_point']];
    }

    public function find(string $paymentId): ProviderPayment
    {
        $payment = $this->http()->get('/v1/payments/'.$this->id($paymentId))->throw()->json();

        return new ProviderPayment(
            id: (string) $payment['id'],
            status: match ($payment['status']) {
                'approved' => 'aprovado',
                'refunded', 'charged_back' => 'reembolsado',
                'rejected', 'cancelled' => 'recusado',
                default => 'pendente',
            },
            amountCents: (int) round($payment['transaction_amount'] * 100),
            currency: $payment['currency_id'],
            orderId: $payment['external_reference'] ?? null,
        );
    }

    public function refund(string $paymentId, string $idempotencyKey): void
    {
        $this->http()->withHeader('X-Idempotency-Key', $idempotencyKey)
            ->post('/v1/payments/'.$this->id($paymentId).'/refunds')->throw();
    }

    /** Confere a assinatura HMAC e recusa avisos com mais de 10 minutos. */
    public function validSignature(Request $request, string $paymentId): bool
    {
        parse_str(str_replace([',', ' '], ['&', ''], (string) $request->header('x-signature')), $parts);
        $ts = $parts['ts'] ?? null;
        $signature = $parts['v1'] ?? null;

        if (! is_string($ts) || ! ctype_digit($ts) || ! is_string($signature) || $this->webhookSecret === '') {
            return false;
        }

        $seconds = strlen($ts) > 10 ? intdiv((int) $ts, 1000) : (int) $ts;
        $manifest = 'id:'.strtolower($paymentId).';request-id:'.$request->header('x-request-id').';ts:'.$ts.';';

        return abs(time() - $seconds) <= 600
            && hash_equals(hash_hmac('sha256', $manifest, $this->webhookSecret), $signature);
    }

    private function id(string $paymentId): string
    {
        return ctype_digit($paymentId) ? $paymentId : throw new InvalidArgumentException('Identificador de pagamento inválido.');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.mercadopago.com')->withToken($this->token)
            ->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }
}
