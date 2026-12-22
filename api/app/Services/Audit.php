<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Única porta de entrada da auditoria. Guarda os dados do responsável como eram no momento da ação. */
class Audit
{
    /** Quem agiu, quando não foi uma pessoa. */
    private const AUTOMATIC = [
        'webhook' => 'Webhook de pagamento',
        'rotina' => 'Rotina automática',
        'processamento' => 'Processamento automático',
        'servidor' => 'Manutenção no servidor',
        'integracao' => 'Integração externa',
    ];

    private static ?string $automatic = null;

    /** Tudo o que for registrado dentro de $work é do sistema, mesmo que exista alguém conectado. */
    public static function automatic(string $type, Closure $work): mixed
    {
        $before = self::$automatic;
        self::$automatic = $type;
        try {
            return $work();
        } finally {
            self::$automatic = $before;
        }
    }

    /**
     * Nunca inclua senhas, códigos, tokens, documentos ou endereços.
     *
     * @param  int|null  $userId  Responsável comprovado por link ou código, quando ainda não há sessão.
     * @param  string  $result  sucesso, erro, pendente ou negado
     */
    public static function log(string $action, ?Model $subject = null, array $details = [], ?int $userId = null, string $result = 'sucesso',
        array $before = [], array $after = [], ?Order $order = null, ?Payment $payment = null, ?Refund $refund = null, ?User $customer = null,
        ?string $transaction = null, ?string $method = null, ?string $status = null): AuditLog
    {
        $payment ??= $refund?->payment;
        $order ??= $subject instanceof Order ? $subject : ($refund?->order ?? $payment?->order);
        // Quem foi afetado: a pessoa da conta alterada ou o cliente do pedido.
        $customer ??= $subject instanceof User ? $subject : $order?->user;
        $chain = app(AuditChain::class);
        $label = self::subjectLabel($subject ?? $order);
        $cut = fn (?string $text, int $size) => $text === null ? null : mb_substr(mb_scrub($text), 0, $size);

        $row = [
            'event_id' => (string) Str::ulid(),
            ...self::actor($userId),
            'action' => $action,
            'module' => AuditCatalog::module($action),
            'result' => $result,
            'description' => $cut(AuditCatalog::label($action).($label ? ': '.$label : ''), 255),
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'details' => self::clean($details) ?: null,
            'before' => self::clean($before) ?: null,
            'after' => self::clean($after) ?: null,
            'customer_id' => $customer?->id,
            'customer_name' => $cut($customer?->name, 120),
            'customer_email' => $cut($customer?->email, 190),
            'order_id' => $order?->id,
            'transaction_id' => $cut($transaction ?? $payment?->provider_payment_id, 100),
            'refund_id' => $refund?->id,
            'gateway' => $payment?->provider,
            'payment_method' => $method ?? $payment?->method,
            'payment_status' => $status,
            'ip' => self::fromBrowser() ? request()->ip() : null,
            'user_agent' => self::fromBrowser() ? $cut(request()->userAgent(), 255) : null,
            'request_id' => self::requestId(),
            'session_ref' => self::sessionRef(),
            'key_id' => $chain->keyId(),
            'created_at' => now()->startOfSecond(),
        ];
        $row['signature'] = $chain->sign(['created_at' => $row['created_at']->format('Y-m-d H:i:s')] + $row);
        $log = AuditLog::forceCreate($row);
        $chain->markPending();

        return $log;
    }

    /** Eventos que alguém de fora pode repetir à vontade: registra, sem deixar inundar a auditoria. */
    public static function limited(string $key, int $perMinute, Closure $log): void
    {
        RateLimiter::attempt('auditoria:'.$key, $perMinute, $log, 60);
    }

    /**
     * O que mudou no modelo ainda não salvo.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function diff(Model $model, array $except = []): array
    {
        $after = array_diff_key($model->getDirty(), array_flip($except));

        return [array_intersect_key($model->getRawOriginal(), $after), $after];
    }

    private static function actor(?int $userId): array
    {
        if (self::$automatic !== null) {
            return self::system(self::$automatic);
        }
        /** @var User|null $user */
        $user = Auth::user() ?? ($userId ? User::find($userId) : null);
        if ($user) {
            return ['user_id' => $user->id, 'actor_type' => 'pessoa', 'actor_name' => mb_substr($user->name, 0, 120),
                'actor_email' => mb_substr($user->email, 0, 190), 'actor_role' => $user->role->value];
        }

        return app()->runningInConsole() && ! app()->runningUnitTests()
            ? self::system('rotina')
            : ['user_id' => null, 'actor_type' => 'visitante', 'actor_name' => 'Visitante não identificado', 'actor_email' => null, 'actor_role' => null];
    }

    private static function system(string $type): array
    {
        return ['user_id' => null, 'actor_type' => $type, 'actor_name' => self::AUTOMATIC[$type], 'actor_email' => null, 'actor_role' => 'sistema'];
    }

    private static function subjectLabel(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Order => 'pedido #'.Str::upper(substr($subject->id, -8)),
            $subject instanceof Refund => 'pedido #'.Str::upper(substr($subject->order_id, -8)).', R$ '.number_format(($subject->confirmed_cents ?? $subject->amount_cents) / 100, 2, ',', '.'),
            $subject instanceof ProductVariant => $subject->product->name.' ('.$subject->name.')',
            $subject instanceof User, $subject instanceof Product => $subject->name,
            default => $subject?->getAttributes()['name'] ?? $subject?->getAttributes()['title'] ?? $subject?->getAttributes()['code'] ?? null,
        };
    }

    /** Rede de proteção: retira o que nunca deve ser guardado, mesmo que chegue aqui por engano. */
    private static function clean(array $data): array
    {
        $safe = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/senha|password|secret|segredo|token|authorization|cookie|recovery|cvv|codigo_verificacao|numero_cartao|card_number/i', $key)) {
                $safe[$key] = '[removido]';
            } elseif (is_array($value)) {
                $safe[$key] = self::clean($value);
            } elseif (is_string($value)) {
                $safe[$key] = self::cleanText($value, 2000);
            } else {
                // Número quebrado muda de forma no JSON do banco e invalidaria a assinatura.
                $safe[$key] = is_float($value) ? (string) $value : $value;
            }
        }

        return $safe;
    }

    public static function cleanText(string $text, int $size = 300): string
    {
        $text = preg_replace(['/(APP_USR|TEST)-[\w-]+/', '/Bearer\s+\S+/i', '/\b(?:\d[ -]?){13,19}\b/'], '[removido]', mb_scrub($text));

        return mb_substr((string) $text, 0, $size);
    }

    private static function fromBrowser(): bool
    {
        return self::$automatic === null || self::$automatic === 'webhook'
            ? ! app()->runningInConsole() || app()->runningUnitTests()
            : false;
    }

    private static function requestId(): string
    {
        $attributes = request()->attributes;
        if (! $attributes->has('audit_id')) {
            $attributes->set('audit_id', (string) Str::ulid());
        }

        return $attributes->get('audit_id');
    }

    /** Agrupa ações da mesma sessão sem guardar nada que permita usá-la. */
    private static function sessionRef(): ?string
    {
        return self::$automatic === null && request()->hasSession()
            ? substr(hash_hmac('sha256', request()->session()->getId(), (string) config('app.key')), 0, 16)
            : null;
    }
}
