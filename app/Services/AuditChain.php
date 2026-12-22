<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\AuditSeal;
use App\Models\User;
use App\Notifications\Aviso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Integridade da auditoria. Cada registro nasce assinado (HMAC com chave fora do banco) e, depois
 * do commit, entra em uma corrente de selos. Selar fora da transação de negócio evita que todas as
 * vendas esperem na mesma fila e que duas transações se bloqueiem.
 */
class AuditChain
{
    private const FIELDS = ['event_id', 'user_id', 'action', 'subject_type', 'subject_id', 'details', 'ip', 'created_at', 'actor_type', 'actor_name',
        'actor_email', 'actor_role', 'module', 'result', 'description', 'before', 'after', 'customer_id', 'customer_name', 'customer_email', 'order_id',
        'transaction_id', 'refund_id', 'gateway', 'payment_method', 'payment_status', 'user_agent', 'request_id', 'session_ref', 'key_id'];

    private const LEGACY_FIELDS = ['id', 'user_id', 'action', 'subject_type', 'subject_id', 'details', 'ip', 'created_at'];

    /** Registros muito próximos podem ser gravados fora da ordem dos números. */
    private const OVERLAP = 2000;

    private bool $pending = false;

    public function markPending(): void
    {
        $this->pending = true;
    }

    public function sealPending(): void
    {
        if ($this->pending) {
            $this->pending = false;
            // Se falhar aqui, a rotina de cada minuto sela depois.
            rescue(fn () => $this->seal());
        }
    }

    public function keyId(): string
    {
        return $this->idOf($this->currentKey());
    }

    /** @param array<string, mixed> $row */
    public function sign(array $row): string
    {
        return $this->mac($this->keys()[$row['key_id']] ?? '', $this->canonical($row, self::FIELDS));
    }

    /** Sela o que ainda está solto. Um processo por vez; a sequência única impede duas correntes. */
    public function seal(int $limit = 1000): int
    {
        $lock = Cache::lock('auditoria-selo', 60);
        if (! $lock->get()) {
            return 0;
        }

        try {
            [$count, $head] = DB::transaction(function () use ($limit) {
                $head = AuditSeal::orderByDesc('seq')->lockForUpdate()->first() ?? $this->append(null, null, $this->legacyDigest());
                $from = (int) AuditSeal::max('audit_log_id') - self::OVERLAP;
                $logs = AuditLog::whereNotNull('signature')->where('id', '>', $from)
                    ->whereNotExists(fn ($q) => $q->from('audit_seals')->whereColumn('audit_seals.audit_log_id', 'audit_logs.id'))
                    ->orderBy('id')->limit($limit)->get(['id', 'event_id', 'signature']);
                foreach ($logs as $log) {
                    $head = $this->append($head, $log->id, $log->event_id.'|'.$log->signature);
                }

                return [$logs->count(), $head];
            });
            $this->saveAnchor($head);

            return $count;
        } finally {
            $lock->release();
        }
    }

