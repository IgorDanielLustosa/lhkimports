<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Notifications\Aviso;
use App\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class MercadoPagoTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private array $remote = [];

    private array $search = [];

    private int $searchStatus = 200;

    private array $account = ['status' => 200, 'body' => []];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['loja.gateway' => 'mercadopago', 'loja.mercadopago' => ['token' => 'teste', 'webhook_secret' => 'segredo']]);
        $this->app->forgetInstance(PaymentGateway::class);
        Http::preventStrayRequests();
        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'pref', 'init_point' => 'https://www.mercadopago.com.br/pagar']),
            '*/users/me' => fn () => Http::response($this->account['body'], $this->account['status']),
            '*/v1/payments/search*' => fn () => Http::response(['results' => $this->search], $this->searchStatus),
            '*/v1/payments/*' => fn () => Http::response($this->remote),
        ]);
    }

    private function order(): Order
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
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
        $this->assertSame(1, $order->histories()->where('status', 'pago')->count());
    }

    public function test_pagamento_sem_aviso_e_encontrado_antes_de_cancelar(): void
    {
        $order = $this->order();
        // Um pagamento de outro pedido na resposta é ignorado.
        $this->search = [['id' => 777, 'external_reference' => 'outro'], ['id' => 555, 'external_reference' => $order->id]];
        $this->travel(61)->minutes();
        $this->artisan('pedidos:expirar');
        $this->assertSame('pago', $order->refresh()->status);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/777'));

        // A auditoria diz a verdade: não houve aviso assinado.
        $log = AuditLog::where('action', 'pagamento.aprovado')->sole();
        $this->assertSame('processamento', $log->actor_type);
        $this->assertArrayNotHasKey('webhook_assinatura', $log->details);
        // O aviso atrasado não confirma de novo.
        $this->webhook()->assertOk();
        $this->assertSame(1, $order->histories()->where('status', 'pago')->count());
    }

    public function test_sem_resposta_do_provedor_o_cancelamento_espera_uma_hora(): void
    {
        $order = $this->order();
        $this->searchStatus = 500;
        $this->travel(61)->minutes();
        $this->artisan('pedidos:expirar');
        $this->assertSame('aguardando_pagamento', $order->refresh()->status);
        $this->travel(61)->minutes();
        $this->artisan('pedidos:expirar');
        $this->assertSame('cancelado', $order->refresh()->status);

        // Sem pagamento, cancela no prazo.
        $this->searchStatus = 200;
        $other = $this->order();
        $this->travel(61)->minutes();
        $this->artisan('pedidos:expirar');
        $this->assertSame('cancelado', $other->refresh()->status);
    }

    public function test_sem_credenciais_nao_cria_pedido_nem_aceita_aviso(): void
    {
        $variant = $this->makeVariant();
        $user = $this->customer();
        $user->cartItems()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        config(['loja.mercadopago' => ['token' => '', 'webhook_secret' => '']]);
        $this->app->forgetInstance(PaymentGateway::class);

        $this->actingAs($user)->postJson('/v1/pedidos', [
            'address_id' => $this->makeAddress($user), 'shipping_id' => $this->makeShipping()->id, 'idempotency_key' => (string) Str::uuid(), 'total_cents' => 6000,
        ])->assertStatus(503);
        $this->webhook(secret: '')->assertUnauthorized();
        $this->assertSame([0, 10], [Order::count(), $variant->refresh()->stock]);
    }

    public function test_so_o_proprietario_cadastra_as_chaves_e_elas_nao_voltam_para_a_tela(): void
    {
        $this->withHeader('Origin', 'http://localhost');
        $token = 'APP_USR-'.str_repeat('1', 40).'WXYZ';
        $keys = ['token' => $token, 'webhook_secret' => str_repeat('b', 32), 'code' => 'CODIGO-0'];
        foreach ([Role::Admin, Role::Financeiro, Role::Gerente] as $role) {
            $this->actingAs($this->staff($role))->confirmedPassword()->putJson('/v1/admin/pagamentos', $keys)->assertForbidden();
            $this->getJson('/v1/admin/pagamentos')->assertForbidden();
        }

        $this->app['session']->flush();
        $owner = $this->staff(Role::Proprietario);
        $owner->forceFill(['mfa_recovery_codes' => array_map(fn ($n) => hash('sha256', "CODIGO-{$n}"), range(1, 5))])->save();
        $this->actingAs($owner)->putJson('/v1/admin/pagamentos', $keys)->assertStatus(423);
        // Senha digitada há mais de 15 minutos não vale aqui.
        $this->withSession(['auth.password_confirmed_at' => now()->subMinutes(16)->unix()])->putJson('/v1/admin/pagamentos', $keys)->assertStatus(423);
        $this->confirmedPassword()->putJson('/v1/admin/pagamentos', ['token' => 'qualquer'] + $keys)->assertJsonValidationErrors('token');
        $this->putJson('/v1/admin/pagamentos', ['code' => ''] + $keys)->assertJsonValidationErrors('code');
        $this->putJson('/v1/admin/pagamentos', $keys)->assertJsonValidationErrors('code');
        $this->account = ['status' => 401, 'body' => []];
        $this->putJson('/v1/admin/pagamentos', ['code' => 'CODIGO-1'] + $keys)->assertJsonValidationErrors('token');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('settings', 0);

        $this->account = ['status' => 200, 'body' => ['site_id' => 'MLB', 'tags' => ['test_user']]];
        $response = $this->putJson('/v1/admin/pagamentos', ['code' => 'CODIGO-2'] + $keys)->assertOk()
            ->assertJsonPath('data.configured', true)->assertJsonPath('data.test', true)->assertJsonPath('data.token_end', 'WXYZ');
        Notification::assertSentTo($owner, Aviso::class, fn (Aviso $mail) => str_contains($mail->subject, 'Mercado Pago') && ! str_contains($mail->text, 'WXYZ'));
        $this->assertStringNotContainsString($token, $response->getContent().$this->getJson('/v1/admin/pagamentos')->getContent());
        // No banco e na auditoria as chaves também não aparecem.
        $this->assertStringNotContainsString($token, DB::table('settings')->value('value'));
        $this->assertStringNotContainsString($token, (string) json_encode(DB::table('audit_logs')->get()));

        // Campo vazio mantém a chave guardada; a nova assinatura passa a valer nos avisos.
        $this->travel(61)->seconds();
        $this->putJson('/v1/admin/pagamentos', ['token' => '', 'webhook_secret' => str_repeat('c', 32), 'code' => 'CODIGO-3'])->assertJsonPath('data.token_end', 'WXYZ');
        $this->order();
        $this->app->forgetInstance(PaymentGateway::class);
        $this->webhook()->assertUnauthorized();
        $this->webhook(secret: str_repeat('c', 32))->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/payments/') && $request->hasHeader('Authorization', 'Bearer '.$token));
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
        $this->assertSame(10, $order->items()->first()->variant->stock);
    }
}
