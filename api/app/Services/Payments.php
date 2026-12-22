<?php

namespace App\Services;

use App\Jobs\ProcessPaymentEvent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Payments\PaymentGateway;
use App\Payments\ProviderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Payments
{
    public function __construct(private PaymentGateway $gateway, private OrderFlow $flow) {}

    /** Cria a cobrança uma única vez por pedido e devolve o endereço de pagamento. */
    public function start(Order $order): Payment
    {
        $payment = Payment::firstOrCreate(['order_id' => $order->id], [
            'provider' => $this->gateway->name(),
            'status' => 'pendente',
            'amount_cents' => $order->total_cents,
        ]);

        if ($payment->checkout_url === null) {
            $checkout = $this->gateway->createCheckout($order);
            $payment->forceFill(['checkout_id' => $checkout['id'], 'checkout_url' => $checkout['url']])->save();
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

    public function process(PaymentEvent $event): void
    {
        // O aviso traz só um identificador; valor e situação vêm da consulta ao provedor.
        $remote = $this->gateway->find($event->provider_payment_id);

        DB::transaction(function () use ($event, $remote) {
            $event = PaymentEvent::lockForUpdate()->findOrFail($event->id);
            if ($event->processed_at !== null) {
                return;
            }
            $event->forceFill(['result' => $this->apply($remote), 'processed_at' => now()])->save();
        }, attempts: 3);
    }

    public function refund(Order $order, int $userId): void
    {
        $payment = $order->payment;

        if (! in_array($payment?->status, ['aprovado', 'reembolso_pendente'], true)) {
            throw ValidationException::withMessages(['status' => 'Este pedido não tem pagamento a reembolsar.']);
        }

        $this->gateway->refund($payment->provider_payment_id, 'reembolso-'.$order->id);

        DB::transaction(function () use ($order, $userId) {
            $this->settleRefund(Order::lockForUpdate()->findOrFail($order->id), $userId);
        }, attempts: 3);
    }

    private function apply(ProviderPayment $remote): string
    {
        $order = $remote->orderId ? Order::lockForUpdate()->find($remote->orderId) : null;
        $payment = $order?->payment()->lockForUpdate()->first();

        if (! $payment) {
            return 'pedido_desconhecido';
        }

        if ($remote->status === 'reembolsado') {
            if ($payment->provider_payment_id !== $remote->id) {
                return 'ignorado';
            }
            $this->settleRefund($order);

            return 'reembolsado';
        }

        if ($remote->status !== 'aprovado') {
            return $remote->status;
        }

        if ($payment->provider_payment_id === $remote->id) {
            return 'ja_confirmado';
        }

        if ($payment->provider_payment_id !== null) {
            Audit::log('pagamento.duplicado', $order, ['pagamento' => $remote->id]);

            return 'pagamento_duplicado';
        }

        if ($remote->amountCents !== $payment->amount_cents || $remote->currency !== $payment->currency) {
            Audit::log('pagamento.divergente', $order, ['recebido' => $remote->amountCents, 'esperado' => $payment->amount_cents]);

            return 'valor_divergente';
        }

        $payment->provider_payment_id = $remote->id;

        if ($order->status !== 'aguardando_pagamento') {
            // Pagou depois do cancelamento: o estoque já foi liberado, então o valor deve ser devolvido.
            $payment->forceFill(['status' => 'reembolso_pendente'])->save();
            Audit::log('pagamento.apos_cancelamento', $order);

            return 'reembolso_pendente';
        }

        $payment->forceFill(['status' => 'aprovado'])->save();
        $this->flow->markPaid($order);

        return 'aprovado';
    }

    private function settleRefund(Order $order, ?int $userId = null): void
    {
        $payment = $order->payment()->lockForUpdate()->first();

        if ($payment->status === 'reembolsado') {
            return;
        }

        $payment->forceFill(['status' => 'reembolsado'])->save();

        if (! in_array($order->status, ['cancelado', 'reembolsado'], true)) {
            $this->flow->markRefunded($order, $userId);
        }
    }
}