    /**
     * Confere tudo: assinatura de cada registro, ordem dos selos, faltas e o último selo guardado fora do banco.
     *
     * @return array{ok: bool, checked: int, unsealed: int, legacy: int, head: ?array{seq: int, hash: string}, problems: list<string>}
     */
    public function verify(): array
    {
        $problems = [];
        $add = function (string $problem) use (&$problems) {
            if (count($problems) < 50) {
                $problems[] = $problem;
            }
        };
        $checked = 0;
        $previous = null;
        $anchor = $this->anchor();
        $anchorSeen = $anchor === null;

        AuditSeal::orderBy('seq')->chunk(500, function ($seals) use (&$checked, &$previous, &$anchorSeen, $anchor, $add) {
            $logs = AuditLog::whereIn('id', $seals->pluck('audit_log_id')->filter())->get()->keyBy('id');
            foreach ($seals as $seal) {
                if ((int) $seal->seq !== ($previous ? $previous->seq + 1 : 0)) {
                    $add('Falta um selo antes do número '.$seal->seq.'.');
                }
                if ($seal->audit_log_id === null) {
                    $content = $this->legacyDigest();
                } elseif ($log = $logs->get($seal->audit_log_id)) {
                    $content = $log->event_id.'|'.$log->signature;
                    if (! $this->validSignature($log)) {
                        $add('O registro '.$log->id.' foi alterado.');
                    }
                } else {
                    $content = null;
                    $add('O registro '.$seal->audit_log_id.' foi apagado.');
                }
                if ($content !== null && ! hash_equals($this->sealHash($seal, $previous?->hash, $content), $seal->hash)) {
                    $add($seal->audit_log_id === null ? 'Os registros antigos mudaram.' : 'O selo '.$seal->seq.' não confere.');
                }
                if ($anchor && (int) $seal->seq === $anchor['seq']) {
                    $anchorSeen = hash_equals($anchor['hash'], $seal->hash);
                }
                $previous = $seal;
                $checked++;
            }
        });

        if (! $anchorSeen) {
            $add('O último selo guardado fora do banco (número '.$anchor['seq'].') não existe ou mudou: registros recentes podem ter sido retirados.');
        }

        $loose = AuditLog::whereNotNull('signature')
            ->whereNotExists(fn ($q) => $q->from('audit_seals')->whereColumn('audit_seals.audit_log_id', 'audit_logs.id'))->orderBy('id');
        $unsealed = 0;
        foreach ($loose->lazy(500) as $log) {
            $unsealed++;
            if (! $this->validSignature($log)) {
                $add('O registro '.$log->id.' foi alterado ou não veio do sistema.');
            }
        }

        return [
            'ok' => $problems === [],
            'checked' => max(0, $checked - 1),
            'unsealed' => $unsealed,
            'legacy' => AuditLog::whereNull('signature')->count(),
            'head' => $previous ? ['seq' => (int) $previous->seq, 'hash' => $previous->hash] : null,
            'problems' => $problems,
        ];
    }

    /** Confere, guarda o resultado para o painel, registra e avisa o Master se algo não bater. */
    public function check(): array
    {
        $this->seal();
        $result = $this->verify() + ['at' => now()->toIso8601String()];
        Cache::forever('auditoria-integridade', $result);
        Audit::log($result['ok'] ? 'auditoria.verificada' : 'auditoria.divergencia', null, [
            'conferidos' => $result['checked'], 'anteriores_as_assinaturas' => $result['legacy'],
            'selo' => $result['head']['seq'] ?? null, 'impressao_digital' => $result['head']['hash'] ?? null, 'problemas' => $result['problems'],
        ], result: $result['ok'] ? 'sucesso' : 'erro');

        if (! $result['ok']) {
            Log::critical('Auditoria: a conferência de integridade encontrou divergências.', ['quantidade' => count($result['problems'])]);
            if (Cache::add('auditoria-alerta', true, now()->addHours(12))) {
                $this->mailMaster('Alerta: a auditoria não confere', 'A conferência automática encontrou sinais de mudança nos registros de auditoria: '
                    .implode(' ', array_slice($result['problems'], 0, 5)).' Não apague nada e siga o guia de incidentes antes de qualquer correção.');
            }
        }

        return $result;
    }

