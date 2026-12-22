<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\PedidoAtualizado;
use App\Payments\PaymentGateway;
use App\Services\Payments;
use App\Services\Refunds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

/** Pagamento e estorno com o Mercado Pago imitado: nenhuma chamada sai daqui. */
class EstornoTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private array $remote = [];

    /** @var array{0: array, 1: int}|null Nulo imita o gateway fora do ar. */
    private ?array $answer = [['id' => 900, 'status' => 'in_process', 'amount' => 60.0], 201];

    private bool $offline = false;

    private Order $order;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['loja.gateway' => 'mercadopago', 'loja.mercadopago' => ['token' => 'APP_USR-segredo', 'webhook_secret' => 'segredo']]);
        $this->app->forgetInstance(PaymentGateway::class);
        Http::preventStrayRequests();
        Http::fake([
            '*/checkout/preferences' => fn () => $this->offline ? throw new ConnectionException('fora') : Http::response(['id' => 'pref', 'init_point' => 'https://www.mercadopago.com.br/pagar']),
            '*/refunds' => fn () => $this->answer === null ? throw new ConnectionException('fora') : Http::response(...$this->answer),
            '*/v1/payments/*' => fn () => $this->offline ? throw new ConnectionException('fora') : Http::response($this->remote),
        ]);
        $this->owner = $this->staff(Role::Proprietario);
        $this->owner->forceFill(['name' => 'Dona Marta', 'email' => 'marta@example.com'])->save();
        $this->order = $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
        $this->remote = ['id' => 555, 'status' => 'approved', 'status_detail' => 'accredited', 'transaction_amount' => 60.0, 'currency_id' => 'BRL',
            'external_reference' => $this->order->id, 'payment_type_id' => 'bank_transfer', 'payment_method_id' => 'pix', 'refunds' => []];
    }

    private function webhook(string $event, string $secret = 'segredo'): TestResponse
    {
        $ts = time() * 1000;
        $this->app['auth']->forgetGuards();

        return $this->postJson('/v1/webhooks/mercadopago?data.id=555&type=payment', ['id' => $event, 'type' => 'payment'],
            ['x-signature' => "ts={$ts},v1=".hash_hmac('sha256', "id:555;request-id:req;ts:{$ts};", $secret), 'x-request-id' => 'req']);
    }

    private function refund(array $data = []): TestResponse
    {
        return $this->withHeader('Origin', 'http://localhost')->actingAs($this->owner)->confirmedPassword()->postJson("/v1/admin/pedidos/{$this->order->id}/reembolsar", $data + ['reason' => 'Produto com defeito']);
    }

    private function log(string $action): AuditLog
    {
        return AuditLog::where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_dono_continua_como_solicitante_mesmo_com_processamento_e_confirmacao_automaticos(): void
    {
        $this->webhook('1')->assertOk();
        $this->refund()->assertOk()->assertJsonPath('data.status', 'aguardando_confirmacao');

        $asked = $this->log('estorno.solicitado');
        $this->assertSame(['Dona Marta', 'marta@example.com', 'proprietario', 'pessoa', 'pendente'],
            [$asked->actor_name, $asked->actor_email, $asked->actor_role, $asked->actor_type, $asked->result]);
        $this->assertSame([6000, 6000, 'Produto com defeito'], [$asked->details['valor_original_centavos'], $asked->details['valor_solicitado_centavos'], $asked->details['motivo']]);
        $this->assertSame([$this->order->user->email, $this->order->id, '555', 'mercadopago', 'pix'],
            [$asked->customer_email, $asked->order_id, $asked->transaction_id, $asked->gateway, $asked->payment_method]);

        // Solicitado e aceito não é devolvido.
        $this->assertSame(['pago', 'aprovado', 0], [$this->order->refresh()->status, $this->order->payment->status, $this->order->payment->refunded_cents]);
        $this->assertSame(0, AuditLog::where('action', 'estorno.confirmado')->count());
        Notification::assertNotSentTo($this->order->user, PedidoAtualizado::class, fn ($mail) => str_contains($mail->subject, 'eembols'));

        // Aviso sem estorno concluído também não confirma.
        $this->remote['refunds'] = [['id' => 900, 'status' => 'in_process', 'amount' => 60.0]];
        $this->webhook('2')->assertOk();
        $this->assertSame('aguardando_confirmacao', Refund::sole()->status);
        $this->assertSame('pago', $this->order->refresh()->status);

        $this->owner->forceFill(['name' => 'Outro nome', 'email' => 'outro@example.com', 'role' => Role::Cliente])->save();
        $this->remote = ['status' => 'refunded', 'refunds' => [['id' => 900, 'status' => 'approved', 'amount' => 60.0]]] + $this->remote;
        $this->webhook('3')->assertOk();

        $done = $this->log('estorno.confirmado');
        $this->assertSame(['webhook', 'Webhook de pagamento', null, 'sucesso'], [$done->actor_type, $done->actor_name, $done->user_id, $done->result]);
        $this->assertSame(['Dona Marta', 'marta@example.com'], [$done->details['solicitante']['nome'], $done->details['solicitante']['email']]);
        $this->assertSame(['3', 'válida', 6000], [$done->details['webhook_evento'], $done->details['webhook_assinatura'], $done->details['valor_confirmado_centavos']]);
        $this->assertSame('processamento', $this->log('estorno.enviado')->actor_type);
        $refund = Refund::sole();
        $this->assertSame(['confirmado', 6000, 'webhook', '3', '900', 'Dona Marta'], [$refund->status, $refund->confirmed_cents, $refund->confirmed_via,
            $refund->confirmation_event, $refund->provider_refund_id, $refund->requester_name]);
        $this->assertSame(['reembolsado', 'reembolsado', 6000], [$this->order->refresh()->status, $this->order->payment()->first()->status, $this->order->payment()->first()->refunded_cents]);
        $this->assertSame(10, $this->order->items()->first()->variant->stock);
    }

    public function test_aviso_repetido_nao_duplica_estorno_nem_registro(): void
    {
        $this->webhook('1');
        $this->refund();
        $this->remote = ['status' => 'refunded', 'refunds' => [['id' => 900, 'status' => 'approved', 'amount' => 60.0]]] + $this->remote;
        $this->webhook('2');
        $this->webhook('2');
        $this->webhook('3');
        app(Refunds::class)->followUp();
        $this->assertSame([1, 1, 1], [Refund::count(), AuditLog::where('action', 'estorno.confirmado')->count(), AuditLog::where('action', 'pagamento.aprovado')->count()]);
        $this->assertSame(10, $this->order->items()->first()->variant->stock);
    }

    public function test_parciais_mostram_saldo_e_nunca_passam_do_valor_pago(): void
    {
        $this->webhook('1');
        $this->refund(['amount_cents' => 6001])->assertJsonValidationErrors('amount_cents');
        $this->answer = [['id' => 901, 'status' => 'approved', 'amount' => 25.0], 201];
        // Mesmo com "approved" na resposta imediata, só a consulta posterior confirma.
        $this->refund(['amount_cents' => 2500])->assertJsonPath('data.status', 'aguardando_confirmacao');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/refunds') && $request['amount'] == 25
            && $request->hasHeader('X-Idempotency-Key', 'estorno-'.Refund::sole()->id));
        $this->refund(['amount_cents' => 1000])->assertConflict();

        $this->remote['refunds'] = [['id' => 901, 'status' => 'approved', 'amount' => 25.0]];
        app(Refunds::class)->followUp();
        $payment = $this->order->payment()->first();
        $this->assertSame([2500, 'aprovado', 'pago'], [$payment->refunded_cents, $payment->status, $this->order->refresh()->status]);
        $this->assertSame(9, $this->order->items()->first()->variant->stock);
        $done = $this->log('estorno.confirmado');
        $this->assertSame([6000, 2500, 3500, 'Consulta ao gateway'], [$done->details['valor_original_centavos'], $done->details['ja_devolvido_centavos'],
            $done->details['restante_centavos'], $done->details['confirmado_por']]);
        $this->actingAs($this->staff(Role::Financeiro))->getJson('/v1/admin/relatorio')->assertJsonPath('data.sales_cents', 3500)->assertJsonPath('data.refunded_cents', 2500);

        $this->refund(['amount_cents' => 3501])->assertJsonValidationErrors('amount_cents');
        $this->answer = [['id' => 902, 'status' => 'approved', 'amount' => 35.0], 201];
        $this->refund()->assertOk()->assertJsonPath('data.amount_cents', 3500);
        $this->remote = ['status' => 'refunded', 'refunds' => [...$this->remote['refunds'], ['id' => 902, 'status' => 'approved', 'amount' => 35.0]]] + $this->remote;
        $this->webhook('2');
        $this->assertSame([6000, 'reembolsado'], [$this->order->payment()->first()->refunded_cents, $this->order->refresh()->status]);
        $this->refund()->assertUnprocessable();
    }

    public function test_recusa_do_gateway_fica_registrada_e_nao_devolve(): void
    {
        $this->webhook('1');
        $this->answer = [['message' => 'Payment too old', 'error' => 'bad_request', 'cause' => [['code' => 2063, 'description' => 'Prazo de estorno vencido']]], 400];
        $this->refund()->assertOk()->assertJsonPath('data.status', 'recusado');
        $log = $this->log('estorno.recusado');
        $this->assertSame(['negado', '400:2063', 'Prazo de estorno vencido'], [$log->result, $log->details['gateway']['codigo'], $log->details['gateway']['mensagem']]);
        $this->assertSame(['pago', 0], [$this->order->refresh()->status, $this->order->payment()->first()->refunded_cents]);
        // Recusado libera o saldo para um novo pedido.
        $this->answer = [['id' => 900, 'status' => 'in_process', 'amount' => 60.0], 201];
        $this->refund()->assertJsonPath('data.status', 'aguardando_confirmacao');
    }

    public function test_falha_de_comunicacao_continua_pendente_e_repete_com_a_mesma_chave(): void
    {
        $this->webhook('1');
        $this->answer = null;
        $this->refund()->assertOk()->assertJsonPath('data.status', 'falha');
        $log = $this->log('estorno.falha_comunicacao');
        $this->assertSame(['erro', 'sem_resposta', true], [$log->result, $log->details['gateway']['codigo'], $log->details['nova_tentativa_automatica']]);
        $this->refund()->assertConflict();

        app(Refunds::class)->followUp();
        $this->assertSame(1, Refund::sole()->attempts);
        $this->answer = [['id' => 900, 'status' => 'approved', 'amount' => 60.0], 201];
        $this->postJson('/v1/admin/estornos/'.Refund::sole()->id.'/repetir')->assertOk()->assertJsonPath('data.status', 'aguardando_confirmacao');
        $this->assertSame(['Dona Marta', 2], [$this->log('estorno.repetido')->actor_name, Refund::sole()->attempts]);
        $keys = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/refunds'))->map(fn ($pair) => $pair[0]->header('X-Idempotency-Key')[0]);
        $this->assertSame(1, $keys->unique()->count());

        // A rotina também retoma sozinha.
        Refund::sole()->forceFill(['status' => 'falha'])->save();
        $this->travel(5)->minutes();
        app(Refunds::class)->followUp();
        $this->assertSame('aguardando_confirmacao', Refund::sole()->status);
    }

    public function test_resposta_perdida_e_reconhecida_na_consulta(): void
    {
        $this->webhook('1');
        $this->answer = null;
        $this->refund();
        // O estorno tinha sido feito: a nova tentativa é recusada, mas a consulta mostra a devolução.
        $this->answer = [['message' => 'already refunded'], 400];
        $this->remote = ['status' => 'refunded', 'refunds' => [['id' => 900, 'status' => 'approved', 'amount' => 60.0]]] + $this->remote;
        $this->postJson('/v1/admin/estornos/'.Refund::sole()->id.'/repetir')->assertJsonPath('data.status', 'confirmado');
        $this->assertSame([1, 0], [Refund::count(), AuditLog::where('action', 'estorno.recusado')->count()]);
    }

    public function test_devolucao_feita_fora_do_sistema_nao_e_atribuida_a_ninguem(): void
    {
        $this->webhook('1');
        $this->remote['status'] = 'charged_back';
        $this->webhook('2');
        $refund = Refund::sole();
        $this->assertSame(['provedor', null, 'confirmado', 6000], [$refund->source, $refund->requested_by, $refund->status, $refund->confirmed_cents]);
        $this->assertStringContainsString('chargeback', $refund->reason);
        $this->assertSame('Ninguém da loja: veio do gateway', $this->log('estorno.confirmado')->details['solicitante']['nome']);
    }

    public function test_situacoes_do_pagamento(): void
    {
        $this->assertSame('pendente', $this->log('pagamento.iniciado')->result);
        foreach (['pending' => 'pendente', 'in_process' => 'em_processamento', 'rejected' => 'recusado', 'cancelled' => 'cancelado'] as $raw => $status) {
            $this->remote = ['status' => $raw, 'status_detail' => 'cc_rejected_bad_filled_other', 'payment_type_id' => 'credit_card', 'payment_method_id' => 'visa'] + $this->remote;
            $this->webhook($raw.'-1')->assertOk();
            $this->webhook($raw.'-2')->assertOk();
            $this->assertSame([1, $status, 'credito', 'cc_rejected_bad_filled_other'], [AuditLog::where('action', 'pagamento.'.$status)->count(), $this->log('pagamento.'.$status)->payment_status,
                $this->log('pagamento.'.$status)->payment_method, $this->log('pagamento.'.$status)->details['retorno']['detalhe']]);
        }
        $this->remote['status_detail'] = 'expired';
        $this->webhook('exp');
        $this->assertSame('expirado', $this->log('pagamento.expirado')->payment_status);
        $this->assertSame('aguardando_pagamento', $this->order->refresh()->status);

        $this->remote = ['status' => 'approved'] + $this->remote;
        $this->webhook('ok');
        $log = $this->log('pagamento.aprovado');
        $this->assertEquals([['pagamento' => 'pendente', 'pedido' => 'aguardando_pagamento'], ['pagamento' => 'aprovado', 'pedido' => 'pago'], 6000, 'BRL', 'ok'],
            [$log->before, $log->after, $log->details['valor_centavos'], $log->details['moeda'], $log->details['webhook_evento']]);
        $this->assertStringNotContainsString('segredo', AuditLog::all()->toJson());
    }

    public function test_assinatura_invalida_e_falha_na_consulta_ficam_registradas(): void
    {
        $this->webhook('x', 'errado')->assertUnauthorized();
        $this->assertSame(['negado', 'visitante'], [$this->log('webhook.recusado')->result, $this->log('webhook.recusado')->actor_type]);

        $event = (new PaymentEvent)->forceFill(['provider' => 'mercadopago', 'event_id' => 'y', 'provider_payment_id' => '555']);
        $event->save();
        $this->offline = true;
        try {
            app(Payments::class)->process($event, willRetry: true);
            $this->fail('Deveria falhar para a fila tentar de novo.');
        } catch (ConnectionException) {
        }
        $log = $this->log('pagamento.falha_comunicacao');
        $this->assertSame(['erro', '555', 'sem_resposta', true], [$log->result, $log->transaction_id, $log->details['erro']['codigo'], $log->details['nova_tentativa_automatica']]);
        $this->assertNull($event->refresh()->processed_at);

        // Criar a cobrança com o gateway fora do ar também fica registrado.
        $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
        $this->assertSame('criação da cobrança', $this->log('pagamento.falha_comunicacao')->details['etapa']);
    }
}
