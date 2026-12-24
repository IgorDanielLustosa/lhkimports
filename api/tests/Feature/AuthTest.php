<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\Aviso;
use App\Notifications\CodigoEmail;
use App\Notifications\RedefinirSenha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use LogicException;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private const PASSWORD = 'uma-senha-bem-longa-42';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost');
    }

    private function user(): User
    {
        return User::factory()->create(['email' => 'ana@example.com', 'password' => self::PASSWORD])->refresh();
    }

    public function test_cadastro_nao_revela_se_o_email_existe(): void
    {
        $data = ['name' => 'Ana', 'email' => 'Ana@Example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $first = $this->postJson('/v1/cadastro', $data + ['role' => 'admin'])->assertCreated();
        $second = $this->postJson('/v1/cadastro', $data)->assertCreated();

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, User::count());
        $user = User::first();
        $this->assertSame(Role::Cliente, $user->role);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentToTimes($user, CodigoEmail::class, 2);
        Notification::assertNotSentTo($user, Aviso::class);

        // Depois de confirmada, quem tentar de novo não muda nada e o dono recebe um aviso.
        $user->markEmailAsVerified();
        $third = $this->postJson('/v1/cadastro', ['password' => 'outra-senha-bem-longa', 'password_confirmation' => 'outra-senha-bem-longa'] + $data)->assertCreated();
        $this->assertSame($first->json(), $third->json());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->refresh()->password));
        Notification::assertSentTo($user, Aviso::class);
    }

    public function test_cadastro_feito_por_outra_pessoa_nao_deixa_a_senha_dela(): void
    {
        $owner = ['name' => 'Dona', 'email' => 'dona@example.com', 'password' => 'senha-da-dona-da-conta', 'password_confirmation' => 'senha-da-dona-da-conta'];
        $thief = ['name' => 'Outro', 'password' => 'senha-de-outra-pessoa', 'password_confirmation' => 'senha-de-outra-pessoa', 'phone' => '61999991234'] + $owner;
        // O outro cadastra antes e também depois da dona.
        foreach ([$thief, $owner, $thief] as $data) {
            $this->postJson('/v1/cadastro', $data)->assertCreated();
        }
        $user = User::firstWhere('email', 'dona@example.com');
        $code = $this->sentCode($user);
        $this->postJson('/v1/email/confirmar', ['email' => $owner['email'], 'code' => $code])->assertJsonValidationErrors('code');
        $this->postJson('/v1/email/confirmar', ['email' => $owner['email'], 'code' => $code, 'password' => $owner['password']])->assertOk();

        $this->assertNull($user->refresh()->phone);
        $this->postJson('/v1/entrar', ['email' => $owner['email'], 'password' => $thief['password']])->assertUnprocessable();
        $this->postJson('/v1/entrar', ['email' => $owner['email'], 'password' => $owner['password']])->assertOk();
    }

    public function test_estranho_nao_bloqueia_quem_ja_usa_a_conta(): void
    {
        $user = $this->user();
        $login = fn (string $password, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/v1/entrar', ['email' => $user->email, 'password' => $password]);
        $device = $login(self::PASSWORD, '10.0.5.1')->assertOk()->getCookie('lhk_aparelho', false)->getValue();
        $this->app['auth']->forgetGuards();
        foreach (range(1, 32) as $n) {
            $login('errada', '10.0.6.'.($n % 10));
        }
        $login(self::PASSWORD, '10.0.5.2')->assertTooManyRequests();
        $this->withCredentials()->withUnencryptedCookie('lhk_aparelho', 'inventado');
        $login(self::PASSWORD, '10.0.5.3')->assertTooManyRequests();
        $this->withUnencryptedCookie('lhk_aparelho', $device);
        $login(self::PASSWORD, '10.0.5.4')->assertOk();
        // O aparelho conhecido também tem limite.
        foreach (range(1, 30) as $n) {
            $login('errada', '10.0.7.'.($n % 10));
        }
        $login(self::PASSWORD, '10.0.5.5')->assertTooManyRequests();
    }

    public function test_equipe_entra_de_novo_a_cada_doze_horas(): void
    {
        $this->actingAs($this->staff(Role::Gerente))->getJson('/v1/admin/pedidos')->assertOk();
        $this->travel(11)->hours();
        $this->getJson('/v1/admin/pedidos')->assertOk();
        $this->travel(2)->hours();
        $this->getJson('/v1/admin/pedidos')->assertUnauthorized();

        $this->actingAs($this->customer())->getJson('/v1/eu')->assertOk();
        $this->travel(13)->hours();
        $this->getJson('/v1/eu')->assertOk();
    }

    public function test_cadastro_nao_serve_para_disparar_emails(): void
    {
        $user = User::factory()->create();
        $send = fn (string $email, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/v1/cadastro',
            ['name' => 'Ana', 'email' => $email, 'password' => 'uma-senha-bem-longa', 'password_confirmation' => 'uma-senha-bem-longa']);

        // O mesmo e-mail, de vários endereços: a resposta não muda, mas o aviso para em três por dia.
        foreach (range(1, 8) as $n) {
            $send($user->email, "10.0.1.{$n}")->assertCreated();
        }
        $this->assertCount(3, Notification::sent($user, Aviso::class));

        // E-mails diferentes, do mesmo endereço: vinte por hora.
        foreach (range(1, 20) as $n) {
            $this->travel(7)->seconds();
            $send("novo{$n}@example.com", '10.0.2.1')->assertCreated();
        }
        $this->travel(7)->seconds();
        $send('novo21@example.com', '10.0.2.1')->assertTooManyRequests();
        $this->assertDatabaseMissing('users', ['email' => 'novo21@example.com']);
        $this->travel(61)->minutes();
        $send('novo21@example.com', '10.0.2.1')->assertCreated();
    }

    public function test_recuperacao_de_senha_tem_limite_por_conta(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 8) as $n) {
            $this->travel(61)->seconds();
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.3.{$n}"])->postJson('/v1/senha/esqueci', ['email' => $user->email])->assertOk();
        }
        $this->assertCount(5, Notification::sent($user, RedefinirSenha::class));
    }

    public function test_senha_curta_e_recusada(): void
    {
        $this->postJson('/v1/cadastro', ['name' => 'Ana', 'email' => 'a@example.com', 'password' => 'curta', 'password_confirmation' => 'curta'])
            ->assertJsonValidationErrors('password');
    }

    public function test_login_e_bloqueio_apos_tentativas(): void
    {
        $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/v1/entrar', ['email' => 'ana@example.com', 'password' => 'errada'])->assertUnprocessable();
        }
        $this->postJson('/v1/entrar', ['email' => 'ana@example.com', 'password' => self::PASSWORD])->assertTooManyRequests();
        $this->travel(6)->minutes();
        $this->postJson('/v1/entrar', ['email' => 'ana@example.com', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('user.email', 'ana@example.com')->assertJsonMissingPath('user.password');
        $this->getJson('/v1/eu')->assertOk();
    }

    public function test_conta_suspensa_perde_acesso(): void
    {
        $user = $this->user();
        $user->forceFill(['suspended_at' => now()])->save();
        $this->postJson('/v1/entrar', ['email' => 'ana@example.com', 'password' => self::PASSWORD])->assertForbidden();
        $this->actingAs($user)->getJson('/v1/eu')->assertForbidden();
    }

    public function test_mfa_completo(): void
    {
        $user = $this->user();
        $user->forceFill(['role' => Role::Atendimento])->save();
        $this->actingAs($user)->postJson('/v1/conta/mfa')->assertStatus(423);
        $secret = $this->confirmedPassword()->postJson('/v1/conta/mfa')->assertOk()->json('secret');
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $recovery = $this->postJson('/v1/conta/mfa/confirmar', ['code' => $code])->assertOk()->json('recovery_codes');
        $this->assertCount(8, $recovery);
        $this->assertStringNotContainsString($secret, DB::table('users')->value('mfa_secret'));

        $this->postJson('/v1/sair')->assertOk();
        $this->app['auth']->forgetGuards();
        $login = ['email' => 'ana@example.com', 'password' => self::PASSWORD];
        $this->postJson('/v1/entrar', $login)->assertOk()->assertExactJson(['mfa_required' => true]);
        $this->getJson('/v1/eu')->assertUnauthorized();
        // O mesmo código não pode ser usado de novo; o de recuperação vale uma vez.
        $this->postJson('/v1/entrar', $login + ['code' => $code])->assertJsonValidationErrors('code');
        $this->postJson('/v1/entrar', $login + ['code' => $recovery[0]])->assertOk()->assertJsonPath('user.mfa', true);
        $this->postJson('/v1/entrar', $login + ['code' => $recovery[0]])->assertJsonValidationErrors('code');
        // Só a sessão não basta para desligar.
        $this->postJson('/v1/conta/mfa/desativar', ['code' => $recovery[1]])->assertJsonValidationErrors('password');
        $this->postJson('/v1/conta/mfa/desativar', ['password' => self::PASSWORD, 'code' => $recovery[1]])->assertOk();
    }

    public function test_recuperacao_de_senha_encerra_sessoes_e_token_vale_uma_vez(): void
    {
        $user = $this->user();
        DB::table('sessions')->insert(['id' => 'x', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $known = $this->postJson('/v1/senha/esqueci', ['email' => 'ana@example.com'])->assertOk();
        $unknown = $this->postJson('/v1/senha/esqueci', ['email' => 'ninguem@example.com'])->assertOk();
        $this->assertSame($known->json(), $unknown->json());

        $token = null;
        Notification::assertSentTo($user, RedefinirSenha::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $data = ['token' => $token, 'email' => 'ana@example.com', 'password' => 'outra-senha-longa-99', 'password_confirmation' => 'outra-senha-longa-99'];
        $this->postJson('/v1/senha/redefinir', $data)->assertOk();
        $this->assertTrue(Hash::check('outra-senha-longa-99', $user->refresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->postJson('/v1/senha/redefinir', $data)->assertUnprocessable();
    }

    private function sentCode(User $user): string
    {
        return Notification::sent($user, CodigoEmail::class)->last()->code;
    }

    public function test_codigo_do_email_libera_a_conta_uma_unica_vez(): void
    {
        $user = User::factory()->unverified()->create()->refresh();
        $this->actingAs($user)->getJson('/v1/carrinho')->assertForbidden();
        $this->postJson('/v1/email/reenviar', ['email' => $user->email])->assertOk();
        $first = $this->sentCode($user);
        $this->postJson('/v1/email/reenviar', ['email' => $user->email])->assertOk();
        $code = $this->sentCode($user);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $try = fn (string $code, ?string $email = null) => $this->postJson('/v1/email/confirmar', ['email' => $email ?? $user->email, 'code' => $code]);
        if ($first !== $code) {
            $try($first)->assertJsonValidationErrors('code');
        }
        // A resposta não revela se a conta existe, e o código não serve para outra conta.
        $other = User::factory()->unverified()->create();
        $this->assertSame($try($code, 'ninguem@example.com')->json(), $try($code, $other->email)->json());
        $try($code)->assertOk();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->actingAs($user)->getJson('/v1/carrinho')->assertOk();
        $try($code)->assertJsonValidationErrors('code');
    }

    public function test_codigo_do_email_vence_e_bloqueia_apos_cinco_erros(): void
    {
        $user = User::factory()->unverified()->create()->refresh();
        $send = fn () => $this->postJson('/v1/email/reenviar', ['email' => $user->email])->assertOk();
        $try = fn (string $code) => $this->postJson('/v1/email/confirmar', ['email' => $user->email, 'code' => $code]);

        $send();
        $this->travel(16)->minutes();
        $try($this->sentCode($user))->assertUnprocessable();

        $send();
        $code = $this->sentCode($user);
        for ($i = 0; $i < 5; $i++) {
            $try($code === '000000' ? '111111' : '000000')->assertUnprocessable();
        }
        $try($code)->assertUnprocessable();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());

        // No máximo cinco envios por hora para a mesma conta.
        $this->travel(2)->minutes();
        for ($i = 0; $i < 5; $i++) {
            $send();
        }
        Notification::assertSentToTimes($user, CodigoEmail::class, 5);
    }

    public function test_duas_etapas_sao_so_da_equipe(): void
    {
        $this->actingAs($this->customer())->confirmedPassword()->postJson('/v1/conta/mfa')->assertForbidden();
    }

    public function test_equipe_precisa_de_permissao_e_mfa(): void
    {
        $this->actingAs($this->customer())->getJson('/v1/admin/pendencias')->assertForbidden();
        $admin = $this->staff(Role::Admin);
        $this->actingAs($admin)->getJson('/v1/admin/pendencias')->assertOk();
        $this->getJson('/v1/admin/auditoria')->assertOk();
        $admin->forceFill(['mfa_confirmed_at' => null])->save();
        $this->actingAs($admin)->getJson('/v1/admin/pendencias')->assertForbidden();
        $this->actingAs($this->staff(Role::Atendimento))->getJson('/v1/admin/usuarios')->assertForbidden();
        $this->actingAs($this->staff(Role::Gerente))->getJson('/v1/admin/usuarios')->assertForbidden();
    }

    public function test_dono_nao_mexe_no_master_nem_em_outro_dono(): void
    {
        $master = $this->staff(Role::Master);
        $owner = $this->staff(Role::Proprietario);
        $other = $this->staff(Role::Proprietario);
        foreach ([$master, $other, $owner] as $target) {
            $this->actingAs($owner)->confirmedPassword()->putJson("/v1/admin/usuarios/{$target->id}/perfil", ['role' => 'cliente'])->assertForbidden();
            $this->putJson("/v1/admin/usuarios/{$target->id}", ['suspended' => true])->assertForbidden();
        }
        $this->actingAs($master)->putJson("/v1/admin/usuarios/{$other->id}", ['suspended' => true])->assertOk();
        $this->assertNotNull($other->refresh()->suspended_at);
        $this->actingAs($other)->getJson('/v1/admin/pedidos')->assertForbidden();
    }

    public function test_so_existe_um_master(): void
    {
        [$first, $second] = [$this->customer(), $this->customer()];
        $this->artisan('usuario:perfil', ['email' => $first->email, 'perfil' => 'master'])->assertSuccessful();
        $this->artisan('usuario:perfil', ['email' => $second->email, 'perfil' => 'master'])->assertFailed();
        $this->assertSame([Role::Master, Role::Cliente], [$first->refresh()->role, $second->refresh()->role]);
    }

    public function test_mudar_perfil_pede_senha_e_a_auditoria_nao_se_apaga(): void
    {
        $target = $this->staff(Role::Gerente);
        $this->actingAs($this->staff(Role::Proprietario))->putJson("/v1/admin/usuarios/{$target->id}/perfil", ['role' => 'cliente'])->assertStatus(423);
        $this->confirmedPassword()->putJson("/v1/admin/usuarios/{$target->id}/perfil", ['role' => 'cliente'])->assertOk();
        $this->assertSame(Role::Cliente, $target->refresh()->role);
        $this->expectException(LogicException::class);
        AuditLog::where('action', 'perfil.alterado')->firstOrFail()->delete();
    }
}
