<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Refund;
use App\Models\User;
use App\Services\Audit;
use App\Services\AuditCatalog;
use App\Services\AuditChain;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Somente leitura: não existe rota para alterar ou apagar a auditoria. */
class AuditController extends Controller
{
    private const TIMEZONE = 'America/Sao_Paulo';

    private const EXPORT_LIMIT = 50000;

    private const LIST_COLUMNS = ['id', 'created_at', 'user_id', 'action', 'subject_type', 'subject_id', 'actor_type', 'actor_name', 'actor_email', 'actor_role',
        'module', 'result', 'description', 'customer_name', 'customer_email', 'order_id', 'ip'];

    private const SORTS = ['data' => 'id', 'responsavel' => 'actor_name', 'modulo' => 'module', 'acao' => 'action', 'resultado' => 'result'];

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $order = $request->validate(['ordem' => ['nullable', Rule::in(array_keys(self::SORTS))], 'sentido' => ['nullable', 'in:asc,desc']]);
        $direction = $order['sentido'] ?? 'desc';
        $page = $this->query($filters)->orderBy(self::SORTS[$order['ordem'] ?? 'data'], $direction)->orderBy('id', $direction)
            ->paginate(25, self::LIST_COLUMNS);
        $this->withCurrentUsers($page->getCollection());

        // Uma linha por pessoa a cada 10 minutos: mudar de página não enche a auditoria.
        if (Cache::add('auditoria-consulta:'.$request->user()->id, true, 600)) {
            Audit::log('auditoria.consulta', null, ['filtros' => array_filter($filters)]);
        }

