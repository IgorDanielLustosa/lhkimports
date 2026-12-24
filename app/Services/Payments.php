<?php

namespace App\Services;

use App\Jobs\ProcessPaymentEvent;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Payments\GatewayError;
use App\Payments\PaymentGateway;
use App\Payments\ProviderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class Payments
{
    private const LOOKUP = 'consulta-';

    public function __construct(private PaymentGateway $gateway, private OrderFlow $flow, private Refunds $refunds) {}

    /** Cria a cobrança uma única vez por pedido e devolve o endereço de pagamento. */
    public function start(Order $order): Payment
    {
        $payment = Payment::firstOrCreate(['order_id' => $order->id], [
            'provider' => $this->gateway->name(),
            'status' => 'pendente',
            'amount_cents' => $order->total_cents,
        ]);

        if ($payment->checkout_url === null) {
            try {
                $checkout = $this->gateway->createCheckout($order);
            } catch (Throwable $error) {
                $this->audit('pagamento.falha_comunicacao', $order, $payment, 'erro',
                    ['etapa' => 'criação da cobrança', 'erro' => GatewayError::from($error)->toArray(), 'nova_tentativa' => 'quando o cliente tentar pagar de novo']);

                throw $error;
            }
            $payment->forceFill(['checkout_id' => $checkout['id'], 'checkout_url' => $checkout['url']])->save();
            $this->audit('pagamento.iniciado', $order, $payment, 'pendente', status: 'iniciado');
        }

        return $payment;
    }

    /** Guarda o aviso do provedor e agenda o processamento. Avisos repetidos não são reprocessados. */
    public function receive(string $eventId, string $paymentId): void
    {
        $event = PaymentEvent::firstOrCreate(
            ['provider' => $this->gateway->name(), 'event_id' => $eventId],
            ['provider_payment_id' => $paymentId],
        );

        if ($event->processed_at === null) {
            ProcessPaymentEvent::dispatch($event->id);
        }
    }

    /** Procura no provedor um pagamento cujo aviso não chegou. Usado antes de cancelar por falta de pagamento. */
    public function recover(Order $order): void
    {
        if ($order->payment?->checkout_id === null) {
            return;
        }
        foreach ($this->gateway->paymentsOf($order) as $paymentId) {
            // Um registro por consulta: a situação pode ter mudado desde a anterior.
            $this->process(PaymentEvent::create(['provider' => $this->gateway->name(), 'provider_payment_id' => $paymentId,
                'event_id' => self::LOOKUP.Str::ulid()]));
        }
    }

    public function process(PaymentEvent $event, bool $willRetry = false): void
    {
        Audit::automatic(self::isLookup($event->event_id) ? 'processamento' : 'webhook', function () use ($event, $willRetry) {
            try {
                // O aviso traz só um identificador; valor e situação vêm da consulta ao provedor.
                $remote = $this->gateway->find($event->provider_payment_id);
            } catch (Throwable $error) {
                $payment = Payment::where('provider', $event->provider)->where('provider_payment_id', $event->provider_payment_id)->first();
                Audit::log('pagamento.falha_comunicacao', $payment?->order, ['etapa' => 'consulta após o aviso', 'webhook_evento' => $event->event_id,
                    'erro' => GatewayError::from($error)->toArray(), 'nova_tentativa_automatica' => $willRetry],
                    result: 'erro', payment: $payment, transaction: $event->provider_payment_id, status: 'falha_comunicacao');

                throw $error;
            }

            DB::transaction(function () use ($event, $remote) {
                $event = PaymentEvent::lockForUpdate()->findOrFail($event->id);
                if ($event->processed_at !== null) {
                    return;
                }
                $event->forceFill(['result' => $this->apply($remote, $event->event_id), 'processed_at' => now()])->save();
            }, attempts: 3);
        });
    }

    private function apply(ProviderPayment $remote, string $eventId): string
    {
        $order = $remote->orderId ? Order::lockForUpdate()->find($remote->orderId) : null;
        $payment = $order?->payment()->lockForUpdate()->first();

        if (! $payment) {
            return 'pedido_desconhecido';
        }

        if ($payment->provider_payment_id === $remote->id) {
            $payment->forceFill(['provider_status' => $remote->rawStatus, 'provider_detail' => $remote->detail, 'method' => $remote->method ?? $payment->method])->save();
            $this->refunds->sync($order, $payment, $remote, self::isLookup($eventId) ? 'consulta' : 'webhook', self::isLookup($eventId) ? null : $eventId);

            return $payment->status === 'reembolsado' ? 'reembolsado' : 'ja_confirmado';
        }

        if ($remote->status === 'reembolsado') {
            return 'ignorado';
        }

        $log = fn (string $action, string $result, array $details = [], array $before = [], array $after = []) => $this->audit($action, $order, $payment, $result,
            (self::isLookup($eventId) ? ['origem' => 'consulta ao gateway, sem aviso recebido'] : ['webhook_evento' => $eventId, 'webhook_assinatura' => 'válida'])
            + ['retorno' => ['situacao' => $remote->rawStatus, 'detalhe' => $remote->detail]] + $details,
            $before, $after, $remote->id, $remote->method, $remote->status);

        if ($remote->status !== 'aprovado') {
            // O gateway avisa várias vezes sobre a mesma situação: registra uma.
            if (! AuditLog::where('transaction_id', $remote->id)->where('action', 'pagamento.'.$remote->status)->exists()) {
                $log('pagamento.'.$remote->status, match ($remote->status) {
                    'recusado' => 'negado', 'cancelado', 'expirado' => 'erro', default => 'pendente',
                });
            }

            return $remote->status;
        }

        if ($payment->provider_payment_id !== null) {
            $log('pagamento.duplicado', 'erro', ['ja_pago_por' => $payment->provider_payment_id]);

            return 'pagamento_duplicado';
        }

        if ($remote->amountCents !== $payment->amount_cents || $remote->currency !== $payment->currency) {
            $log('pagamento.divergente', 'erro', ['recebido_centavos' => $remote->amountCents, 'moeda_recebida' => $remote->currency]);

            return 'valor_divergente';
        }

        $payment->forceFill(['provider_payment_id' => $remote->id, 'provider_status' => $remote->rawStatus,
            'provider_detail' => $remote->detail, 'method' => $remote->method]);
        $before = ['pagamento' => $payment->status, 'pedido' => $order->status];

        if ($order->status !== 'aguardando_pagamento') {
            // Pagou depois do cancelamento: o estoque já foi liberado, então o valor deve ser devolvido.
            $payment->forceFill(['status' => 'reembolso_pendente'])->save();
            $log('pagamento.apos_cancelamento', 'pendente', [], $before, ['pagamento' => 'reembolso_pendente', 'pedido' => $order->status]);

            return 'reembolso_pendente';
        }

        $payment->forceFill(['status' => 'aprovado'])->save();
        $log('pagamento.aprovado', 'sucesso', [], $before, ['pagamento' => 'aprovado', 'pedido' => 'pago']);
        $this->flow->markPaid($order);

        return 'aprovado';
    }

    private static function isLookup(string $eventId): bool
    {
        return str_starts_with($eventId, self::LOOKUP);
    }

    private function audit(string $action, Order $order, Payment $payment, string $result, array $details = [], array $before = [], array $after = [],
        ?string $transaction = null, ?string $method = null, ?string $status = null): void
    {
        Audit::log($action, $order, ['transacao_interna' => $payment->id, 'valor_centavos' => $payment->amount_cents, 'moeda' => $payment->currency] + $details,
            result: $result, before: $before, after: $after, order: $order, payment: $payment, transaction: $transaction, method: $method,
            status: $status ?? 'falha_comunicacao');
    }
}
