<?php

namespace Tests\Feature;

use App\Contact\ContactSettings;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ContactConfirmation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CodigoEmail;
use App\Support\Cpf;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class ContatoTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private const TOKEN = 'token-secreto-da-zenvia';

    private int $providerStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::preventStrayRequests();
        $this->withHeader('Origin', 'http://localhost');
        Http::fake([
            'api.zenvia.com/*' => fn () => Http::response([], $this->providerStatus),
            'api.twilio.com/*' => Http::response([], 201),
            'graph.facebook.com/*' => Http::response([]),
            'viacep.com.br/ws/70000000/*' => Http::response(['cep' => '70000-000', 'logradouro' => 'Rua A', 'bairro' => 'Asa Norte', 'localidade' => 'Brasília', 'uf' => 'DF']),
            'viacep.com.br/ws/99999999/*' => Http::response(['erro' => 'true']),
            'viacep.com.br/ws/11111111/*' => Http::response('fora', 500),
        ]);
    }

    private function admin(): self
    {
        // Cada ação do painel conta no limite por minuto, que não é o assunto destes testes.
        Cache::flush();

        return $this->actingAs($this->staff(Role::Master))->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function client(string $phone = '(61) 99999-1234'): User
    {
        $user = $this->customer();
        $user->forceFill(['phone' => $phone])->save();

        return $user;
    }

    private function sentCode(string $host = 'api.zenvia.com'): string
    {
        $request = Http::recorded(fn (Request $request) => str_contains($request->url(), $host))->last()[0];
        preg_match('/\b\d{6}\b/', json_encode($request->data()), $code);

        return $code[0];
    }

    private function enableSms(): void
    {
        $settings = app(ContactSettings::class);
        $settings->saveProvider('sms', 'zenvia', ['token' => self::TOKEN, 'from' => 'lhk']);
        $settings->markTested('sms', $settings->fingerprint($settings->channel('sms')));
        $settings->toggle('sms', true);
    }

    public function test_cpf_e_telefone_sao_conferidos_so_pelo_formato(): void
    {
        $this->assertSame('52998224725', Cpf::normalize('529.982.247-25'));
        $this->assertSame('52998224725', Cpf::normalize('52998224725'));
        foreach (['529.982.247-24', '111.111.111-11', '5299822472', 'abc', '529.982.247-25x'] as $invalid) {
            $this->assertNull(Cpf::normalize($invalid), $invalid);
        }
        $this->assertSame('***.***.*47-25', Cpf::mask('52998224725'));

        $this->assertSame('(61) 99999-1234', Phone::normalize('+55 61 99999-1234'));
        $this->assertSame('(55) 99999-1234', Phone::normalize('55999991234'));
        $this->assertSame('(61) 3333-1234', Phone::normalize('6133331234'));
        foreach (['61 8999-1234', '20 99999-1234', '99999-1234', '61999991234567'] as $invalid) {
            $this->assertNull(Phone::normalize($invalid), $invalid);
        }
        $this->assertFalse(Phone::isMobile('(61) 3333-1234'));
    }

    public function test_cadastro_do_cliente_pede_so_a_confirmacao_do_email(): void
    {
        $data = ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'senha-bem-longa-1', 'password_confirmation' => 'senha-bem-longa-1'];
        $this->postJson('/v1/cadastro', $data + ['phone' => '123', 'cpf' => '111.111.111-11'])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'cpf']);
        $this->postJson('/v1/cadastro', $data + ['phone' => '61999991234', 'cpf' => '529.982.247-25', 'phone_verified_at' => now(), 'role' => 'admin'])->assertCreated();

        $user = User::firstWhere('email', 'ana@example.com');
        $this->assertSame(['(61) 99999-1234', '52998224725', null, Role::Cliente], [$user->phone, $user->cpf, $user->phone_verified_at, $user->role]);
        $this->assertStringNotContainsString('52998224725', (string) DB::table('users')->where('id', $user->id)->value('cpf'));
        $this->assertStringNotContainsString('52998224725', AuditLog::get()->toJson());
        $this->assertArrayNotHasKey('cpf', $user->toArray());

        $code = null;
        Notification::assertSentTo($user, CodigoEmail::class, function (CodigoEmail $mail) use (&$code, $user) {
            preg_match('/\b\d{6}\b/', json_encode($mail->toMail($user)->toArray()), $found);
            $code = $found[0];

            return true;
        });
        $this->postJson('/v1/email/confirmar', ['email' => 'ana@example.com', 'code' => $code, 'password' => $data['password']])->assertOk();
        // Com só o e-mail confirmado a conta já compra.
        $this->actingAs($user->refresh())->getJson('/v1/carrinho')->assertOk();
        $this->getJson('/v1/conta/dados')->assertOk()->assertJsonPath('data.channels', [])->assertJsonPath('data.cpf', '***.***.*47-25');
        Http::assertNothingSent();

        // Telefone e CPF não são obrigatórios.
        $this->postJson('/v1/cadastro', ['email' => 'bia@example.com', 'phone' => '', 'cpf' => ''] + $data)->assertCreated();
    }

    public function test_canais_comecam_desligados_e_o_backend_recusa(): void
    {
        $this->admin()->getJson('/v1/admin/contato')->assertOk()
            ->assertJsonPath('data.channels.0.enabled', false)->assertJsonPath('data.channels.1.enabled', false)
            ->assertJsonPath('data.limits', ['minutes' => 10, 'attempts' => 5, 'resends' => 3]);

        $this->actingAs($this->client());
        foreach (['sms', 'whatsapp', 'outro'] as $channel) {
            $this->postJson('/v1/conta/telefone/codigo', ['channel' => $channel])->assertForbidden();
        }
        // Forçar a chave no banco sem o teste também não liga.
        Setting::create(['name' => 'contato', 'value' => ['sms' => ['enabled' => true, 'provider' => 'zenvia', 'credentials' => ['token' => self::TOKEN, 'from' => 'lhk']]]]);
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertForbidden();
        $this->assertSame(0, ContactConfirmation::count());
        Http::assertNothingSent();
    }

    public function test_salvar_chaves_nao_liga_e_ativar_exige_teste(): void
    {
        $this->admin()->putJson('/v1/admin/contato/sms', ['provider' => 'zenvia', 'credentials' => ['token' => 'curto', 'from' => '']])
            ->assertUnprocessable()->assertJsonValidationErrors(['credentials.token', 'credentials.from']);
        $saved = $this->putJson('/v1/admin/contato/sms', ['provider' => 'zenvia', 'credentials' => ['token' => self::TOKEN, 'from' => 'lhk']])
            ->assertOk()->assertJsonPath('data.channels.0.enabled', false)->assertJsonPath('data.channels.0.tested', false)
            ->assertJsonPath('data.channels.0.providers.0.fields.0.saved', true)->assertJsonPath('data.channels.0.providers.0.fields.1.value', 'lhk');
        $this->assertStringNotContainsString(self::TOKEN, $saved->getContent());
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('settings')->value('value'));
        Http::assertNothingSent();

        $this->putJson('/v1/admin/contato/sms/situacao', ['enabled' => true])->assertUnprocessable();
        $this->postJson('/v1/admin/contato/whatsapp/testar', ['phone' => '61999991234'])->assertUnprocessable();

        // Provedor recusou: continua sem teste.
        $this->providerStatus = 401;
        $this->postJson('/v1/admin/contato/sms/testar', ['phone' => '61999991234'])->assertUnprocessable();
        $this->postJson('/v1/admin/contato/sms/conferir', ['code' => $this->sentCode()])->assertUnprocessable();
        $this->providerStatus = 200;

        $this->admin()->postJson('/v1/admin/contato/sms/testar', ['phone' => '61999991234'])->assertOk();
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-API-TOKEN', self::TOKEN) && $request['to'] === '5561999991234');
        $code = $this->sentCode();
        $this->postJson('/v1/admin/contato/sms/conferir', ['code' => $code === '000000' ? '000001' : '000000'])->assertUnprocessable();
        // O teste aprovado também não liga sozinho.
        $this->postJson('/v1/admin/contato/sms/conferir', ['code' => $code])->assertOk()
            ->assertJsonPath('data.channels.0.tested', true)->assertJsonPath('data.channels.0.enabled', false);
        $this->putJson('/v1/admin/contato/sms/situacao', ['enabled' => true])->assertOk()->assertJsonPath('data.channels.0.enabled', true);

        // Salvar sem mudar nada mantém; trocar a chave desliga e pede outro teste.
        $this->admin()->putJson('/v1/admin/contato/sms', ['provider' => 'zenvia', 'credentials' => ['token' => '', 'from' => '']])
            ->assertOk()->assertJsonPath('data.channels.0.enabled', true);
        $this->putJson('/v1/admin/contato/sms', ['provider' => 'zenvia', 'credentials' => ['token' => 'outro-token-da-zenvia', 'from' => '']])
            ->assertOk()->assertJsonPath('data.channels.0.enabled', false)->assertJsonPath('data.channels.0.tested', false);

        $actions = AuditLog::where('module', 'configuracoes')->pluck('action');
        foreach (['contato.provedor', 'contato.teste_falhou', 'contato.teste_enviado', 'contato.testado', 'contato.ativado'] as $action) {
            $this->assertContains($action, $actions);
        }
        $this->assertStringNotContainsString(self::TOKEN, AuditLog::get()->toJson());
    }

    public function test_teste_nao_vale_para_chaves_trocadas_depois_do_envio(): void
    {
        $keys = ['provider' => 'zenvia', 'credentials' => ['token' => self::TOKEN, 'from' => 'lhk']];
        $this->admin()->putJson('/v1/admin/contato/sms', $keys)->assertOk();
        $this->postJson('/v1/admin/contato/sms/testar', ['phone' => '61999991234'])->assertOk();
        $this->putJson('/v1/admin/contato/sms', ['credentials' => ['token' => 'outro-token-da-zenvia']] + $keys)->assertOk();
        $this->postJson('/v1/admin/contato/sms/conferir', ['code' => $this->sentCode()])->assertStatus(409);
        $this->assertFalse(app(ContactSettings::class)->tested('sms'));
    }

    public function test_so_administrador_autorizado_configura(): void
    {
        $body = ['provider' => 'zenvia', 'credentials' => ['token' => self::TOKEN, 'from' => 'lhk']];
        foreach ([Role::Cliente, Role::Atendimento, Role::Gerente, Role::Admin] as $role) {
            Cache::flush();
            $this->actingAs($this->staff($role))->withSession(['auth.password_confirmed_at' => time()]);
            $this->getJson('/v1/admin/contato')->assertForbidden();
            $this->putJson('/v1/admin/contato', ['minutes' => 5, 'attempts' => 5, 'resends' => 1])->assertForbidden();
            $this->putJson('/v1/admin/contato/sms', $body)->assertForbidden();
            $this->postJson('/v1/admin/contato/sms/testar', ['phone' => '61999991234'])->assertForbidden();
            $this->putJson('/v1/admin/contato/sms/situacao', ['enabled' => true])->assertForbidden();
        }
        $this->assertNull(Setting::find('contato'));

        // Dono pode, mas precisa confirmar a senha.
        $this->flushSession();
        $this->actingAs($this->staff(Role::Proprietario))->getJson('/v1/admin/contato')->assertOk();
        $this->putJson('/v1/admin/contato/sms', $body)->assertStatus(423);
        $this->admin()->putJson('/v1/admin/contato', ['minutes' => 500, 'attempts' => 0, 'resends' => 1])->assertUnprocessable();
        $this->putJson('/v1/admin/contato/inexistente', $body)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_canal_ligado_confirma_o_telefone_e_desligado_para(): void
    {
        $this->enableSms();
        $user = $this->client();
        $this->actingAs($user)->getJson('/v1/conta/dados')->assertJsonPath('data.channels', [['id' => 'sms', 'label' => 'SMS']]);
        // Ligado, o telefone continua não sendo exigido para usar a conta.
        $this->getJson('/v1/carrinho')->assertOk();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'whatsapp'])->assertForbidden();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertOk();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertStatus(429);
        $code = $this->sentCode();
        $this->assertStringNotContainsString($code, ContactConfirmation::first()->getRawOriginal('code_hash'));

        // Desligar vale na hora, até para código já enviado.
        app(ContactSettings::class)->toggle('sms', false);
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $code])->assertForbidden();
        app(ContactSettings::class)->toggle('sms', true);
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $code])->assertOk();
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $code])->assertUnprocessable();
        $this->assertNotNull($user->refresh()->phone_verified_at);
        $this->assertSame('sms', $user->phone_verified_via);
        $this->assertSame('confirmado', ContactConfirmation::first()->status);
        $this->assertStringNotContainsString($code, AuditLog::get()->toJson());

        // Trocar o número apaga a confirmação.
        $this->putJson('/v1/conta/dados', ['phone' => '61988887777'])->assertOk()->assertJsonPath('data.phone_verified', false);
        app(ContactSettings::class)->toggle('sms', false);
        $this->travel(2)->minutes();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_limites_de_tentativas_validade_e_reenvios(): void
    {
        $this->enableSms();
        app(ContactSettings::class)->saveLimits(['minutes' => 5, 'attempts' => 3, 'resends' => 2]);
        $user = $this->client();
        $this->actingAs($user)->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertOk();
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '000001' : '000000';
        foreach (range(1, 3) as $try) {
            $this->postJson('/v1/conta/telefone/confirmar', ['code' => $wrong])->assertUnprocessable();
            $this->assertSame($try, ContactConfirmation::first()->attempts);
        }
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $code])->assertUnprocessable();
        $this->assertSame('bloqueado', ContactConfirmation::first()->status);

        $this->travel(2)->minutes();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertOk();
        $this->travel(6)->minutes();
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $this->sentCode()])->assertUnprocessable();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertOk();
        $this->travel(2)->minutes();
        $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertStatus(429);
        // O limite acompanha o número: outra conta não consegue continuar enviando.
        $this->actingAs($this->client())->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertStatus(429);
        $this->assertNull($user->refresh()->phone_verified_at);
        Http::assertSentCount(3);
    }

    public function test_falha_do_provedor_nao_confirma_nada(): void
    {
        $this->enableSms();
        $this->providerStatus = 500;
        $this->actingAs($user = $this->client())->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertStatus(503);
        $this->postJson('/v1/conta/telefone/confirmar', ['code' => $this->sentCode()])->assertUnprocessable();
        $this->assertSame('falha', ContactConfirmation::first()->status);
        $this->assertNull($user->refresh()->phone_verified_at);
        // Fixo não recebe código.
        $this->actingAs($this->client('(61) 3333-1234'))->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertUnprocessable();
    }

    public function test_twilio_e_whatsapp_oficial_recebem_o_formato_esperado(): void
    {
        $sid = 'AC'.str_repeat('a', 32);
        $this->admin()->putJson('/v1/admin/contato/sms', ['provider' => 'twilio', 'credentials' => ['account_sid' => $sid, 'auth_token' => str_repeat('b', 32), 'from' => '+15005550006']])->assertOk();
        $this->postJson('/v1/admin/contato/sms/testar', ['phone' => '61999991234'])->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json" && $request['To'] === '+5561999991234' && $request->isForm());

        $this->putJson('/v1/admin/contato/whatsapp', ['provider' => 'meta', 'credentials' => ['token' => str_repeat('c', 40), 'phone_number_id' => '../../me', 'template' => 'codigo']])->assertUnprocessable();
        $this->putJson('/v1/admin/contato/whatsapp', ['provider' => 'meta', 'credentials' => ['token' => str_repeat('c', 40), 'phone_number_id' => '123456', 'template' => 'codigo']])->assertOk();
        $this->postJson('/v1/admin/contato/whatsapp/testar', ['phone' => '61999991234'])->assertOk();
        $code = $this->sentCode('graph.facebook.com');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/123456/messages') && $request['template']['components'][1]['parameters'][0]['text'] === $code);
    }

    public function test_equipe_fica_fora_mesmo_com_o_canal_ligado(): void
    {
        $this->enableSms();
        foreach ([Role::Atendimento, Role::Admin, Role::Proprietario, Role::Master] as $role) {
            Cache::flush();
            $user = $this->staff($role);
            $user->forceFill(['phone' => '(61) 99999-1234'])->save();
            $this->actingAs($user)->getJson('/v1/conta/dados')->assertOk()->assertJsonPath('data.channels', []);
            $this->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertForbidden();
            $this->putJson('/v1/conta/dados', ['phone' => '61988887777'])->assertForbidden();
            $this->getJson('/v1/eu')->assertOk();
            $this->getJson('/v1/admin/pedidos')->assertOk();
        }
        Http::assertNothingSent();
    }

    public function test_cep_preenche_o_endereco(): void
    {
        $this->getJson('/v1/cep/70000000')->assertUnauthorized();
        $this->actingAs($this->customer());
        foreach (range(1, 2) as $ignored) {
            $this->getJson('/v1/cep/70000000')->assertOk()->assertJsonPath('data', ['street' => 'Rua A', 'district' => 'Asa Norte', 'city' => 'Brasília', 'state' => 'DF']);
        }
        Http::assertSentCount(1);
        $this->getJson('/v1/cep/99999999')->assertNotFound();
        $this->getJson('/v1/cep/11111111')->assertStatus(503);
        $this->getJson('/v1/cep/7000')->assertNotFound();
    }

    public function test_dados_da_conta_podem_ser_corrigidos_e_somem_com_ela(): void
    {
        $this->enableSms();
        $this->actingAs($user = $this->client())->postJson('/v1/conta/telefone/codigo', ['channel' => 'sms'])->assertOk();
        $this->putJson('/v1/conta/dados', ['cpf' => '529.982.247-25'])->assertOk()->assertJsonPath('data.phone', '(61) 99999-1234');
        $this->assertSame('52998224725', $user->refresh()->cpf);
        $this->putJson('/v1/conta/dados', ['cpf' => null])->assertOk()->assertJsonPath('data.cpf', null);
        $this->putJson('/v1/conta/dados', ['cpf' => '529.982.247-25'])->assertOk();

        $address = ['recipient' => 'Ana', 'phone' => '61999991234', 'zip' => '70000-000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Brasília', 'state' => 'DF'];
        $this->postJson('/v1/conta/enderecos', ['phone' => '0000000000'] + $address)->assertUnprocessable();
        $this->postJson('/v1/conta/enderecos', $address)->assertCreated()->assertJsonPath('data.phone', '(61) 99999-1234');

        $this->postJson('/v1/conta/excluir', ['password' => 'password'])->assertOk();
        $user->refresh();
        $this->assertSame([null, null], [$user->phone, $user->cpf]);
        $this->assertSame(0, ContactConfirmation::count());
    }
}
