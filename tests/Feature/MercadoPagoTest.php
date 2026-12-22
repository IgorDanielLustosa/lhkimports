<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentEvent;
use App\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

class MercadoPagoTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private array $remote = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['marketplace.gateway' => 'mercadopago', 'marketplace.mercadopago' => ['token' => 'teste', 'webhook_secret' => 'segredo']]);
        $this->app->forgetInstance(PaymentGateway::class);
        Http::preventStrayRequests();
        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'pref', 'init_point' => 'https://www.mercadopago.com.br/pagar']),
            '*/v1/payments/*' => fn () => Http::response($this->remote),
        ]);
    }

    private function order(): Order
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant($this->makeStore())->id => 1]);
        $this->remote = ['id' => 555, 'status' => 'approved', 'transaction_amount' => 60.00, 'currency_id' => 'BRL', 'external_reference' => $order->id];

        return $order;
    }

    private function webhook(string $event = '1', ?int $ts = null, string $secret = 'segredo'): TestResponse
    {
        $ts = ($ts ?? time()) * 1000;
        $signature = hash_hmac('sha256', "id:555;request-id:req;ts:{$ts};", $secret);

        return $this->postJson('/v1/webhooks/mercadopago?data.id=555&type=payment', ['id' => $event, 'type' => 'payment'],
            ['x-signature' => "ts={$ts},v1={$signature}", 'x-request-id' => 'req']);
    }

    public function test_pagamento_valido_confirma_uma_unica_vez(): void
    {
        $order = $this->order();
        $this->assertSame('https://www.mercadopago.com.br/pagar', $order->payment->checkout_url);
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        $this->webhook('2')->assertOk();
        $this->assertSame('pago', $order->refresh()->status);
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_sem_credenciais_nao_cria_pedido_nem_aceita_aviso(): void
    {
        $variant = $this->makeVariant($this->makeStore());
        $user = $this->customer();
        $user->cartItems()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        config(['marketplace.mercadopago' => ['token' => '', 'webhook_secret' => '']]);
        $this->app->forgetInstance(PaymentGateway::class);

        $this->actingAs($user)->postJson('/v1/pedidos', [
            'address_id' => $this->makeAddress($user), 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 6000,
        ])->assertStatus(503);
        $this->webhook(secret: '')->assertUnauthorized();
        $this->assertSame([0, 10], [Order::count(), $variant->refresh()->stock]);
    }

    public function test_assinatura_falsa_ou_antiga_e_recusada(): void
    {
        $order = $this->order();
        $this->webhook(secret: 'errado')->assertUnauthorized();
        $this->webhook(ts: time() - 3600)->assertUnauthorized();
        $this->postJson('/v1/webhooks/mercadopago?data.id=555')->assertUnauthorized();
        $this->assertSame('aguardando_pagamento', $order->refresh()->status);
    }

    public function test_valor_ou_moeda_divergente_nao_confirma(): void
    {
        $order = $this->order();
        $this->remote['transaction_amount'] = 1.00;
        $this->webhook('1')->assertOk();
        $this->remote = ['transaction_amount' => 60.00, 'currency_id' => 'USD'] + $this->remote;
        $this->webhook('2')->assertOk();
        $this->assertSame('aguardando_pagamento', $order->refresh()->status);
        $this->assertSame(['valor_divergente', 'valor_divergente'], PaymentEvent::pluck('result')->all());
    }

    public function test_estorno_no_provedor_reverte_a_venda(): void
    {
        $order = $this->order();
        $this->webhook('1');
        $this->remote['status'] = 'charged_back';
        $this->webhook('2')->assertOk();
        $this->assertSame('reembolsado', $order->refresh()->status);
        $this->assertSame(0, (int) $order->sellerOrders()->first()->store->ledgerEntries()->sum('amount_cents'));
    }
}