        return response()->json($page->through(fn (AuditLog $log) => $this->row($log)));
    }

    public function summary(Request $request): JsonResponse
    {
        $query = $this->query($this->filters($request));
        $row = $query->toBase()->selectRaw("count(*) as total,
            sum(case when actor_type = 'pessoa' and actor_role <> 'cliente' then 1 else 0 end) as admin,
            sum(case when action = 'pagamento.aprovado' then 1 else 0 end) as approved,
            sum(case when action = 'pagamento.recusado' then 1 else 0 end) as refused,
            sum(case when action = 'estorno.solicitado' then 1 else 0 end) as refunds_requested,
            sum(case when action = 'estorno.confirmado' then 1 else 0 end) as refunds_confirmed,
            sum(case when action = 'estorno.recusado' then 1 else 0 end) as refunds_refused,
            sum(case when (module = 'seguranca' and result in ('erro', 'negado')) or action = 'login.falha' or result = 'negado' and module = 'auditoria' then 1 else 0 end) as security")->first();
        // "Em processamento" é a situação de agora, não quantas vezes passou por ela.
        $ids = $this->query($this->filters($request))->whereNotNull('refund_id')->select('refund_id');

        return response()->json(['data' => array_map(intval(...), (array) $row)
            + ['refunds_processing' => Refund::whereIn('status', Refund::OPEN)->whereIn('id', $ids)->count()]]);
    }

    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'modules' => AuditCatalog::MODULES,
            'actions' => array_map(fn (array $item) => ['module' => $item[0], 'label' => $item[1]], AuditCatalog::ACTIONS),
            'roles' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all() + ['sistema' => 'Sistema'],
            'integrity' => Cache::get('auditoria-integridade'),
            'protected' => AuditChain::databaseProtected(),
        ]]);
    }

    public function show(int $id, AuditChain $chain): JsonResponse
    {
        $log = AuditLog::findOrFail($id);
        $this->withCurrentUsers(collect([$log]));
        $refund = $log->refund_id ? Refund::with('payment')->find($log->refund_id) : null;

        return response()->json(['data' => $this->row($log) + $log->only('event_id', 'details', 'before', 'after', 'customer_id', 'transaction_id', 'refund_id',
            'gateway', 'payment_method', 'payment_status', 'user_agent', 'request_id', 'session_ref', 'user_id') + [
                'integrity' => $log->signature === null ? 'antigo' : ($chain->validSignature($log) ? 'ok' : 'alterado'),
                'refund' => $refund ? $this->refund($refund) : null,
            ]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);
        // O limite de id deixa o arquivo igual à contagem registrada, mesmo que cheguem eventos novos.
        $last = (int) AuditLog::max('id');
        $count = (clone $query)->where('id', '<=', $last)->count();
        abort_if($count > self::EXPORT_LIMIT, 422, 'São '.number_format($count, 0, ',', '.').' registros. Escolha um período menor: o limite é 50.000 por arquivo.');
        Audit::log('auditoria.exportada', null, ['filtros' => array_filter($filters), 'formato' => 'csv', 'registros' => $count]);

        $rows = function () use ($query, $last) {
            foreach ($query->where('id', '<=', $last)->lazyByIdDesc(500)->chunk(500) as $chunk) {
                $logs = collect($chunk->all());
                $this->withCurrentUsers($logs);
                foreach ($logs as $log) {
                    $row = $this->row($log);
                    $json = fn (?array $data) => $data === null ? '' : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    yield [$log->id, $log->event_id, $log->created_at->timezone(self::TIMEZONE)->format('d/m/Y H:i:s'), $row['actor_name'], $row['actor_email'],
                        $row['actor_role_label'], $row['module_label'], $row['action_label'], $row['description'], $row['result'], $log->customer_name, $log->customer_email,
                        $log->order_id, $log->transaction_id, $log->gateway, $log->payment_method, $log->payment_status, $log->ip, $log->user_agent,
                        $json($log->before), $json($log->after), $json($log->details)];
                }
            }
        };

        return Csv::download('auditoria-'.now(self::TIMEZONE)->format('Y-m-d-His'), ['Número', 'Evento', 'Data e hora (Brasília)', 'Responsável', 'E-mail', 'Perfil',
            'Módulo', 'Ação', 'Descrição', 'Resultado', 'Pessoa afetada', 'E-mail da pessoa afetada', 'Pedido', 'Transação', 'Gateway', 'Forma de pagamento',
            'Situação do pagamento', 'IP', 'Navegador', 'Antes', 'Depois', 'Detalhes'], $rows());
    }

    public function verify(AuditChain $chain): JsonResponse
    {
        return response()->json(['data' => $chain->check()]);
    }

    public function refuse(Request $request): never
    {
        Audit::limited('alteracao:'.$request->user()->id, 20, fn () => Audit::log('auditoria.tentativa_alteracao', null,
            ['metodo' => $request->method(), 'endereco' => mb_substr($request->path(), 0, 200)], result: 'negado'));
        abort(405, 'A auditoria não pode ser alterada nem apagada.');
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return $request->validate([
            'busca' => ['nullable', 'string', 'max:120'],
            'responsavel' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'max:190'],
            'perfil' => ['nullable', Rule::in(['sistema', ...array_column(Role::cases(), 'value')])],
            'modulo' => ['nullable', Rule::in(array_keys(AuditCatalog::MODULES))],
            'acao' => ['nullable', Rule::in(array_keys(AuditCatalog::ACTIONS))],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d'],
            'resultado' => ['nullable', 'in:sucesso,erro,pendente,negado'],
            'situacao_pagamento' => ['nullable', 'in:iniciado,pendente,em_processamento,aprovado,recusado,cancelado,expirado,falha_comunicacao'],
            'situacao_estorno' => ['nullable', Rule::in(Refund::STATUSES)],
            'gateway' => ['nullable', 'in:mercadopago,simulado'],
            'metodo' => ['nullable', 'in:pix,credito,debito,boleto,outros'],
            'cliente' => ['nullable', 'string', 'max:190'],
            'pedido' => ['nullable', 'string', 'max:30'],
            'transacao' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function query(array $filters): Builder
    {
        $value = fn (string $name) => filled($filters[$name] ?? null) ? trim((string) $filters[$name]) : null;
        $like = fn (string $text) => '%'.addcslashes($text, '%_\\').'%';
        // O painel mostra o fim do número do pedido, com "#" na frente.
        $orderLike = fn (string $text) => $like(ltrim($text, '#'));
        $legacyUsers = fn (string $text) => User::where('name', 'like', $like($text))->orWhere('email', 'like', $like($text))->select('id');
        $day = fn (string $date) => Carbon::createFromFormat('Y-m-d', $date, self::TIMEZONE);

        return AuditLog::query()
            ->when($value('busca'), fn ($q, $text) => $q->where(fn ($q) => $q
                ->where('actor_name', 'like', $like($text))->orWhere('actor_email', 'like', $like($text))
                ->orWhere('customer_name', 'like', $like($text))->orWhere('customer_email', 'like', $like($text))
                ->orWhere('order_id', 'like', $orderLike($text))->orWhere('transaction_id', $text)->orWhere('description', 'like', $like($text))
                ->orWhere(fn ($q) => $q->whereNull('signature')->whereIn('user_id', $legacyUsers($text)))))
            ->when($value('responsavel'), fn ($q, $text) => $q->where(fn ($q) => $q->where('actor_name', 'like', $like($text))
                ->orWhere(fn ($q) => $q->whereNull('signature')->whereIn('user_id', $legacyUsers($text)))))
            ->when($value('email'), fn ($q, $text) => $q->where(fn ($q) => $q->where('actor_email', 'like', $like($text))
                ->orWhere(fn ($q) => $q->whereNull('signature')->whereIn('user_id', $legacyUsers($text)))))
            ->when($value('perfil'), fn ($q, $role) => $q->where('actor_role', $role))
            ->when($value('modulo'), fn ($q, $module) => $q->where(fn ($q) => $q->where('module', $module)
                ->orWhere(fn ($q) => $q->whereNull('module')->whereIn('action', AuditCatalog::actionsOf($module)))))
            ->when($value('acao'), fn ($q, $action) => $q->where('action', $action))
            ->when($value('de'), fn ($q, $date) => $q->where('created_at', '>=', $day($date)->startOfDay()->utc()))
            ->when($value('ate'), fn ($q, $date) => $q->where('created_at', '<=', $day($date)->endOfDay()->utc()))
            ->when($value('resultado'), fn ($q, $result) => $q->where('result', $result))
            ->when($value('situacao_pagamento'), fn ($q, $status) => $q->where('module', 'pagamentos')->where('payment_status', $status))
            ->when($value('situacao_estorno'), fn ($q, $status) => $q->whereIn('refund_id', Refund::where('status', $status)->select('id')))
            ->when($value('gateway'), fn ($q, $gateway) => $q->where('gateway', $gateway))
            ->when($value('metodo'), fn ($q, $method) => $q->where('payment_method', $method))
            ->when($value('cliente'), fn ($q, $text) => $q->where(fn ($q) => $q->where('customer_name', 'like', $like($text))->orWhere('customer_email', 'like', $like($text))))
            ->when($value('pedido'), fn ($q, $text) => $q->where('order_id', 'like', $orderLike($text)))
            ->when($value('transacao'), fn ($q, $text) => $q->where('transaction_id', $text));
    }

    /** Registros antigos só guardaram o número da pessoa. Mostra o cadastro de hoje, e a tela avisa isso. */
    private function withCurrentUsers(Collection $logs): void
    {
        $old = $logs->filter(fn (AuditLog $log) => $log->actor_name === null && $log->user_id !== null);
        $users = User::whereIn('id', $old->pluck('user_id')->unique())->get(['id', 'name', 'email', 'role'])->keyBy('id');
        $old->each(fn (AuditLog $log) => $log->setRelation('currentUser', $users->get($log->user_id)));
    }

    private function row(AuditLog $log): array
    {
        $current = $log->relationLoaded('currentUser') ? $log->getRelation('currentUser') : null;
        $old = $log->actor_name === null;
        $role = $log->actor_role ?? $current?->role->value;

        return $log->only('id', 'action', 'result', 'customer_name', 'customer_email', 'order_id', 'subject_type', 'subject_id', 'ip', 'actor_type') + [
            'created_at' => $log->created_at->toIso8601String(),
            'actor_name' => $log->actor_name ?? $current?->name ?? 'Não identificado',
            'actor_email' => $log->actor_email ?? $current?->email,
            'actor_role' => $role,
            'actor_role_label' => $role === 'sistema' ? 'Sistema' : Role::tryFrom((string) $role)?->label(),
            // Verdadeiro quando nome e e-mail vieram do cadastro atual, não do momento da ação.
            'current_data' => $old && $current !== null,
            'module' => $log->module ?? AuditCatalog::module($log->action),
            'module_label' => AuditCatalog::MODULES[$log->module ?? AuditCatalog::module($log->action)],
            'action_label' => AuditCatalog::label($log->action),
            'description' => $log->description ?? AuditCatalog::label($log->action),
        ];
    }

    private function refund(Refund $refund): array
    {
        return $refund->only('id', 'order_id', 'source', 'requested_by', 'requester_name', 'requester_email', 'status', 'amount_cents', 'confirmed_cents', 'reason',
            'provider', 'provider_refund_id', 'provider_status', 'error_code', 'error_message', 'attempts', 'created_at', 'processed_at', 'checked_at',
            'confirmed_at', 'confirmed_via', 'confirmation_event') + [
                'requester_role_label' => Role::tryFrom((string) $refund->requester_role)?->label(),
                'transaction_id' => $refund->payment->provider_payment_id,
                'paid_cents' => $refund->payment->amount_cents,
                'refunded_cents' => $refund->payment->refunded_cents,
                'remaining_cents' => $refund->payment->amount_cents - $refund->payment->refunded_cents,
            ];
    }
}
