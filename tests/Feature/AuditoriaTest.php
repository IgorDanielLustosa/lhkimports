<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\AuditSeal;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Aviso;
use App\Services\Audit;
use App\Services\AuditCatalog;
use App\Services\AuditChain;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost');
    }

    private function log(string $action): AuditLog
    {
        return AuditLog::where('action', $action)->latest('id')->firstOrFail();
    }

    /** Imita quem tem acesso direto ao banco e remove a proteção antes de mexer. */
    private function tamper(callable $change): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('No MySQL, remover gatilhos encerra a transação do teste.');
        }
        foreach (['audit_logs', 'audit_seals'] as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("drop trigger if exists {$table}_no_{$operation}");
            }
        }
        $change();
    }

    private function events(int $count = 3): void
    {
        $user = $this->customer();
        for ($i = 0; $i < $count; $i++) {
            Audit::log('email.confirmado', $user, ['ordem' => $i, 'texto' => 'Ação nº 1 / "x"', 'dentro' => ['b' => 1, 'a' => null]], userId: $user->id);
        }
    }

    public function test_responsavel_guardado_nao_muda_com_o_cadastro(): void
    {
        $owner = $this->staff(Role::Proprietario);
        $owner->forceFill(['name' => 'Igor Dono', 'email' => 'dono@example.com'])->save();
        $this->actingAs($owner)->withHeader('User-Agent', 'Navegador de teste')->postJson('/v1/admin/marcas', ['name' => 'Marca X'])->assertCreated();
        $id = $this->log('brand.criada')->id;

        $owner->forceFill(['name' => 'Trocado', 'email' => 'trocado@example.com', 'role' => Role::Admin])->save();
        $viewer = $this->staff(Role::Master);
        $this->actingAs($viewer)->getJson("/v1/admin/auditoria/{$id}")->assertOk()
            ->assertJsonPath('data.actor_name', 'Igor Dono')->assertJsonPath('data.actor_email', 'dono@example.com')->assertJsonPath('data.actor_role_label', 'Dono')
            ->assertJsonPath('data.ip', '127.0.0.1')->assertJsonPath('data.user_agent', 'Navegador de teste')->assertJsonPath('data.current_data', false)
            ->assertJsonPath('data.integrity', 'ok');

        $owner->forceFill(['suspended_at' => now()])->save();
        $this->getJson("/v1/admin/auditoria/{$id}")->assertJsonPath('data.actor_name', 'Igor Dono');
        // Nem a retirada do cadastro do banco leva o histórico junto.
        DB::table('users')->where('id', $owner->id)->delete();
        $this->getJson("/v1/admin/auditoria/{$id}")->assertJsonPath('data.actor_name', 'Igor Dono')->assertJsonPath('data.user_id', $owner->id);
    }

    public function test_acao_automatica_nunca_e_atribuida_a_uma_pessoa(): void
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
        $this->travel(61)->minutes();
        // Mesmo com alguém conectado no processo.
        $this->actingAs($this->staff(Role::Master))->artisan('pedidos:expirar');
        $log = $this->log('pedido.cancelado');
        $this->assertSame(['rotina', 'Rotina automática', null, null, 'sistema', $order->id],
            [$log->actor_type, $log->actor_name, $log->user_id, $log->ip, $log->actor_role, $log->order_id]);
        $stock = $this->log('estoque.cancelado');
        $this->assertSame([['estoque' => 9], ['estoque' => 10]], [$stock->before, $stock->after]);
    }

    public function test_login_falho_nao_culpa_o_dono_da_conta(): void
    {
        $user = $this->customer();
        $this->postJson('/v1/entrar', ['email' => $user->email, 'password' => 'errada'])->assertUnprocessable();
        $log = $this->log('login.falha');
        $this->assertSame(['visitante', null, $user->email, 'negado', 'seguranca'], [$log->actor_type, $log->user_id, $log->customer_email, $log->result, $log->module]);
        for ($i = 0; $i < 5; $i++) {
            $last = $this->postJson('/v1/entrar', ['email' => $user->email, 'password' => 'errada']);
        }
        $last->assertTooManyRequests();
        $this->assertSame(1, AuditLog::where('action', 'login.bloqueado')->count());
        $this->assertStringNotContainsString('errada', AuditLog::all()->toJson());
    }

    public function test_acessos_negados_ficam_registrados(): void
    {
        $this->getJson('/v1/admin/auditoria')->assertUnauthorized();
        $this->assertSame('visitante', $this->log('acesso.sem_login')->actor_type);
        $user = $this->customer();
        $this->actingAs($user)->getJson('/v1/admin/auditoria')->assertForbidden();
        $this->assertSame([$user->email, 'v1/admin/auditoria', 'negado'],
            [$this->log('acesso.negado')->actor_email, $this->log('acesso.negado')->details['endereco'], $this->log('acesso.negado')->result]);
    }

    public function test_permissoes_de_consulta_e_exportacao(): void
    {
        foreach ([Role::Cliente, Role::Atendimento, Role::Estoquista, Role::Financeiro, Role::Gerente] as $role) {
            Cache::flush();
            $this->actingAs($this->staff($role));
            foreach (['', '/resumo', '/opcoes', '/1', '/exportar'] as $path) {
                $this->getJson('/v1/admin/auditoria'.$path)->assertForbidden();
            }
            $this->postJson('/v1/admin/auditoria/conferir')->assertForbidden();
        }
        $this->actingAs($this->staff(Role::Admin))->getJson('/v1/admin/auditoria')->assertOk();
        $this->getJson('/v1/admin/auditoria/exportar')->assertForbidden();
        $this->actingAs($this->staff(Role::Proprietario))->get('/v1/admin/auditoria/exportar')->assertOk();
    }

    public function test_nao_ha_como_alterar_nem_apagar_pela_api_pelo_modelo_ou_pelo_banco(): void
    {
        $this->events(1);
        $log = AuditLog::firstOrFail();
        $this->actingAs($this->staff(Role::Master));
        foreach (['deleteJson', 'putJson', 'patchJson', 'postJson'] as $method) {
            $this->{$method}('/v1/admin/auditoria/'.$log->id)->assertStatus(405);
        }
        $this->deleteJson('/v1/admin/auditoria')->assertStatus(405);
        $this->assertSame(5, AuditLog::where('action', 'auditoria.tentativa_alteracao')->count());

        foreach ([fn () => $log->forceFill(['action' => 'x'])->save(), fn () => $log->delete()] as $change) {
            try {
                $change();
                $this->fail('O modelo aceitou a mudança.');
            } catch (LogicException) {
            }
        }
        app(AuditChain::class)->seal();
        $this->assertTrue(AuditChain::databaseProtected());
        foreach (['audit_logs' => ['action' => 'x'], 'audit_seals' => ['hash' => 'x']] as $table => $values) {
            foreach ([fn () => DB::table($table)->limit(1)->update($values), fn () => DB::table($table)->delete()] as $change) {
                try {
                    DB::transaction($change);
                    $this->fail('O banco aceitou a mudança.');
                } catch (QueryException $error) {
                    $this->assertStringContainsString('so aceita novos registros', $error->getMessage());
                }
            }
        }
        $this->assertTrue(app(AuditChain::class)->verify()['ok']);
    }

    public function test_conferencia_aceita_o_original_e_acusa_cada_tipo_de_mudanca(): void
    {
        // Registro no formato antigo, sem assinatura.
        DB::table('audit_logs')->insert(['action' => 'login.sucesso', 'details' => '{"a": 1}', 'created_at' => now()->subYear()]);
        $this->events(4);
        $chain = app(AuditChain::class);
        $this->assertSame(4, $chain->seal());
        $this->assertSame(0, $chain->seal());
        $clean = $chain->verify();
        $this->assertSame([true, 4, 0, 1], [$clean['ok'], $clean['checked'], $clean['unsealed'], $clean['legacy']]);
        $ids = AuditLog::whereNotNull('signature')->pluck('id');

        $changes = [
            'foi alterado' => fn () => DB::table('audit_logs')->where('id', $ids[1])->update(['actor_name' => 'Outra pessoa']),
            'foi apagado' => fn () => DB::table('audit_logs')->where('id', $ids[1])->delete(),
            'antigos mudaram' => fn () => DB::table('audit_logs')->whereNull('signature')->update(['action' => 'outra']),
            'Falta um selo' => fn () => DB::table('audit_seals')->where('seq', 2)->delete(),
            'não veio do sistema' => fn () => DB::table('audit_logs')->insert(['event_id' => 'falso', 'action' => 'login.sucesso', 'signature' => str_repeat('a', 64), 'key_id' => 'x', 'created_at' => now()]),
            'não confere' => fn () => DB::table('audit_seals')->where('seq', 3)->update(['prev_hash' => str_repeat('0', 64), 'hash' => str_repeat('0', 64)]),
        ];
        foreach ($changes as $expected => $change) {
            DB::beginTransaction();
            $this->tamper($change);
            $result = $chain->verify();
            $this->assertFalse($result['ok'], $expected);
            $this->assertStringContainsString($expected, implode(' ', $result['problems']));
            DB::rollBack();
        }
        $this->assertTrue($chain->verify()['ok']);
    }

    public function test_ancora_fora_do_banco_acusa_corte_dos_ultimos_registros(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ancora');
        unlink($file);
        config(['auditoria.anchor' => $file]);
        $master = $this->staff(Role::Master);
        $chain = app(AuditChain::class);
        $this->events();
        $chain->seal();
        $this->assertTrue($chain->verify()['ok']);

        // Apagar o fim (ou tudo) deixa o banco coerente por dentro. Só a marca externa percebe.
        $this->tamper(function () {
            $last = AuditSeal::max('seq');
            $id = AuditSeal::find($last)->audit_log_id;
            DB::table('audit_seals')->where('seq', $last)->delete();
            DB::table('audit_logs')->where('id', $id)->delete();
        });
        $this->assertFalse($chain->verify()['ok']);
        // Novos registros não encobrem o corte.
        $this->events(5);
        $chain->seal();
        $this->artisan('auditoria:conferir')->assertFailed();
        Notification::assertSentTo($master, Aviso::class, fn ($mail) => str_contains($mail->subject, 'Alerta'));
        $this->assertSame('erro', $this->log('auditoria.divergencia')->result);

        file_put_contents($file, '{"seq":1,"hash":"x","mac":"y"}');
        $this->assertFalse($chain->verify()['ok']);
        unlink($file);
    }

    public function test_troca_de_chave_mantem_a_conferencia(): void
    {
        $this->events(2);
        app(AuditChain::class)->seal();
        config(['auditoria.key' => 'nova', 'auditoria.previous_keys' => ['chave-publica-so-dos-testes']]);
        $this->events(2);
        app(AuditChain::class)->seal();
        $this->assertTrue(app(AuditChain::class)->verify()['ok']);
        config(['auditoria.previous_keys' => []]);
        $this->assertFalse(app(AuditChain::class)->verify()['ok']);
    }

    public function test_filtros_busca_ordem_paginas_e_resumo(): void
    {
        $order = $this->placeOrder($this->customer(), [$this->makeVariant()->id => 1]);
        $this->payOrder($order);
        $owner = $this->staff(Role::Proprietario);
        $owner->forceFill(['name' => 'Marta Dona', 'email' => 'marta@example.com'])->save();
        $this->actingAs($owner)->postJson('/v1/admin/marcas', ['name' => 'Marca Y']);
        for ($i = 0; $i < 30; $i++) {
            Audit::log('login.falha', null, result: 'negado');
        }
        $names = fn (string $query) => collect($this->getJson('/v1/admin/auditoria?'.$query)->assertOk()->json('data'))->pluck('action')->unique()->values()->all();

        $this->assertSame(['brand.criada'], $names('busca=marca+y'));
        $this->assertSame(['pagamento.aprovado', 'pagamento.iniciado'], $names('modulo=pagamentos'));
        $this->assertSame(['pagamento.aprovado'], $names('modulo=pagamentos&resultado=sucesso&metodo=pix&gateway=simulado&situacao_pagamento=aprovado'));
        $this->assertSame(['pagamento.aprovado'], $names('transacao=sim-'.$order->id.'&modulo=pagamentos'));
        $this->assertContains('pedido.pago', $names('pedido=%23'.substr($order->id, -8)));
        $this->assertSame($names('pedido='.$order->id), $names('cliente='.$order->user->email.'&pedido='.$order->id));
        $this->assertNotContains('pedido.pago', $names('responsavel=marta'));
        $this->assertSame([], $names('ate=2020-01-01'));
        $this->assertSame(['negado'], collect($this->getJson('/v1/admin/auditoria?acao=login.falha')->json('data'))->pluck('result')->unique()->all());
        $this->getJson('/v1/admin/auditoria?resultado=outro')->assertUnprocessable();
        $this->getJson('/v1/admin/auditoria?ordem=id;drop')->assertUnprocessable();
        $this->getJson('/v1/admin/auditoria?acao=login.falha')->assertJsonPath('total', 30)->assertJsonPath('last_page', 2)->assertJsonCount(25, 'data');
        $first = $this->getJson('/v1/admin/auditoria?ordem=data&sentido=asc')->json('data.0.id');
        $this->assertSame(AuditLog::min('id'), $first);

        $this->getJson('/v1/admin/auditoria/resumo')->assertJsonPath('data.approved', 1)->assertJsonPath('data.security', 30)->assertJsonPath('data.refunds_requested', 0);
        $this->getJson('/v1/admin/auditoria/resumo?modulo=pagamentos')->assertJsonPath('data.total', 2)->assertJsonPath('data.security', 0);
        // A consulta é registrada uma vez, não a cada página.
        $this->assertSame(1, AuditLog::where('action', 'auditoria.consulta')->count());

        $this->confirmedPassword()->postJson("/v1/admin/pedidos/{$order->id}/reembolsar", ['reason' => 'Defeito'])->assertOk();
        $this->getJson('/v1/admin/auditoria/resumo')->assertJsonPath('data.refunds_requested', 1)->assertJsonPath('data.refunds_processing', 1)->assertJsonPath('data.refunds_confirmed', 0);
        $this->assertContains('estorno.solicitado', $names('situacao_estorno=aguardando_confirmacao'));
        $this->assertSame([], $names('situacao_estorno=confirmado'));
        $this->getJson('/v1/admin/auditoria/'.$this->log('estorno.solicitado')->id)->assertJsonPath('data.refund.status', 'aguardando_confirmacao')
            ->assertJsonPath('data.refund.requester_name', 'Marta Dona')->assertJsonPath('data.refund.remaining_cents', 6000)->assertJsonPath('data.refund.confirmed_at', null);
    }

    public function test_exportacao_respeita_filtros_neutraliza_formulas_e_e_auditada(): void
    {
        $owner = $this->staff(Role::Proprietario);
        $owner->forceFill(['name' => '=HYPERLINK("x")'])->save();
        $this->actingAs($owner)->postJson('/v1/admin/marcas', ['name' => 'Marca Z']);
        Audit::log('login.falha', null, ['senha' => 'minha-senha', 'nota' => 'cartão 4111 1111 1111 1111 e APP_USR-123-abc'], result: 'negado');

        $csv = $this->get('/v1/admin/auditoria/exportar?modulo=produtos')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Marca criada', $csv);
        $this->assertStringNotContainsString('Login malsucedido', $csv);
        $log = $this->log('auditoria.exportada');
        $this->assertSame([['modulo' => 'produtos'], 'csv', 1, $owner->email], [$log->details['filtros'], $log->details['formato'], $log->details['registros'], $log->actor_email]);

        $all = $this->get('/v1/admin/auditoria/exportar')->streamedContent();
        foreach (['minha-senha', '4111', 'APP_USR'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->assertStringContainsString('Login malsucedido', $all);
    }

    public function test_registros_antigos_continuam_e_avisam_que_o_nome_e_o_atual(): void
    {
        $user = $this->customer();
        $id = DB::table('audit_logs')->insertGetId(['user_id' => $user->id, 'action' => 'login.sucesso', 'created_at' => now()->subYear()]);
        $this->actingAs($this->staff(Role::Master))->getJson("/v1/admin/auditoria/{$id}")->assertJsonPath('data.actor_name', $user->name)
            ->assertJsonPath('data.current_data', true)->assertJsonPath('data.integrity', 'antigo')->assertJsonPath('data.module', 'seguranca');
        $this->getJson('/v1/admin/auditoria?modulo=seguranca&busca='.urlencode($user->email))->assertJsonPath('data.0.id', $id);
    }

    public function test_produto_mostra_antes_e_depois(): void
    {
        $variant = $this->makeVariant();
        $product = $variant->product;
        $body = ['name' => $product->name, 'description' => 'Descrição nova do produto', 'category_id' => $product->category_id, 'status' => 'arquivado',
            'variants' => [['id' => $variant->id, 'name' => 'Padrão', 'price_cents' => 7000, 'active' => false]]];
        $this->actingAs($this->staff(Role::Proprietario))->putJson("/v1/admin/produtos/{$product->id}", $body)->assertOk();
        $log = $this->log('produto.arquivado');
        $this->assertSame(['Descrição do produto', 'Descrição nova do produto', 'ativo'], [$log->before['description'], $log->after['description'], $log->before['status']]);
        $this->assertSame([['price_cents' => 5000], ['price_cents' => 7000]], [$this->log('produto.preco')->before, $this->log('produto.preco')->after]);
        $this->assertArrayHasKey('active', $this->log('produto.variacao')->after);
        $count = AuditLog::count();
        $this->putJson("/v1/admin/produtos/{$product->id}", $body)->assertOk();
        $this->assertSame($count, AuditLog::count(), 'Salvar sem mudar nada não deve registrar alteração.');
        $this->postJson("/v1/admin/estoque/{$variant->id}", ['quantity' => -2])->assertOk();
        $this->assertSame([['estoque' => 10], ['estoque' => 8]], [$this->log('estoque.ajuste')->before, $this->log('estoque.ajuste')->after]);
        $this->assertTrue(app(AuditChain::class)->verify()['ok']);
        $this->assertSame('arquivado', Product::find($product->id)->status);
    }

    public function test_copia_fora_do_banco_e_incremental_e_ilegivel_sem_a_chave(): void
    {
        Storage::fake('local');
        $this->events(3);
        app(AuditChain::class)->seal();
        $this->travel(10)->minutes();
        $this->artisan('auditoria:copiar')->assertSuccessful();
        $files = Storage::disk('local')->files('auditoria/copias');
        $this->assertCount(1, $files);
        $this->assertStringNotContainsString('email.confirmado', Storage::disk('local')->get($files[0]));
        $this->artisan('auditoria:copiar', ['--ler' => basename($files[0])])->expectsOutputToContain('email.confirmado')->assertSuccessful();
        $this->travel(10)->minutes();
        $this->artisan('auditoria:copiar');
        $this->assertCount(2, Storage::disk('local')->files('auditoria/copias'));

        config(['auditoria.external_disk' => 'nao-existe']);
        $this->artisan('auditoria:copiar')->assertFailed();
        $this->assertSame('erro', $this->log('auditoria.copiada')->result);
    }

    public function test_toda_acao_gravada_tem_nome_no_catalogo(): void
    {
        $code = collect(['app', 'bootstrap/app.php'])->flatMap(fn ($path) => is_file(base_path($path)) ? [base_path($path)]
            : iterator_to_array(new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($path))), '/\.php$/'), false))
            ->map(fn ($file) => file_get_contents((string) $file))->implode("\n");
        preg_match_all("/(?:Audit::log|->audit|\\\$log)\\('([a-z_.]+)'\\s*,/", $code, $found);
        $this->assertGreaterThan(30, count($found[1]));
        $this->assertSame([], array_values(array_diff(array_unique($found[1]), array_keys(AuditCatalog::ACTIONS))));
        $this->assertSame(0, User::count());
    }
}
