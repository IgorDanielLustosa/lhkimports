<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Payments\GatewayError;
use App\Payments\PaymentGateway;
use App\Payments\ProviderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Estorno em três etapas: solicitado (uma pessoa), processado (o gateway recebeu) e confirmado
 * (o gateway informa que devolveu). Só a última muda pagamento, pedido, estoque e relatório.
 */
class Refunds
{
    /** Depois disso a retomada automática para e a equipe decide se tenta de novo. */
    private const AUTOMATIC_ATTEMPTS = 12;

    public function __construct(private PaymentGateway $gateway, private OrderFlow $flow) {}

    /** Etapa 1. Sem valor, pede tudo o que ainda pode ser devolvido. */
    public function request(string $orderId, ?int $amountCents, string $reason, User $user): Refund
    {
        $refund = DB::transaction(function () use ($orderId, $amountCents, $reason, $user) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            $payment = $order->payment()->lockForUpdate()->first();

            if (! in_array($payment?->status, ['aprovado', 'reembolso_pendente'], true) || $payment->provider_payment_id === null) {
                throw ValidationException::withMessages(['status' => 'Este pedido não tem pagamento a reembolsar.']);
            }
            // Um por vez: assim cada resposta do gateway pertence, sem dúvida, a um único pedido de estorno.
            abort_if($payment->refunds()->whereIn('status', Refund::OPEN)->exists(), 409, 'Já existe um estorno em andamento neste pedido. Aguarde a confirmação.');

            $available = $payment->amount_cents - $payment->refunded_cents;
            $amount = $amountCents ?? $available;
            if ($amount < 1 || $amount > $available) {
                throw ValidationException::withMessages(['amount_cents' => 'O valor máximo que ainda pode ser devolvido é R$ '.number_format($available / 100, 2, ',', '.').'.']);
            }

            $refund = Refund::forceCreate([
                'payment_id' => $payment->id, 'order_id' => $order->id, 'provider' => $payment->provider,
                'requested_by' => $user->id, 'requester_name' => mb_substr($user->name, 0, 120), 'requester_email' => $user->email,
                'requester_role' => $user->role->value, 'status' => 'solicitado', 'amount_cents' => $amount, 'reason' => $reason,
            ]);
            $this->audit('estorno.solicitado', $refund, 'pendente');

            return $refund;
        }, attempts: 3);

