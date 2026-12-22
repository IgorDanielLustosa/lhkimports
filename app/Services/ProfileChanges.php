<?php

namespace App\Services;

use App\Enums\ProfileChangeStatus as Status;
use App\Enums\Role;
use App\Jobs\EnviarConvite;
use App\Models\ProfileChangeRequest;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\Aviso;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Único lugar que muda o perfil de uma conta (users.role).
 * Mais acesso só vale depois de convite, código do e-mail e MFA. Menos acesso vale na hora.
 */
class ProfileChanges
{
    private const HOURS = 48;

    private const INVALID = 'Este convite não vale mais: venceu, foi cancelado ou já foi usado. Peça um novo a quem administra a loja.';

    public function __construct(private EmailCode $codes, private Mfa $mfa) {}

    public function change(User $actor, int $targetId, Role $to): ProfileChangeRequest
    {
        $this->expireOverdue();
        $token = bin2hex(random_bytes(32));

        [$change, $target] = DB::transaction(function () use ($actor, $targetId, $to, $token) {
            [$actor, $target] = $this->lock($actor->id, $targetId);
            Gate::forUser($actor)->authorize('manage', $target);
            abort_unless(in_array($to, $actor->role->manages(), true), 403, 'Você não pode dar este perfil.');
            $this->reject($target->role === $to, 'A pessoa já tem este perfil.');

            $open = $this->openFor($target);
            if (! $this->needsInvite($target->role, $to)) {
                $this->close($open, Status::Cancelled);

                return [$this->reduce($target, $to, $actor), $target];
            }

            abort_if($open !== null, 409, 'Já existe uma solicitação em aberto para esta conta. Cancele-a antes de criar outra.');
            $this->reject($target->suspended_at !== null, 'Reative a conta antes de mudar o perfil.');
            $this->reject(! $target->hasVerifiedEmail(), 'A pessoa precisa confirmar o e-mail do cadastro primeiro.');

            $this->keepOneOwner($target);
            $change = (new ProfileChangeRequest)->forceFill([
                'user_id' => $target->id, 'requested_by' => $actor->id, 'from_role' => $target->role, 'to_role' => $to,
            ]);
            $this->invite($change, $token);
            $this->audit('perfil.solicitado', $change);

            return [$change, $target];
        }, attempts: 3);

        if ($change->isOpen()) {
            EnviarConvite::dispatch($change->id, $token);
        } elseif ($to === Role::Cliente) {
            $target->notify(new Aviso('Atualização do perfil da sua conta',
                'Informamos que seu perfil na plataforma foi atualizado. Seu acesso à área interna da equipe foi encerrado e sua conta voltou a utilizar o perfil de Cliente. Se precisar de esclarecimentos, entre em contato com o administrador.'));
        } else {
            $target->notify(new Aviso('Atualização do perfil da sua conta', 'Seu perfil na equipe agora é '.$to->label().'. Entre de novo para continuar.'));
        }

        return $change;
    }

    public function resend(User $actor, int $changeId): ProfileChangeRequest
    {
        $this->expireOverdue();
        $token = bin2hex(random_bytes(32));

        // Contado fora da transação, para uma recusa não devolver a tentativa.
        $userId = ProfileChangeRequest::findOrFail($changeId)->user_id;
        abort_unless(RateLimiter::attempt('convite:'.$userId, 6, fn () => true, 3600), 429, 'Muitos convites para esta conta. Aguarde uma hora.');

        $change = DB::transaction(function () use ($actor, $changeId, $token, $userId) {
            [$actor, $target] = $this->lock($actor->id, $userId);
            Gate::forUser($actor)->authorize('manage', $target);
            $change = ProfileChangeRequest::lockForUpdate()->findOrFail($changeId);
            abort_unless(in_array($change->to_role, $actor->role->manages(), true), 403, 'Você não pode dar este perfil.');
            abort_unless($change->isOpen() || $change->status === Status::Expired, 409, 'Esta solicitação já foi encerrada.');
            abort_if($target->suspended_at !== null || $target->role !== $change->from_role || (! $change->isOpen() && $this->openFor($target)), 409,
                'A conta mudou desde esta solicitação. Crie outra.');

            $change->requested_by = $actor->id;
            $this->invite($change, $token);
            $this->audit('perfil.convite_reenviado', $change);

            return $change;
        }, attempts: 3);
        EnviarConvite::dispatch($change->id, $token);

        return $change;
    }

