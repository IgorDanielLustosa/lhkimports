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

        $detail = $payment['status_detail'] ?? null;

        return new ProviderPayment(
            id: (string) $payment['id'],
            status: match ($payment['status']) {
                'approved' => 'aprovado',
                'refunded', 'charged_back' => 'reembolsado',
                'rejected' => 'recusado',
                'cancelled' => $detail === 'expired' ? 'expirado' : 'cancelado',
                'in_process', 'authorized' => 'em_processamento',
                default => 'pendente',
            },
            amountCents: $this->cents($payment['transaction_amount']),
            currency: $payment['currency_id'],
            orderId: $payment['external_reference'] ?? null,
            method: match (true) {
                ($payment['payment_method_id'] ?? null) === 'pix' => 'pix',
                ! isset($payment['payment_type_id']) => null,
                default => ['credit_card' => 'credito', 'debit_card' => 'debito', 'ticket' => 'boleto'][$payment['payment_type_id']] ?? 'outros',
            },
            rawStatus: $payment['status'],
            detail: $detail,
            refunds: array_map($this->toRefund(...), array_values($payment['refunds'] ?? [])),
        );
    }

    public function paymentsOf(Order $order): array
    {
        $found = $this->http()->get('/v1/payments/search', ['external_reference' => $order->id, 'sort' => 'date_created', 'criteria' => 'desc'])
            ->throw()->json('results');

        return array_values(array_map(fn (array $payment) => (string) $payment['id'],
            array_filter((array) $found, fn ($payment) => ($payment['external_reference'] ?? null) === $order->id)));
    }

    public function refund(string $paymentId, int $amountCents, bool $total, string $idempotencyKey): ProviderRefund
    {
        $refund = $this->http()
            // Sem este cabeçalho, um estorno em andamento voltaria como erro 400 e pareceria recusado.
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey, 'X-Render-In-Process-Refunds' => 'true'])
            // Sem valor, o Mercado Pago devolve o total.
            ->post('/v1/payments/'.$this->id($paymentId).'/refunds', $total ? [] : ['amount' => $amountCents / 100])->throw()->json();

        return $this->toRefund($refund);
    }

    private function toRefund(array $refund): ProviderRefund
    {
        $status = (string) ($refund['status'] ?? '');

        return new ProviderRefund(
            id: (string) $refund['id'],
            status: match ($status) {
                'approved' => 'aprovado',
                'rejected', 'cancelled' => 'recusado',
                default => 'pendente',
            },
            amountCents: $this->cents($refund['amount'] ?? 0),
            rawStatus: mb_substr($status, 0, 30),
        );
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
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
