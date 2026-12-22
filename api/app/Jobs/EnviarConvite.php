<?php

namespace App\Jobs;

use App\Enums\ProfileChangeStatus;
use App\Models\ProfileChangeRequest;
use App\Notifications\ConviteDePerfil;
use App\Services\Audit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use SensitiveParameter;
use Throwable;

/** O token só existe em texto aqui (criptografado na fila) e no e-mail. */
class EnviarConvite implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $requestId, #[SensitiveParameter] public string $token) {}

    public function handle(): void
    {
        if (! $change = $this->current()) {
            return;
        }
        $change->user->notifyNow(new ConviteDePerfil($this->token, $change->from_role, $change->to_role));
        $this->current()?->forceFill(['invite_sent_at' => now(), 'invite_failed_at' => null])->save();
        $this->audit('perfil.convite_enviado', $change);
    }

    public function failed(?Throwable $error): void
    {
        if ($change = $this->current()) {
            $change->forceFill(['invite_failed_at' => now()])->save();
            $this->audit('perfil.convite_falhou', $change, 'erro');
        }
    }

    /** O envio é automático; quem pediu continua identificado nos detalhes. */
    private function audit(string $action, ProfileChangeRequest $change, string $result = 'sucesso'): void
    {
        Audit::automatic('processamento', fn () => Audit::log($action, $change->user, ['solicitacao' => $change->id, 'pedido_por' => $change->requester?->only('id', 'name', 'email')], result: $result));
    }

    /** Um convite reenviado, cancelado ou já usado não é mais este. */
    private function current(): ?ProfileChangeRequest
    {
        return ProfileChangeRequest::with('user', 'requester')->where('token_hash', hash('sha256', $this->token))
            ->where('status', ProfileChangeStatus::PendingInvitation)->find($this->requestId);
    }
}
