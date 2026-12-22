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
        Notification::assertSentTo($user, CodigoEmail::class);
        Notification::assertSentTo($user, Aviso::class);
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

    public function test_master_define_donos_e_dono_define_so_funcionarios(): void
    {
        $person = $this->customer();
        $master = $this->staff(Role::Master);
        $owner = $this->staff(Role::Proprietario);
        $set = fn (User $by, User $who, array $data) => $this->actingAs($by)->confirmedPassword()->putJson("/v1/admin/usuarios/{$who->id}", $data);

        $set($owner, $person, ['role' => 'proprietario'])->assertJsonValidationErrors('role');
        $set($owner, $person, ['role' => 'gerente'])->assertOk();
        $set($owner, $master, ['role' => 'cliente'])->assertForbidden();
        $set($owner, $master, ['suspended' => true])->assertForbidden();
        $set($this->staff(Role::Admin), $person, ['role' => 'cliente'])->assertForbidden();

        $set($master, $person, ['role' => 'proprietario'])->assertOk();
        $this->assertSame(Role::Proprietario, $person->refresh()->role);
        $set($owner, $person, ['role' => 'cliente'])->assertForbidden();
        $set($master, $person, ['role' => 'master'])->assertJsonValidationErrors('role');
        $set($master, $person, ['role' => 'cliente'])->assertOk();
        $set($master, $master, ['role' => 'cliente'])->assertForbidden();
        $this->assertSame([Role::Cliente, Role::Master], [$person->refresh()->role, $master->refresh()->role]);
    }

    public function test_so_existe_um_master(): void
    {
        [$first, $second] = [$this->customer(), $this->customer()];
        $this->artisan('usuario:perfil', ['email' => $first->email, 'perfil' => 'master'])->assertSuccessful();
        $this->artisan('usuario:perfil', ['email' => $second->email, 'perfil' => 'master'])->assertFailed();
        $this->assertSame([Role::Master, Role::Cliente], [$first->refresh()->role, $second->refresh()->role]);
    }

    public function test_perfil_so_muda_pelo_proprietario_com_senha_confirmada(): void
    {
        $target = $this->customer();
        $admin = $this->staff(Role::Proprietario);
        $this->actingAs($admin)->putJson("/v1/admin/usuarios/{$target->id}", ['role' => 'financeiro'])->assertStatus(423);
        $this->confirmedPassword()->putJson("/v1/admin/usuarios/{$target->id}", ['role' => 'financeiro'])->assertOk();
        $this->assertSame(Role::Financeiro, $target->refresh()->role);
        $this->putJson("/v1/admin/usuarios/{$admin->id}", ['role' => 'cliente'])->assertForbidden();
        $this->expectException(LogicException::class);
        AuditLog::where('action', 'usuario.alterado')->firstOrFail()->delete();
    }
}