    /** A impressão digital fica no e-mail, fora do servidor: serve para comparar se houver suspeita. */
    public function mailFingerprint(): void
    {
        if (config('auditoria.email') && $seal = AuditSeal::orderByDesc('seq')->first()) {
            $this->mailMaster('Impressão digital da auditoria', "Guarde este e-mail. Selo número {$seal->seq}, de "
                .$seal->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i').": {$seal->hash}");
        }
    }

    /** Os gatilhos que impedem alterar e apagar estão no banco? */
    public static function databaseProtected(): bool
    {
        $names = ['audit_logs_no_update', 'audit_logs_no_delete', 'audit_seals_no_update', 'audit_seals_no_delete'];
        $query = DB::getDriverName() === 'sqlite'
            ? DB::table('sqlite_master')->where('type', 'trigger')->whereIn('name', $names)
            : DB::table('information_schema.triggers')->whereRaw('trigger_schema = database()')->whereIn('trigger_name', $names);

        return $query->count() === count($names);
    }

    private function mailMaster(string $subject, string $text): void
    {
        User::where('role', Role::Master)->whereNull('suspended_at')->get()->each->notify(new Aviso($subject, $text));
    }

    public function validSignature(AuditLog $log): bool
    {
        $row = $log->attributesToArray();
        $row['created_at'] = $log->created_at->format('Y-m-d H:i:s');

        return isset($this->keys()[$log->key_id]) && hash_equals($this->sign($row), (string) $log->signature);
    }

    private function append(?AuditSeal $previous, ?int $logId, string $content): AuditSeal
    {
        $seal = (new AuditSeal)->forceFill([
            'seq' => $previous ? $previous->seq + 1 : 0, 'audit_log_id' => $logId, 'key_id' => $this->keyId(),
            'prev_hash' => $previous->hash ?? str_repeat('0', 64),
        ]);
        $seal->forceFill(['hash' => $this->sealHash($seal, $previous?->hash, $content)])->save();

        return $seal;
    }

    private function sealHash(AuditSeal $seal, ?string $previousHash, string $content): string
    {
        return $this->mac($this->keys()[$seal->key_id] ?? '', implode('|', [$seal->seq, $previousHash ?? str_repeat('0', 64), $seal->audit_log_id ?? 'inicio', $content]));
    }

    /** Registros criados antes das assinaturas: não ganham assinatura própria, mas o conjunto fica travado. */
    private function legacyDigest(): string
    {
        $hash = hash_init('sha256');
        foreach (DB::table('audit_logs')->whereNull('signature')->orderBy('id')->select(self::LEGACY_FIELDS)->lazy(500) as $row) {
            $row->details = $row->details === null ? null : json_decode($row->details, true);
            hash_update($hash, $this->canonical((array) $row, self::LEGACY_FIELDS)."\n");
        }

        return hash_final($hash);
    }

    /** O banco pode reordenar as chaves do JSON; aqui a ordem é sempre a mesma. */
    private function canonical(array $row, array $fields): string
    {
        $sort = function (mixed $value) use (&$sort): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map($sort, $value);
        };
        $values = array_map(function (string $field) use ($row, $sort) {
            $value = $row[$field] ?? null;

            return is_int($value) ? (string) $value : $sort($value);
        }, $fields);

        return json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function mac(string $key, string $content): string
    {
        return hash_hmac('sha256', $content, $key);
    }

    private function currentKey(): string
    {
        return (string) config('auditoria.key') ?: hash_hmac('sha256', 'auditoria', (string) config('app.key'));
    }

    private function idOf(string $key): string
    {
        return substr(hash('sha256', 'auditoria|'.$key), 0, 8);
    }

    /** @return array<string, string> */
    private function keys(): array
    {
        $derived = hash_hmac('sha256', 'auditoria', (string) config('app.key'));
        $keys = [];
        foreach ([$this->currentKey(), $derived, ...config('auditoria.previous_keys')] as $key) {
            $keys[$this->idOf($key)] = $key;
        }

        return $keys;
    }

    private function saveAnchor(AuditSeal $head): void
    {
        if (! $path = config('auditoria.anchor')) {
            return;
        }
        // Se o selo guardado sumiu do banco, mantém a marca anterior: é ela que denuncia a falta.
        $anchor = $this->anchor();
        if ($anchor && ! AuditSeal::where('seq', $anchor['seq'])->where('hash', $anchor['hash'])->exists()) {
            return;
        }
        $data = ['seq' => (int) $head->seq, 'hash' => $head->hash];
        @mkdir(dirname($path), 0700, true);
        file_put_contents($path.'.novo', json_encode($data + ['mac' => $this->anchorMac($data)]), LOCK_EX);
        chmod($path.'.novo', 0600);
        rename($path.'.novo', $path);
    }

    /** @return array{seq: int, hash: string}|null */
    private function anchor(): ?array
    {
        $path = config('auditoria.anchor');
        if (! $path || ! is_file($path)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $anchor = ['seq' => (int) $data['seq'], 'hash' => (string) $data['hash']];
            $macs = array_map(fn ($key) => $this->mac($key, 'ancora|'.$anchor['seq'].'|'.$anchor['hash']), $this->keys());

            return in_array($data['mac'], $macs, true) ? $anchor : ['seq' => -1, 'hash' => 'ancora-adulterada'];
        } catch (Throwable) {
            return ['seq' => -1, 'hash' => 'ancora-adulterada'];
        }
    }

    private function anchorMac(array $data): string
    {
        return $this->mac($this->currentKey(), 'ancora|'.$data['seq'].'|'.$data['hash']);
    }
}