    public function cancel(User $actor, int $changeId): ProfileChangeRequest
    {
        return DB::transaction(function () use ($actor, $changeId) {
            [$actor, $target] = $this->lock($actor->id, ProfileChangeRequest::findOrFail($changeId)->user_id);
            Gate::forUser($actor)->authorize('manage', $target);
            $change = ProfileChangeRequest::lockForUpdate()->findOrFail($changeId);
            abort_unless($change->isOpen(), 409, 'Esta solicitação já foi encerrada.');
            $this->close($change, Status::Cancelled);

            return $change;
        }, attempts: 3);
    }

    public function setSuspended(User $actor, int $targetId, bool $suspended): User
    {
        return DB::transaction(function () use ($actor, $targetId, $suspended) {
            [$actor, $target] = $this->lock($actor->id, $targetId);
            Gate::forUser($actor)->authorize('manage', $target);
            if ($suspended) {
                $this->close($this->openFor($target), Status::Cancelled);
            }
            $target->forceFill(['suspended_at' => $suspended ? now() : null])->save();
            $this->revokeSessions($target);
            Audit::log($suspended ? 'usuario.suspenso' : 'usuario.reativado', $target, before: ['conta' => $suspended ? 'ativa' : 'suspensa'], after: ['conta' => $suspended ? 'suspensa' : 'ativa']);

            return $target;
        }, attempts: 3);
    }

    /** Manutenção pelo servidor (usuario:perfil). $force permite tirar o último responsável de uma conta invadida. */
    public function applyFromServer(User $user, Role $to, bool $force = false): void
    {
        DB::transaction(function () use ($user, $to, $force) {
            $target = User::lockForUpdate()->findOrFail($user->id);
            $this->close($this->openFor($target), Status::Cancelled);
            $this->reduce($target, $to, null, $force);
        }, attempts: 3);
    }

    /** Conta encerrada pelo próprio cliente. */
    public function cancelOpenFor(User $user): void
    {
        $this->close($this->openFor($user), Status::Cancelled);
    }

