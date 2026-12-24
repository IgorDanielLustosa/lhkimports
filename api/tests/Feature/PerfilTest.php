<?php

namespace Tests\Feature;

use App\Enums\ProfileChangeStatus as Status;
use App\Enums\Role;
use App\Jobs\EnviarConvite;
use App\Models\AuditLog;
use App\Models\ProfileChangeRequest;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\Aviso;
use App\Notifications\CodigoEmail;
use App\Notifications\ConviteDePerfil;
use App\Services\EmailCode;
use App\Services\Mfa;
use App\Services\ProfileChanges;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;
use Throwable;

class PerfilTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost');
        $this->master = $this->staff(Role::Master);
    }

    private function change(User $target, string $role, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->master)->confirmedPassword()->putJson("/v1/admin/usuarios/{$target->id}/perfil", ['role' => $role]);
    }

    private function request(User $target): ProfileChangeRequest
    {
        return $target->profileChanges()->latest('id')->firstOrFail();
    }

    private function token(User $target): string
    {
        return Notification::sent($target, ConviteDePerfil::class)->last()->token;
    }

    private function code(User $target): string
    {
        return Notification::sent($target, CodigoEmail::class)->last()->code;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    private function confirm(User $target, ?string $token = null): TestResponse
    {
        return $this->actingAs($target->refresh())->postJson('/v1/perfil/confirmar', ['token' => $token ?? $this->token($target)]);
    }

    private function verify(User $target, ?string $code = null): TestResponse
    {
        return $this->actingAs($target->refresh())->postJson('/v1/perfil/codigo/confirmar', ['code' => $code ?? $this->code($target)]);
    }

    private function otp(User $target): string
    {
        // Permite usar o código da mesma janela de tempo mais de uma vez no teste.
        $target->refresh()->forceFill(['mfa_last_step' => null])->save();

        return app(Google2FA::class)->getCurrentOtp($target->mfa_secret);
    }

    private function activate(User $target, ?string $code = null): TestResponse
    {
        $target->refresh();
        if ($target->mfa_secret === null) {
            $this->actingAs($target)->confirmedPassword()->postJson('/v1/conta/mfa')->assertOk();
        }
        $code ??= $this->otp($target);

        return $this->actingAs($target->refresh())->postJson('/v1/perfil/ativar', ['code' => $code]);
    }

    private function complete(User $target): TestResponse
    {
        $this->confirm($target)->assertOk();
        $this->verify($target)->assertOk();

        return $this->activate($target)->assertOk();
    }

    /** Pessoa da equipe com autenticador de verdade e vínculo. */
    private function member(Role $role): User
    {
        $user = $this->staff($role);
        $user->forceFill(['mfa_secret' => app(Google2FA::class)->generateSecretKey(32)])->save();
        TeamMember::sync($user);

        return $user;
    }

    private function openSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => 'sessao-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    }

    public function test_cliente_vira_funcionario_so_depois_de_todas_as_etapas(): void
    {
        $person = $this->customer();
        $blocked = function () use ($person) {
            $this->assertSame(Role::Cliente, $person->refresh()->role);
            $this->assertSame(0, TeamMember::where('user_id', $person->id)->count());
            $this->actingAs($person)->getJson('/v1/admin/pedidos')->assertForbidden();
            $this->actingAs($this->master)->getJson('/v1/admin/usuarios?grupo=equipe')->assertOk()->assertJsonMissing(['email' => $person->email]);
        };

        $this->change($person, 'atendimento')->assertOk()->assertJsonPath('data.status', 'pending_invitation')->assertJsonMissingPath('data.token_hash');
        $this->assertNotNull($this->request($person)->invite_sent_at);
        $blocked();
        // Abrir o link não muda nada.
        $this->postJson('/v1/perfil/convite', ['token' => $this->token($person)])->assertOk()
            ->assertJsonPath('data.to', 'Funcionário (Atendimento)')->assertJsonMissing(['email' => $person->email]);
        $blocked();
        $this->confirm($person)->assertOk()->assertJsonPath('data.status', 'pending_email_verification');
        $blocked();
        // Não dá para pular a etapa do código.
        $this->actingAs($person)->postJson('/v1/perfil/ativar', ['code' => '123456'])->assertConflict();
        $this->verify($person)->assertOk()->assertJsonPath('data.status', 'pending_mfa_setup');
        $blocked();
        $this->openSession($person);
        $this->assertCount(8, $this->activate($person)->assertOk()->json('recovery_codes'));

        $this->assertSame([Role::Atendimento, true], [$person->refresh()->role, $person->hasMfa()]);
        $this->assertTrue($person->teamMember->active);
        $this->assertDatabaseMissing('sessions', ['id' => 'sessao-'.$person->id]);
        $this->actingAs($person)->getJson('/v1/admin/pedidos')->assertOk();
        $this->getJson('/v1/admin/relatorio')->assertForbidden();
        $this->getJson('/v1/admin/usuarios')->assertForbidden();
        Notification::assertSentTo($this->master, Aviso::class);
        Notification::assertSentTo($person, Aviso::class);

        $actions = AuditLog::where('subject_type', 'User')->where('subject_id', $person->id)->pluck('action')->all();
        foreach (['perfil.solicitado', 'perfil.convite_enviado', 'perfil.convite_confirmado', 'perfil.email_verificado', 'mfa.ativado', 'perfil.mfa_configurado', 'sessoes.revogadas', 'perfil.ativado'] as $action) {
            $this->assertContains($action, $actions);
        }
        $trail = AuditLog::all()->toJson();
        foreach ([$this->token($person), hash('sha256', $this->token($person)), $this->code($person), $person->mfa_secret] as $secret) {
            $this->assertStringNotContainsString('"'.$secret.'"', $trail);
        }
        $this->actingAs($this->master)->getJson("/v1/admin/usuarios/{$person->id}/historico")->assertOk()->assertJsonPath('changes.0.status', 'active');
        $this->getJson('/v1/admin/usuarios?grupo=equipe')->assertJsonFragment(['email' => $person->email]);
    }

    public function test_administrador_do_sistema_aparece_primeiro_e_acima_do_dono(): void
    {
        $this->customer();
        $this->member(Role::Atendimento);
        $owner = $this->member(Role::Proprietario);
        $this->member(Role::Gerente);
        $this->customer();
        foreach ([$this->master, $owner] as $viewer) {
            $list = $this->actingAs($viewer)->getJson('/v1/admin/usuarios')->assertOk();
            $this->assertSame(['master', 'proprietario', 'gerente', 'atendimento', 'cliente', 'cliente'], $list->json('data.*.role'));
        }
        $this->assertFalse($list->json('data.0.can_manage'));
        $this->assertSame([], array_diff(Role::Proprietario->permissions(), Role::Master->permissions()));
    }

    public function test_cliente_vira_dono_so_pelo_master(): void
    {
        $person = $this->customer();
        $this->change($person, 'proprietario', $this->member(Role::Proprietario))->assertJsonValidationErrors('role');
        $this->change($person, 'master')->assertJsonValidationErrors('role');
        $this->change($person, 'proprietario')->assertOk();
        $this->complete($person);
        $this->assertSame(Role::Proprietario, $person->refresh()->role);
    }

    public function test_funcionario_vira_dono_e_volta_mantendo_o_mesmo_autenticador(): void
    {
        $this->member(Role::Proprietario);
        $person = $this->member(Role::Gerente);
        $secret = $person->mfa_secret;

        $this->change($person, 'proprietario')->assertOk();
        $this->actingAs($person->refresh())->getJson('/v1/admin/usuarios')->assertForbidden();
        $this->confirm($person)->assertOk();
        $this->verify($person)->assertOk();
        $this->actingAs($person->refresh())->confirmedPassword()->postJson('/v1/conta/mfa')->assertConflict();
        $this->activate($person)->assertOk()->assertExactJson(['recovery_codes' => null]);
        $this->assertSame([Role::Proprietario, $secret], [$person->refresh()->role, $person->mfa_secret]);

        // Dono -> Funcionário também passa pelo convite.
        $this->change($person, 'gerente')->assertOk()->assertJsonPath('data.status', 'pending_invitation');
        $this->openSession($person);
        $this->complete($person)->assertExactJson(['recovery_codes' => null]);
        $this->assertSame([Role::Gerente, $secret], [$person->refresh()->role, $person->mfa_secret]);
        $this->assertDatabaseMissing('sessions', ['id' => 'sessao-'.$person->id]);
        $this->actingAs($person)->getJson('/v1/admin/usuarios')->assertForbidden();
        $this->assertSame(1, TeamMember::where('user_id', $person->id)->count());
    }

    public function test_funcionario_volta_a_cliente_na_hora_e_pode_ser_reativado(): void
    {
        $person = $this->member(Role::Gerente);
        $memberId = $person->teamMember->id;
        $order = $this->placeOrder($person, [$this->makeVariant()->id => 1]);
        $this->openSession($person);
        $this->actingAs($person)->getJson('/v1/admin/pedidos')->assertOk();

        $this->change($person, 'cliente')->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(Role::Cliente, $person->refresh()->role);
        $this->assertDatabaseMissing('sessions', ['id' => 'sessao-'.$person->id]);
        $this->assertFalse($person->teamMember->active);
        $this->assertNotNull($person->teamMember->left_at);
        // Uma sessão que sobrevivesse também não abriria o painel.
        $this->actingAs($person)->getJson('/v1/admin/pedidos')->assertForbidden();
        $this->getJson('/v1/pedidos')->assertOk()->assertJsonFragment(['id' => $order->id]);
        Notification::assertSentTo($person, Aviso::class, fn (Aviso $n) => $n->subject === 'Atualização do perfil da sua conta');
        Notification::assertNotSentTo($person, ConviteDePerfil::class);
        $this->actingAs($this->master)->getJson('/v1/admin/usuarios?grupo=equipe')->assertJsonMissing(['email' => $person->email]);
        $this->getJson('/v1/admin/usuarios?grupo=antigos')->assertJsonFragment(['email' => $person->email]);

        $this->change($person, 'estoquista')->assertOk()->assertJsonPath('data.status', 'pending_invitation');
        $this->complete($person);
        $member = TeamMember::where('user_id', $person->id)->sole();
        $this->assertSame([$memberId, true, Role::Estoquista, null], [$member->id, $member->active, $member->role, $member->left_at]);
        $this->assertNotNull($member->rejoined_at);
    }

    public function test_rebaixar_cancela_a_promocao_pendente(): void
    {
        $person = $this->member(Role::Atendimento);
        $this->change($person, 'gerente')->assertOk();
        $token = $this->token($person);
        $this->change($person, 'cliente')->assertOk();
        $this->assertSame(1, $person->profileChanges()->where('status', Status::Cancelled)->count());
        $this->confirm($person, $token)->assertGone();
        $this->assertSame(Role::Cliente, $person->refresh()->role);
    }

    public function test_reducao_de_funcao_na_equipe_vale_na_hora(): void
    {
        $person = $this->member(Role::Gerente);
        $this->change($person, 'estoquista')->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(Role::Estoquista, $person->refresh()->role);
        // Financeiro tem permissões que o estoquista não tem.
        $this->change($person, 'financeiro')->assertOk()->assertJsonPath('data.status', 'pending_invitation');
    }

    public function test_convite_vencido_invalido_e_reutilizado(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->confirm($person, str_repeat('a', 64))->assertGone();
        $this->confirm($person, 'curto')->assertUnprocessable();
        // Outra conta não confirma, mesmo com o link.
        $this->confirm($this->customer(), $this->token($person))->assertForbidden();
        $this->confirm($person)->assertOk();
        $this->confirm($person)->assertGone();
        $this->postJson('/v1/perfil/convite', ['token' => $this->token($person)])->assertGone();

        $late = $this->customer();
        $this->change($late, 'atendimento')->assertOk();
        $this->travel(49)->hours();
        $this->confirm($late)->assertGone();
        $this->assertSame(Status::Expired, $this->request($late)->status);
        // Vencer no meio do caminho também encerra.
        $this->verify($person)->assertConflict();
        $this->assertSame(Status::Expired, $this->request($person)->status);
    }

    public function test_visitante_nao_passa_de_ver_o_convite(): void
    {
        foreach (['confirmar', 'codigo', 'codigo/confirmar', 'ativar'] as $step) {
            $this->postJson('/v1/perfil/'.$step, ['token' => str_repeat('a', 64), 'code' => '123456'])->assertUnauthorized();
        }
        $this->getJson('/v1/perfil/pendente')->assertUnauthorized();
        $this->postJson('/v1/perfil/convite', ['token' => str_repeat('a', 64)])->assertGone();
    }

    public function test_codigo_errado_vencido_consumido_e_excesso_de_tentativas(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->confirm($person)->assertOk();
        $first = $this->code($person);
        $this->assertStringNotContainsString($first, DB::table('profile_change_requests')->get()->toJson());
        $this->verify($person, $this->wrong($first))->assertJsonValidationErrors('code');

        $this->travel(16)->minutes();
        $this->verify($person, $first)->assertJsonValidationErrors('code');

        $this->postJson('/v1/perfil/codigo')->assertOk();
        $this->postJson('/v1/perfil/codigo')->assertTooManyRequests();
        $code = $this->code($person);
        for ($i = 0; $i < 5; $i++) {
            $this->verify($person, $this->wrong($code))->assertUnprocessable();
        }
        $this->verify($person, $code)->assertUnprocessable();
        $this->assertSame(Status::PendingEmailVerification, $this->request($person)->status);

        $this->travel(2)->minutes();
        $this->postJson('/v1/perfil/codigo')->assertOk();
        $this->verify($person)->assertOk();
        $this->verify($person)->assertConflict();
        $this->assertFalse(app(EmailCode::class)->check($person, 'perfil-'.$this->request($person)->id, $this->code($person)));
    }

    public function test_mfa_incorreto_ou_ausente_nao_ativa(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->actingAs($person)->confirmedPassword()->postJson('/v1/conta/mfa')->assertForbidden();
        $this->confirm($person)->assertOk();
        $this->verify($person)->assertOk();

        $this->actingAs($person->refresh())->postJson('/v1/perfil/ativar', ['code' => '123456'])->assertJsonValidationErrors('code');
        for ($i = 0; $i < 4; $i++) {
            $this->activate($person, 'ERRADO')->assertJsonValidationErrors('code');
        }
        $this->activate($person)->assertTooManyRequests();
        $this->assertSame([Role::Cliente, false], [$person->refresh()->role, $person->hasMfa()]);
        $this->travel(16)->minutes();
        $this->activate($person)->assertOk();
        // Repetir a ativação não faz nada de novo.
        $this->activate($person)->assertConflict();
        $this->assertSame(1, AuditLog::where('action', 'perfil.ativado')->count());
    }

    public function test_reenvio_e_cancelamento(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        [$old, $id] = [$this->token($person), $this->request($person)->id];
        $post = fn (string $action, ?User $by = null) => $this->actingAs($by ?? $this->master)->confirmedPassword()->postJson("/v1/admin/alteracoes-de-perfil/{$id}/{$action}");

        $post('reenviar', $this->staff(Role::Admin))->assertForbidden();
        $post('reenviar')->assertOk();
        $this->assertNotSame($old, $this->token($person));
        $this->confirm($person, $old)->assertGone();
        // Reenviar no meio volta ao começo.
        $this->confirm($person)->assertOk();
        $post('reenviar')->assertOk()->assertJsonPath('data.status', 'pending_invitation')->assertJsonPath('data.confirmed_at', null);
        $this->verify($person)->assertConflict();

        $post('cancelar')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->confirm($person)->assertGone();
        $post('cancelar')->assertConflict();
        $post('reenviar')->assertConflict();
        $this->assertSame(Role::Cliente, $person->refresh()->role);
        $this->change($person, 'atendimento')->assertOk();
    }

    public function test_dono_nao_mexe_em_convite_de_dono(): void
    {
        $owner = $this->member(Role::Proprietario);
        $person = $this->customer();
        $this->change($person, 'proprietario')->assertOk();
        $id = $this->request($person)->id;
        $this->actingAs($owner)->confirmedPassword()->postJson("/v1/admin/alteracoes-de-perfil/{$id}/reenviar")->assertForbidden();
        $this->change($person, 'atendimento', $owner)->assertConflict();
    }

    public function test_ninguem_muda_o_proprio_perfil_nem_sem_permissao(): void
    {
        $customer = $this->customer();
        $employee = $this->member(Role::Admin);
        foreach ([$customer, $employee] as $person) {
            foreach (['proprietario', 'admin', 'cliente'] as $role) {
                $this->change($person, $role, $person)->assertForbidden();
            }
        }
        $this->change($this->master, 'cliente')->assertForbidden();
        $this->actingAs($customer)->getJson('/v1/admin/usuarios')->assertForbidden();
        // Campos extras são ignorados.
        $this->putJson('/v1/conta/senha', ['password' => 'password', 'new_password' => 'uma-senha-nova-longa-7', 'new_password_confirmation' => 'uma-senha-nova-longa-7', 'role' => 'proprietario'])->assertOk();
        $this->assertSame([Role::Cliente, Role::Admin], [$customer->refresh()->role, $employee->refresh()->role]);
    }

    public function test_ultimo_dono_nao_pode_ser_rebaixado(): void
    {
        $owner = $this->member(Role::Proprietario);
        $this->change($owner, 'cliente')->assertJsonValidationErrors('role');
        $this->change($owner, 'gerente')->assertJsonValidationErrors('role');
        $this->artisan('usuario:perfil', ['email' => $owner->email, 'perfil' => 'cliente'])->assertFailed();

        // Dois pedidos cruzados: o segundo é recusado na ativação.
        $second = $this->member(Role::Proprietario);
        $this->change($owner, 'gerente')->assertOk();
        $this->change($second, 'gerente')->assertOk();
        $this->complete($owner);
        $this->confirm($second)->assertOk();
        $this->verify($second)->assertOk();
        $this->activate($second)->assertJsonValidationErrors('role');
        $this->assertSame(Role::Proprietario, $second->refresh()->role);
        $this->change($second, 'cliente')->assertJsonValidationErrors('role');
        $this->artisan('usuario:perfil', ['email' => $second->email, 'perfil' => 'cliente', '--forcar' => true])->assertSuccessful();
    }

    public function test_falha_no_envio_nao_marca_o_convite_como_enviado(): void
    {
        Notification::swap(new ChannelManager($this->app));
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Queue::fake();
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk()->assertJsonPath('data.invite_sent_at', null);
        $job = Queue::pushed(EnviarConvite::class)->first();

        try {
            $job->handle();
            $this->fail('O envio deveria falhar.');
        } catch (Throwable $error) {
            $this->assertStringContainsString('127.0.0.1', $error->getMessage());
            $job->failed($error);
        }
        $this->assertNull($this->request($person)->invite_sent_at);
        $this->assertNotNull($this->request($person)->invite_failed_at);

        // Reprocessado depois que o e-mail volta.
        config(['mail.default' => 'array']);
        $job->handle();
        $this->assertNotNull($this->request($person)->invite_sent_at);
        $this->assertNull($this->request($person)->invite_failed_at);
    }

    public function test_nao_existem_dois_convites_abertos_para_a_mesma_conta(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->change($person, 'gerente')->assertConflict();
        $this->assertSame(1, $person->profileChanges()->count());

        // Mesmo por fora do serviço, o banco recusa.
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('profile_change_requests')->insert(['user_id' => $person->id, 'from_role' => 'cliente', 'to_role' => 'gerente', 'status' => 'pending_invitation', 'open_key' => $person->id]);
    }

    public function test_convite_cai_se_quem_pediu_perdeu_o_poder(): void
    {
        $this->member(Role::Proprietario);
        $owner = $this->member(Role::Proprietario);
        $person = $this->customer();
        $this->change($person, 'gerente', $owner)->assertOk();
        $this->confirm($person)->assertOk();
        $this->verify($person)->assertOk();
        $this->change($owner, 'cliente')->assertOk();
        $this->activate($person)->assertConflict();
        $this->assertSame([Role::Cliente, Status::Cancelled], [$person->refresh()->role, $this->request($person)->status]);
    }

    public function test_suspender_ou_excluir_a_conta_cancela_o_convite(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->putJson("/v1/admin/usuarios/{$person->id}", ['suspended' => true])->assertOk();
        $this->assertSame(Status::Cancelled, $this->request($person)->status);
        $this->change($person, 'atendimento')->assertJsonValidationErrors('role');

        $leaving = $this->customer();
        $this->change($leaving, 'atendimento')->assertOk();
        $this->actingAs($leaving)->postJson('/v1/conta/excluir', ['password' => 'password'])->assertOk();
        $this->assertSame(Status::Cancelled, $this->request($leaving)->status);
    }

    public function test_quem_nao_confirmou_o_email_nao_recebe_convite(): void
    {
        $person = User::factory()->unverified()->create()->refresh();
        $this->change($person, 'atendimento')->assertJsonValidationErrors('role');
        Notification::assertNothingSent();
    }

    public function test_codigos_de_recuperacao_sao_trocados_com_senha_e_codigo(): void
    {
        $person = $this->member(Role::Atendimento);
        $post = fn (array $data) => $this->actingAs($person->refresh())->postJson('/v1/conta/mfa/codigos', $data);
        $post(['password' => 'errada', 'code' => $this->otp($person)])->assertJsonValidationErrors('password');
        $post(['password' => 'password', 'code' => $this->wrong($this->otp($person))])->assertJsonValidationErrors('code');
        $first = $post(['password' => 'password', 'code' => $this->otp($person)])->assertOk()->json('recovery_codes');
        $this->assertCount(8, $first);
        $post(['password' => 'password', 'code' => $this->otp($person)])->assertOk();
        $this->assertFalse(app(Mfa::class)->verify($person, $first[0]));
    }

    public function test_vencidos_sao_encerrados_pela_rotina(): void
    {
        $person = $this->customer();
        $this->change($person, 'atendimento')->assertOk();
        $this->travel(49)->hours();
        app(ProfileChanges::class)->expireOverdue();
        $this->assertDatabaseHas('profile_change_requests', ['user_id' => $person->id, 'status' => 'expired', 'open_key' => null, 'token_hash' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'perfil.expirado', 'subject_id' => $person->id]);
        // Vencido pode ser reenviado. Dois dias depois, a equipe já entrou de novo.
        $this->app['session']->flush();
        $this->actingAs($this->master)->confirmedPassword()->postJson('/v1/admin/alteracoes-de-perfil/'.$this->request($person)->id.'/reenviar')->assertOk();
        $this->complete($person);
    }
}
