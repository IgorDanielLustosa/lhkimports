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
        Audit::log('perfil.convite_enviado', $change->user, ['solicitacao' => $change->id]);
    }

    public function failed(?Throwable $error): void
    {
        if ($change = $this->current()) {
            $change->forceFill(['invite_failed_at' => now()])->save();
            Audit::log('perfil.convite_falhou', $change->user, ['solicitacao' => $change->id]);
        }
    }

    /** Um convite reenviado, cancelado ou já usado não é mais este. */
    private function current(): ?ProfileChangeRequest
    {
        return ProfileChangeRequest::with('user')->where('token_hash', hash('sha256', $this->token))
            ->where('status', ProfileChangeStatus::PendingInvitation)->find($this->requestId);
    }
}