        return $this->submit($refund->id);
    }

    /** Nova tentativa pedida por alguém, depois de falha de comunicação. */
    public function retry(string $refundId): Refund
    {
        $refund = Refund::findOrFail($refundId);
        abort_unless($refund->status === 'falha', 409, 'Este estorno não está parado por falha.');
        $this->audit('estorno.repetido', $refund, 'pendente');

        return $this->submit($refund->id);
    }

    /** Etapa 2. A chave de idempotência é a mesma em toda tentativa: o gateway nunca devolve duas vezes. */
    public function submit(string $refundId): Refund
    {
        return Audit::automatic('processamento', function () use ($refundId) {
            $refund = $this->change($refundId, function (Refund $refund) {
                $stuck = $refund->status === 'em_processamento' && $refund->updated_at->lt(now()->subMinutes(5));
                if (! $stuck && ! in_array($refund->status, ['solicitado', 'falha'], true)) {
                    return false;
                }
                $refund->forceFill(['status' => 'em_processamento', 'attempts' => $refund->attempts + 1, 'processed_at' => now(),
                    'error_code' => null, 'error_message' => null])->touch();
                $this->audit('estorno.enviado', $refund, 'pendente');

                return true;
            });
            if ($refund === null) {
                return Refund::findOrFail($refundId);
            }

            $payment = $refund->payment;
            $total = $payment->refunded_cents === 0 && $refund->amount_cents === $payment->amount_cents;
            try {
                $answer = $this->gateway->refund($payment->provider_payment_id, $refund->amount_cents, $total, 'estorno-'.$refund->id);
            } catch (Throwable $error) {
                return $this->failed($refund, GatewayError::from($error));
            }

            $this->change($refundId, function (Refund $refund) use ($answer) {
                // A confirmação pode ter chegado antes da resposta.
                if ($refund->status !== 'em_processamento') {
                    return false;
                }
                $refund->forceFill(['provider_refund_id' => $answer->id, 'provider_status' => $answer->rawStatus]);
                if ($answer->status === 'recusado') {
                    $this->refuse($refund, 'O gateway recusou o estorno.');

                    return true;
                }
                $refund->forceFill(['status' => 'aguardando_confirmacao'])->save();
                $this->audit('estorno.aceito', $refund, 'pendente');

                return true;
            });

            return $refund->refresh();
        });
    }

    /**
     * Etapa 3. Compara com o que o gateway informa na consulta. Deve rodar com pedido e pagamento bloqueados.
     *
     * @param  string  $via  webhook ou consulta
     */
    public function sync(Order $order, Payment $payment, ProviderPayment $remote, string $via, ?string $eventId = null): void
    {
        foreach ($remote->refunds as $item) {
            $refund = $payment->refunds()->where('provider_refund_id', $item->id)->first()
                // Resposta perdida: o estorno existe no gateway, mas ainda não sabíamos o número dele.
                ?? $payment->refunds()->whereNull('provider_refund_id')->whereIn('status', Refund::OPEN)->where('amount_cents', $item->amountCents)->first();

            if ($refund === null) {
                if ($item->status !== 'aprovado') {
                    continue;
                }
                $refund = $this->external($payment, $item->amountCents, 'Devolução feita fora do sistema, direto no gateway.');
            }
            if (in_array($refund->status, ['confirmado', 'recusado'], true)) {
                continue;
            }
            $refund->forceFill(['provider_refund_id' => $item->id, 'provider_status' => $item->rawStatus]);

            match ($item->status) {
                'aprovado' => $this->confirm($order, $payment, $refund, $item->amountCents, $via, $eventId),
                'recusado' => $this->refuse($refund, 'O gateway recusou o estorno.'),
                default => $refund->forceFill(['status' => 'aguardando_confirmacao'])->save(),
            };
        }

        // Contestação no cartão ou devolução total sem a lista de estornos.
        $rest = $payment->amount_cents - $payment->refunded_cents;
        if ($remote->status === 'reembolsado' && $rest > 0 && ($remote->refunds === [] || $remote->rawStatus === 'charged_back')) {
            $contested = $remote->rawStatus === 'charged_back';
            $refund = ($contested ? null : $payment->refunds()->whereIn('status', Refund::OPEN)->where('amount_cents', $rest)->first())
                ?? $this->external($payment, $rest, $contested ? 'Contestação da compra pelo cliente (chargeback).' : 'Devolução feita fora do sistema, direto no gateway.');
            $refund->forceFill(['provider_status' => $remote->rawStatus]);
            $this->confirm($order, $payment, $refund, $rest, $via, $eventId);
        }
    }

    /** Rotina: retoma o que falhou e consulta o que ainda não foi confirmado, caso o aviso não chegue. */
    public function followUp(): int
    {
        $open = Refund::whereIn('status', Refund::OPEN)->orderBy('updated_at')->limit(50)->get()->filter(fn (Refund $refund) => match ($refund->status) {
            'aguardando_confirmacao' => $refund->checked_at === null || $refund->checked_at->lt(now()->subMinutes($refund->created_at->gt(now()->subDay()) ? 10 : 60)),
            'falha' => $refund->attempts < self::AUTOMATIC_ATTEMPTS && $refund->updated_at->lt(now()->subMinutes(min(60, 2 ** $refund->attempts))),
            default => $refund->updated_at->lt(now()->subMinutes(5)),
        });

        foreach ($open as $refund) {
            rescue(fn () => $refund->status === 'aguardando_confirmacao' ? $this->check($refund) : $this->submit($refund->id));
        }

        return $open->count();
    }

    /** Pergunta ao gateway a situação real. */
    public function check(Refund $refund): Refund
    {
        return Audit::automatic('processamento', function () use ($refund) {
            $refund->forceFill(['checked_at' => now()])->save();
            $remote = $this->gateway->find($refund->payment()->firstOrFail()->provider_payment_id);
            $this->reconcile($refund, $remote);

            return $refund->refresh();
        });
    }

    private function reconcile(Refund $refund, ProviderPayment $remote): void
    {
        DB::transaction(function () use ($refund, $remote) {
            $order = Order::lockForUpdate()->findOrFail($refund->order_id);
            $payment = $order->payment()->lockForUpdate()->firstOrFail();
            if ($payment->provider_payment_id === $remote->id) {
                $this->sync($order, $payment, $remote, 'consulta');
            }
        }, attempts: 3);
    }

    private function failed(Refund $refund, GatewayError $error): Refund
    {
        if ($error->refused) {
            // Uma tentativa anterior pode ter dado certo sem a resposta chegar: confere antes de dizer que foi recusado.
            try {
                $this->reconcile($refund, $this->gateway->find($refund->payment->provider_payment_id));
            } catch (Throwable $unknown) {
                $error = GatewayError::from($unknown);
                $error = $error->refused ? null : $error;
            }
        }

        $this->change($refund->id, function (Refund $refund) use ($error) {
            if ($refund->status !== 'em_processamento') {
                return false;
            }
            if ($error?->refused) {
                $this->refuse($refund, $error->message, $error->code);
            } else {
                $refund->forceFill(['status' => 'falha', 'error_code' => $error->code ?? 'desconhecido',
                    'error_message' => $error->message ?? 'Não foi possível conferir a situação no gateway.'])->save();
                $this->audit('estorno.falha_comunicacao', $refund, 'erro', ['etapa' => 'envio ao gateway',
                    'nova_tentativa_automatica' => $refund->attempts < self::AUTOMATIC_ATTEMPTS]);
            }

            return true;
        });

        return $refund->refresh();
    }

    private function confirm(Order $order, Payment $payment, Refund $refund, int $amount, string $via, ?string $eventId): void
    {
        $refund->forceFill(['status' => 'confirmado', 'confirmed_cents' => $amount, 'confirmed_at' => now(), 'confirmed_via' => $via,
            'confirmation_event' => $eventId, 'error_code' => null, 'error_message' => null])->save();

        $before = ['devolvido_centavos' => $payment->refunded_cents, 'pagamento' => $payment->status, 'pedido' => $order->status];
        $payment->refunded_cents = min($payment->amount_cents, $payment->refunded_cents + $amount);
        $total = $payment->refunded_cents === $payment->amount_cents;
        $payment->forceFill($total ? ['status' => 'reembolsado'] : [])->save();

        if ($total && ! in_array($order->status, ['cancelado', 'reembolsado'], true)) {
            $this->flow->markRefunded($order);
        } else {
            $this->flow->notifyRefund($order, $amount);
        }
        $refund->setRelation('payment', $payment)->setRelation('order', $order);
        $this->audit('estorno.confirmado', $refund, 'sucesso', [
            'confirmado_por' => $via === 'webhook' ? 'Webhook do gateway' : 'Consulta ao gateway',
            'webhook_evento' => $eventId, 'webhook_assinatura' => $via === 'webhook' ? 'válida' : null,
        ], $before, ['devolvido_centavos' => $payment->refunded_cents, 'pagamento' => $payment->status, 'pedido' => $order->status]);
    }

    private function refuse(Refund $refund, string $message, ?string $code = null): void
    {
        $refund->forceFill(['status' => 'recusado', 'error_code' => $code ?? $refund->provider_status, 'error_message' => $message])->save();
        $this->audit('estorno.recusado', $refund, 'negado', ['etapa' => 'resposta do gateway']);
    }

    private function external(Payment $payment, int $amount, string $reason): Refund
    {
        return (new Refund)->forceFill(['payment_id' => $payment->id, 'order_id' => $payment->order_id, 'provider' => $payment->provider,
            'source' => 'provedor', 'status' => 'aguardando_confirmacao', 'amount_cents' => $amount, 'reason' => $reason]);
    }

    /** Relê e trava antes de mudar. $work devolve falso quando não há o que fazer. */
    private function change(string $id, callable $work): ?Refund
    {
        return DB::transaction(function () use ($id, $work) {
            $refund = Refund::lockForUpdate()->findOrFail($id);

            return $work($refund) ? $refund : null;
        }, attempts: 3);
    }

    private function audit(string $action, Refund $refund, string $result, array $extra = [], array $before = [], array $after = []): void
    {
        $payment = $refund->payment;
        $gateway = array_filter(['id_estorno' => $refund->provider_refund_id, 'retorno' => $refund->provider_status,
            'codigo' => $refund->error_code, 'mensagem' => $refund->error_message], fn ($value) => $value !== null);

        Audit::log($action, $refund, [
            'solicitante' => ['id' => $refund->requested_by, 'nome' => $refund->requester_name ?? 'Ninguém da loja: veio do gateway',
                'email' => $refund->requester_email, 'perfil' => $refund->requester_role],
            'motivo' => $refund->reason,
            'transacao_interna' => $payment->id,
            'moeda' => $payment->currency,
            'valor_original_centavos' => $payment->amount_cents,
            'valor_solicitado_centavos' => $refund->amount_cents,
            'valor_confirmado_centavos' => $refund->confirmed_cents,
            'ja_devolvido_centavos' => $payment->refunded_cents,
            'restante_centavos' => $payment->amount_cents - $payment->refunded_cents,
            'tentativa' => $refund->attempts,
            'gateway' => $gateway ?: null,
        ] + $extra, result: $result, before: $before, after: $after, refund: $refund, status: $refund->status);
    }
}