    /** Dados da página do convite. Abrir o link não muda nada. */
    public function preview(#[SensitiveParameter] string $token): ProfileChangeRequest
    {
        $this->expireOverdue();
        $change = ProfileChangeRequest::with('user')->where('token_hash', hash('sha256', $token))
            ->where('status', Status::PendingInvitation)->first();
        abort_if($change === null, 410, self::INVALID);

        return $change;
    }

    /** Alteração que a própria pessoa ainda precisa concluir. */
    public function pendingFor(User $user): ?ProfileChangeRequest
    {
        $this->expireOverdue();

        return $this->openFor($user, lock: false);
    }

    public function confirm(User $user, #[SensitiveParameter] string $token): ProfileChangeRequest
    {
        $id = $this->preview($token)->id;
        $change = DB::transaction(function () use ($user, $id, $token) {
            $change = ProfileChangeRequest::lockForUpdate()->findOrFail($id);
            abort_unless($change->user_id === $user->id, 403, 'Este convite é de outra conta. Entre com o e-mail que recebeu o convite.');
            // Conferido de novo com a linha travada: o link vale uma única vez.
            abort_unless($change->status === Status::PendingInvitation && hash_equals((string) $change->token_hash, hash('sha256', $token)), 410, self::INVALID);
            $change->forceFill(['status' => Status::PendingEmailVerification, 'token_hash' => null, 'confirmed_at' => now()])->save();
            $this->audit('perfil.convite_confirmado', $change);

            return $change;
        }, attempts: 3);
        // Se o envio falhar, a etapa continua aberta e a pessoa pede outro código.
        rescue(fn () => $this->codes->issue($user, $this->purpose($change)));

        return $change;
    }

    public function sendCode(User $user): void
    {
        $change = $this->step($user, Status::PendingEmailVerification);
        abort_unless(RateLimiter::attempt('codigo-intervalo:'.$user->id, 1, fn () => true, 60), 429, 'Aguarde um minuto para pedir outro código.');
        $sent = rescue(fn () => $this->codes->issue($user, $this->purpose($change)));
        abort_if($sent === null, 503, 'Não conseguimos enviar o e-mail agora. Tente de novo em um minuto.');
        abort_unless($sent, 429, 'Muitos códigos enviados. Aguarde uma hora.');
    }

    public function verifyCode(User $user, #[SensitiveParameter] string $code): ProfileChangeRequest
    {
        $change = $this->step($user, Status::PendingEmailVerification);
        if (! $this->codes->check($user, $this->purpose($change), $code)) {
            throw ValidationException::withMessages(['code' => 'Código inválido ou vencido. Confira ou peça outro.']);
        }

        return DB::transaction(function () use ($change) {
            $change = ProfileChangeRequest::lockForUpdate()->findOrFail($change->id);
            abort_unless($change->status === Status::PendingEmailVerification, 409, 'Esta etapa já foi encerrada. Atualize a página.');
            $change->forceFill(['status' => Status::PendingMfaSetup, 'email_verified_at' => now()])->save();
            $this->audit('perfil.email_verificado', $change);

            return $change;
        }, attempts: 3);
    }

    /**
     * Última etapa: confere o autenticador e só então troca o perfil, tudo ou nada.
     *
     * @return list<string>|null Códigos de recuperação, quando o autenticador é novo.
     */
    public function activate(User $user, #[SensitiveParameter] string $code, ?string $keepSession = null): ?array
    {
        $changeId = $this->step($user, Status::PendingMfaSetup)->id;
        abort_if(RateLimiter::hit('perfil-mfa:'.$user->id, 900) > 5, 429, 'Muitas tentativas. Aguarde 15 minutos.');

        [$change, $target, $recovery] = DB::transaction(function () use ($user, $changeId, $code, $keepSession) {
            $target = User::lockForUpdate()->findOrFail($user->id);
            $change = ProfileChangeRequest::lockForUpdate()->findOrFail($changeId);
            abort_unless($change->status === Status::PendingMfaSetup, 409, 'Esta etapa já foi encerrada. Atualize a página.');

            // Quem pediu precisa continuar podendo dar este perfil, e a conta precisa estar como estava.
            $requester = $change->requester;
            if ($target->suspended_at !== null || $target->role !== $change->from_role || $requester === null
                || Gate::forUser($requester)->denies('manage', $target) || ! in_array($change->to_role, $requester->role->manages(), true)) {
                $this->close($change, Status::Cancelled);

                return [$change, $target, null];
            }

            $this->keepOneOwner($target);
            $new = ! $target->hasMfa();
            // Um código de recuperação não prova que o aplicativo novo foi configurado.
            if (($new && ! preg_match('/^\d{6}$/', $code)) || ! $this->mfa->verify($target, $code)) {
                throw ValidationException::withMessages(['code' => 'Código inválido.']);
            }
            $target->refresh();
            $recovery = $new ? $this->mfa->enable($target) : null;
            $this->audit($new ? 'perfil.mfa_configurado' : 'perfil.mfa_validado', $change);

            $this->apply($target, $change->to_role, $keepSession);
            $change->forceFill(['status' => Status::Active, 'open_key' => null, 'mfa_verified_at' => now(), 'activated_at' => now()])->save();
            $this->audit('perfil.ativado', $change, ['final' => $target->role->value]);

            return [$change, $target, $recovery];
        }, attempts: 3);

        abort_if($change->status === Status::Cancelled, 409, 'Esta solicitação foi cancelada porque a conta ou quem a pediu mudou. Peça um novo convite.');
        RateLimiter::clear('perfil-mfa:'.$user->id);
        $target->notify(new Aviso('Seu novo acesso foi ativado', 'Seu perfil agora é '.$target->role->label().'. Se você não fez essa alteração, troque a senha e fale com o administrador.'));
        $change->requester->notify(new Aviso('Alteração de perfil concluída', $target->plainName().' concluiu todas as etapas e agora é '.$target->role->label().'.'));

        return $recovery;
    }

    public function expireOverdue(): void
    {
        $ids = ProfileChangeRequest::whereNotNull('open_key')->where('expires_at', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $change = ProfileChangeRequest::lockForUpdate()->find($id);
                if ($change?->isOpen() && $change->expires_at->isPast()) {
                    Audit::automatic('rotina', fn () => $this->close($change, Status::Expired));
                }
            }, attempts: 3);
        }
    }

    /** Qualquer permissão a mais, e toda troca entre Dono e funcionário, passa pelo convite. */
    private function needsInvite(Role $from, Role $to): bool
    {
        return $to !== Role::Cliente
            && ($from === Role::Proprietario || $to === Role::Proprietario || array_diff($to->permissions(), $from->permissions()) !== []);
    }

    private function reduce(User $target, Role $to, ?User $actor, bool $force = false): ProfileChangeRequest
    {
        if (! $force && $to !== $target->role) {
            $this->keepOneOwner($target);
        }
        $change = (new ProfileChangeRequest)->forceFill([
            'user_id' => $target->id, 'requested_by' => $actor?->id, 'from_role' => $target->role, 'to_role' => $to,
            'status' => Status::Active, 'activated_at' => now(),
        ]);
        $this->apply($target, $to);
        $change->save();
        $this->audit('perfil.alterado', $change, ['final' => $to->value]);

        return $change;
    }

    private function apply(User $target, Role $to, ?string $keepSession = null): void
    {
        $target->forceFill(['role' => $to, 'remember_token' => Str::random(60)])->save();
        TeamMember::sync($target);
        $this->revokeSessions($target, $keepSession);
    }

    private function revokeSessions(User $user, ?string $keep = null): void
    {
        $count = DB::table('sessions')->where('user_id', $user->id)->when($keep, fn ($q) => $q->where('id', '!=', $keep))->delete();
        Audit::log('sessoes.revogadas', $user, ['quantidade' => $count]);
    }

    private function invite(ProfileChangeRequest $change, #[SensitiveParameter] string $token): void
    {
        $change->forceFill([
            'status' => Status::PendingInvitation, 'open_key' => $change->user_id, 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::HOURS), 'invite_sent_at' => null, 'invite_failed_at' => null,
            'confirmed_at' => null, 'email_verified_at' => null, 'mfa_verified_at' => null,
        ])->save();
    }

    private function close(?ProfileChangeRequest $change, Status $status): void
    {
        if ($change === null) {
            return;
        }
        $change->forceFill(['status' => $status, 'open_key' => null, 'token_hash' => null,
            'cancelled_at' => $status === Status::Cancelled ? now() : null])->save();
        $this->audit($status === Status::Expired ? 'perfil.expirado' : 'perfil.cancelado', $change);
    }

    private function openFor(User $user, bool $lock = true): ?ProfileChangeRequest
    {
        return ProfileChangeRequest::where('open_key', $user->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private function step(User $user, Status $status): ProfileChangeRequest
    {
        $change = $this->pendingFor($user);
        abort_unless($change?->status === $status, 409, 'Esta etapa não está disponível. Atualize a página.');

        return $change;
    }

    /** Trava sempre na mesma ordem, para dois pedidos cruzados não se bloquearem. */
    private function lock(int $actorId, int $targetId): array
    {
        $users = User::whereIn('id', [$actorId, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$users[$actorId], $users[$targetId] ?? abort(404)];
    }

    /**
     * A loja nunca fica sem Dono (nem o sistema sem Master) por uma troca de perfil.
     * A suspensão continua possível: é a saída de emergência para uma conta invadida.
     */
    private function keepOneOwner(User $target): void
    {
        if ($target->suspended_at === null && in_array($target->role, [Role::Proprietario, Role::Master], true)) {
            $others = User::where('role', $target->role)->whereNull('suspended_at')->whereKeyNot($target->id)->lockForUpdate()->count();
            $this->reject($others === 0, 'Esta é a última conta ativa com o perfil '.$target->role->label().'. Ative outra antes de mudar esta.');
        }
    }

    private function reject(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['role' => $message]);
        }
    }

    private function purpose(ProfileChangeRequest $change): string
    {
        return 'perfil-'.$change->id;
    }

    private function audit(string $action, ProfileChangeRequest $change, array $extra = []): void
    {
        $done = in_array($action, ['perfil.ativado', 'perfil.alterado'], true);
        Audit::log($action, $change->user, ['solicitacao' => $change->id, 'anterior' => $change->from_role->value,
            'solicitado' => $change->to_role->value, 'status' => $change->status->value, 'pedido_por' => $change->requester?->only('id', 'name', 'email')] + $extra,
            result: match (true) {
                $action === 'perfil.expirado' => 'erro',
                $action === 'perfil.solicitado' => 'pendente',
                default => 'sucesso',
            }, before: $done ? ['perfil' => $change->from_role->value] : [], after: $done ? ['perfil' => $change->to_role->value] : []);
    }
}
