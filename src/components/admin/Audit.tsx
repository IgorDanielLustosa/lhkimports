import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { useRef, useState, type ReactNode } from "react";
import { Pager } from "@/components/market/Pager";
import {
  Field,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Select,
} from "@/components/market/ui";
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { api, download, orderNumber } from "@/lib/api";
import { useAction, useApi, type Page } from "@/lib/market";
import { cn } from "@/lib/utils";
import {
  auditDateTime,
  fieldLabel,
  fieldValue,
  METHODS,
  PAYMENT_STATUS,
  RESULTS,
} from "./audit-format";
import { refundStatuses, RefundStatus } from "./refund";
import { Failure } from "./shared";

type Entry = {
  id: number;
  created_at: string;
  action_label: string;
  description: string;
  result: string | null;
  module_label: string;
  actor_type: string | null;
  actor_name: string;
  actor_email: string | null;
  actor_role_label: string | null;
  current_data: boolean;
  customer_name: string | null;
  customer_email: string | null;
  order_id: string | null;
  ip: string | null;
};
type Refund = {
  id: string;
  source: string;
  requested_by: number | null;
  requester_name: string | null;
  requester_email: string | null;
  requester_role_label: string | null;
  status: string;
  amount_cents: number;
  confirmed_cents: number | null;
  reason: string | null;
  provider: string;
  provider_refund_id: string | null;
  provider_status: string | null;
  error_code: string | null;
  error_message: string | null;
  attempts: number;
  created_at: string;
  processed_at: string | null;
  checked_at: string | null;
  confirmed_at: string | null;
  confirmed_via: string | null;
  confirmation_event: string | null;
  transaction_id: string | null;
  paid_cents: number;
  refunded_cents: number;
  remaining_cents: number;
};
type Values = Record<string, unknown> | null;
type Detail = Entry & {
  event_id: string | null;
  user_id: number | null;
  customer_id: number | null;
  details: Values;
  before: Values;
  after: Values;
  transaction_id: string | null;
  gateway: string | null;
  payment_method: string | null;
  payment_status: string | null;
  user_agent: string | null;
  request_id: string | null;
  session_ref: string | null;
  integrity: "ok" | "antigo" | "alterado";
  refund: Refund | null;
};
type Integrity = {
  ok: boolean;
  checked: number;
  legacy: number;
  at: string;
  problems: string[];
};
type Options = {
  modules: Record<string, string>;
  actions: Record<string, { module: string; label: string }>;
  roles: Record<string, string>;
  integrity: Integrity | null;
  protected: boolean;
};
type Summary = Record<
  | "total"
  | "admin"
  | "approved"
  | "refused"
  | "refunds_requested"
  | "refunds_processing"
  | "refunds_confirmed"
  | "refunds_refused"
  | "security",
  number
>;

const INDICATORS: [keyof Summary, string][] = [
  ["total", "Eventos"],
  ["admin", "Ações da equipe"],
  ["security", "Falhas de segurança"],
  ["approved", "Pagamentos aprovados"],
  ["refused", "Pagamentos recusados"],
  ["refunds_requested", "Estornos solicitados"],
  ["refunds_processing", "Estornos sem confirmação agora"],
  ["refunds_confirmed", "Estornos confirmados"],
  ["refunds_refused", "Estornos recusados"],
];

export function Audit({ canExport }: { canExport: boolean }) {
  const form = useRef<HTMLFormElement>(null);
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [sort, setSort] = useState("ordem=data&sentido=desc");
  const [module, setModule] = useState("");
  const [open, setOpen] = useState<number | null>(null);
  const options = useApi<{ data: Options }>("/admin/auditoria/opcoes").data?.data;
  const path = `/admin/auditoria?${query}&${sort}&page=${page}`;
  const list = useQuery({
    queryKey: ["api", path],
    queryFn: () => api<Page<Entry>>(path),
    placeholderData: keepPreviousData,
    retry: false,
  });
  const summary = useApi<{ data: Summary }>(`/admin/auditoria/resumo?${query}`).data?.data;
  const exporting = useAction(() =>
    download(
      `/admin/auditoria/exportar?${query}`,
      `auditoria-${new Date().toLocaleDateString("sv-SE")}.csv`,
    ),
  );

  const apply = () => {
    if (!form.current) return;
    const filled = [...new FormData(form.current)].filter(([, value]) => String(value).trim());
    setQuery(new URLSearchParams(filled.map(([key, value]) => [key, String(value)])).toString());
    setPage(1);
  };
  const clear = () => {
    form.current?.reset();
    setModule("");
    setQuery("");
    setPage(1);
  };

  return (
    <>
      {options && <IntegrityLine options={options} canCheck={canExport} />}

      <form
        ref={form}
        role="search"
        aria-label="Filtros da auditoria"
        className="mb-6 space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          apply();
        }}
      >
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_1fr]">
          <Field
            label="Buscar"
            name="busca"
            placeholder="Nome, e-mail, pedido ou transação"
            maxLength={120}
          />
          <Select
            label="Módulo"
            name="modulo"
            value={module}
            onChange={(event) => setModule(event.target.value)}
          >
            <option value="">Todos</option>
            <Choices items={options?.modules} />
          </Select>
          <Select label="Resultado" name="resultado">
            <option value="">Todos</option>
            <Choices
              items={Object.fromEntries(Object.entries(RESULTS).map(([id, item]) => [id, item[0]]))}
            />
          </Select>
          <Field label="De" name="de" type="date" />
          <Field label="Até" name="ate" type="date" />
        </div>
        <details className="rounded-xl border border-border px-4 py-3">
          <summary className="cursor-pointer text-sm text-foreground">Mais filtros</summary>
          <div className="mt-4 grid grid-cols-1 gap-4 pb-2 sm:grid-cols-2 lg:grid-cols-3">
            <Field label="Responsável" name="responsavel" maxLength={120} />
            <Field label="E-mail do responsável" name="email" maxLength={190} />
            <Select label="Perfil" name="perfil">
              <option value="">Todos</option>
              <Choices items={options?.roles} />
            </Select>
            <Select label="Ação" name="acao">
              <option value="">Todas</option>
              {Object.entries(options?.actions ?? {})
                .filter(([, action]) => !module || action.module === module)
                .map(([id, action]) => (
                  <option key={id} value={id}>
                    {action.label}
                  </option>
                ))}
            </Select>
            <Select label="Situação do pagamento" name="situacao_pagamento">
              <option value="">Todas</option>
              <Choices items={PAYMENT_STATUS} />
            </Select>
            <Select label="Situação do estorno" name="situacao_estorno">
              <option value="">Todas</option>
              {refundStatuses.map((status) => (
                <option key={status.id} value={status.id}>
                  {status.label}
                </option>
              ))}
            </Select>
            <Select label="Gateway" name="gateway">
              <option value="">Todos</option>
              <option value="mercadopago">Mercado Pago</option>
            </Select>
            <Select label="Forma de pagamento" name="metodo">
              <option value="">Todas</option>
              <Choices items={METHODS} />
            </Select>
            <Field label="Cliente ou pessoa afetada" name="cliente" maxLength={190} />
            <Field label="Número do pedido" name="pedido" maxLength={30} />
            <Field label="Número da transação" name="transacao" maxLength={100} />
          </div>
        </details>
        <div className="flex flex-wrap gap-3">
          <button type="submit" className={primaryButton}>
            Filtrar
          </button>
          <button type="button" className={secondaryButton} onClick={clear}>
            Limpar
          </button>
          {canExport && (
            <button
              type="button"
              className={secondaryButton}
              disabled={exporting.isPending}
              onClick={() => exporting.mutate(undefined)}
            >
              {exporting.isPending ? "Gerando…" : "Exportar CSV"}
            </button>
          )}
        </div>
      </form>
      <Failure error={exporting.error ?? list.error} />

      <dl className="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-border bg-border sm:grid-cols-3">
        {INDICATORS.map(([key, label]) => (
          <div key={key} className="bg-card px-4 py-3">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 text-lg font-semibold text-foreground tabular-nums">
              {summary ? summary[key].toLocaleString("pt-BR") : "…"}
            </dd>
          </div>
        ))}
      </dl>

      <Select
        label="Ordenar por"
        value={sort}
        onChange={(event) => {
          setSort(event.target.value);
          setPage(1);
        }}
        className="mb-4 max-w-60"
      >
        <option value="ordem=data&sentido=desc">Mais recentes</option>
        <option value="ordem=data&sentido=asc">Mais antigos</option>
        <option value="ordem=responsavel&sentido=asc">Responsável</option>
        <option value="ordem=modulo&sentido=asc">Módulo</option>
        <option value="ordem=acao&sentido=asc">Ação</option>
        <option value="ordem=resultado&sentido=asc">Resultado</option>
      </Select>

      {!list.data ? (
        !list.error && <p className="text-sm text-muted-foreground">Carregando…</p>
      ) : list.data.data.length === 0 ? (
        <p className="py-8 text-center text-sm text-muted-foreground">
          Nenhum registro com esses filtros.
        </p>
      ) : (
        <div className={cn(list.isPlaceholderData && "opacity-60")}>
          <Entries items={list.data.data} onOpen={setOpen} />
          <Pager page={list.data} onChange={setPage} />
        </div>
      )}
      {open !== null && <EntryDialog id={open} onClose={() => setOpen(null)} />}
    </>
  );
}

const Choices = ({ items }: { items: Record<string, string> | undefined }) =>
  Object.entries(items ?? {}).map(([id, label]) => (
    <option key={id} value={id}>
      {label}
    </option>
  ));

function IntegrityLine({ options, canCheck }: { options: Options; canCheck: boolean }) {
  const check = useAction(() =>
    api<{ data: Integrity }>("/admin/auditoria/conferir", { method: "POST" }),
  );
  const last = check.data?.data ?? options.integrity;
  return (
    <div className="mb-6 space-y-3">
      {last && !last.ok && (
        <Notice tone="error">
          A conferência encontrou sinais de mudança nos registros: {last.problems.join(" ")}
        </Notice>
      )}
      {!options.protected && (
        <Notice tone="error">
          O banco de dados está sem o bloqueio contra alteração e exclusão. As assinaturas continuam
          acusando mudanças.
        </Notice>
      )}
      <Failure error={check.error} />
      <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
        <span>
          {last
            ? `${last.ok ? "Integridade conferida sem divergências" : "Última conferência"} em ${auditDateTime(last.at)}: ${last.checked.toLocaleString("pt-BR")} registros assinados e ${last.legacy.toLocaleString("pt-BR")} anteriores às assinaturas.`
            : "A integridade ainda não foi conferida."}
        </span>
        {canCheck && (
          <button
            type="button"
            className="text-gold underline"
            disabled={check.isPending}
            onClick={() => check.mutate(undefined)}
          >
            {check.isPending ? "Conferindo…" : "Conferir agora"}
          </button>
        )}
      </p>
    </div>
  );
}

function Result({ value }: { value: string | null }) {
  const [label, tone] = RESULTS[value ?? ""] ?? ["Não informado", ""];
  return <span className={cn("text-sm font-medium whitespace-nowrap", tone)}>{label}</span>;
}

function Actor({ entry }: { entry: Entry }) {
  return (
    <>
      <span className="block text-foreground">{entry.actor_name}</span>
      {entry.actor_email && (
        <span className="block text-xs break-all text-muted-foreground">{entry.actor_email}</span>
      )}
      {entry.current_data && (
        <span className="block text-xs text-muted-foreground italic">nome do cadastro atual</span>
      )}
    </>
  );
}

function Entries({ items, onOpen }: { items: Entry[]; onOpen: (id: number) => void }) {
  const details = (entry: Entry) => (
    <button
      type="button"
      className="text-sm text-gold underline"
      aria-label={`Detalhes: ${entry.description}`}
      onClick={() => onOpen(entry.id)}
    >
      Detalhes
    </button>
  );
  return (
    <>
      <div className="surface-panel hidden rounded-2xl xl:block">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-border text-xs text-muted-foreground">
              {["Data e hora", "Responsável e e-mail", "Perfil", "Módulo", "Ação e descrição"].map(
                (label) => (
                  <th key={label} scope="col" className="px-3 py-3 font-medium first:pl-5">
                    {label}
                  </th>
                ),
              )}
              <th scope="col" className="px-3 py-3 font-medium">
                Resultado
              </th>
              <th scope="col" className="py-3 pr-5 pl-3">
                <span className="sr-only">Detalhes</span>
              </th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {items.map((entry) => (
              <tr key={entry.id} className="align-top">
                <td className="w-24 py-3 pr-3 pl-5 text-muted-foreground tabular-nums">
                  {auditDateTime(entry.created_at)}
                </td>
                <td className="w-52 px-3 py-3">
                  <Actor entry={entry} />
                </td>
                <td className="w-32 px-3 py-3 text-muted-foreground">
                  {entry.actor_role_label ?? "Sem perfil"}
                </td>
                <td className="w-28 px-3 py-3 text-muted-foreground">{entry.module_label}</td>
                <td className="px-3 py-3 break-words text-foreground">{entry.description}</td>
                <td className="px-3 py-3">
                  <Result value={entry.result} />
                </td>
                <td className="py-3 pr-5 pl-3">{details(entry)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <ul className="space-y-3 xl:hidden">
        {items.map((entry) => (
          <li key={entry.id} className="surface-panel space-y-2 rounded-2xl p-4 text-sm">
            <div className="flex items-start justify-between gap-3">
              <p className="min-w-0 break-words text-foreground">{entry.description}</p>
              <Result value={entry.result} />
            </div>
            <div>
              <Actor entry={entry} />
            </div>
            <div className="flex items-end justify-between gap-3">
              <p className="text-xs text-muted-foreground">
                {entry.actor_role_label ?? "Sem perfil"} · {entry.module_label} ·{" "}
                {auditDateTime(entry.created_at)}
              </p>
              {details(entry)}
            </div>
          </li>
        ))}
      </ul>
    </>
  );
}

function EntryDialog({ id, onClose }: { id: number; onClose: () => void }) {
  const { data, error } = useApi<{ data: Detail }>(`/admin/auditoria/${id}`);
  const entry = data?.data;
  return (
    <Dialog open onOpenChange={(next) => !next && onClose()}>
      <DialogContent className="max-h-[90dvh] max-w-3xl overflow-y-auto">
        <DialogTitle className="pr-6 font-sans text-lg leading-snug">
          {entry?.description ?? "Registro"}
        </DialogTitle>
        <DialogDescription>
          {entry
            ? `${entry.module_label} · ${auditDateTime(entry.created_at)}`
            : "Detalhes do registro"}
        </DialogDescription>
        {error ? (
          <Notice tone="error">{error.message}</Notice>
        ) : !entry ? (
          <p className="text-sm text-muted-foreground">Carregando…</p>
        ) : (
          <EntryDetail entry={entry} />
        )}
      </DialogContent>
    </Dialog>
  );
}

function EntryDetail({ entry }: { entry: Detail }) {
  return (
    <div className="min-w-0 space-y-6">
      {entry.integrity === "alterado" && (
        <Notice tone="error">
          A assinatura deste registro não confere: ele foi mudado depois de gravado.
        </Notice>
      )}
      <Section title="Responsável">
        <Facts
          items={[
            ["Nome", entry.actor_name],
            ["E-mail", entry.actor_email],
            ["Perfil usado", entry.actor_role_label],
            ["Número do usuário", entry.user_id],
            ["IP", entry.ip],
            ["Resultado", <Result key="r" value={entry.result} />],
          ]}
        />
        {entry.current_data && (
          <p className="mt-3 text-xs text-muted-foreground">
            Este registro é anterior à nova auditoria e guardou só o número da pessoa. Nome, e-mail
            e perfil são os do cadastro atual.
          </p>
        )}
      </Section>

      {(entry.customer_name || entry.order_id) && (
        <Section title="Quem ou o que foi afetado">
          <Facts
            items={[
              ["Nome", entry.customer_name],
              ["E-mail", entry.customer_email],
              ["Número do usuário", entry.customer_id],
              ["Pedido", entry.order_id && orderNumber(entry.order_id)],
            ]}
          />
        </Section>
      )}

      {entry.refund && <RefundStages refund={entry.refund} />}

      {entry.transaction_id || entry.gateway ? (
        <Section title="Pagamento">
          <Facts
            items={[
              ["Gateway", entry.gateway === "mercadopago" ? "Mercado Pago" : entry.gateway],
              ["Transação no gateway", entry.transaction_id],
              ["Forma de pagamento", METHODS[entry.payment_method ?? ""] ?? entry.payment_method],
              [
                "Situação neste registro",
                !entry.refund && (PAYMENT_STATUS[entry.payment_status ?? ""] ?? null),
              ],
            ]}
          />
        </Section>
      ) : null}

      {(entry.before || entry.after) && <Changes before={entry.before} after={entry.after} />}

      {entry.details && (
        <Section title="Informações do registro">
          <Facts items={flatten(entry.details)} />
        </Section>
      )}

      <details className="border-t border-border pt-4">
        <summary className="cursor-pointer text-sm text-foreground">Dados técnicos</summary>
        <div className="mt-4">
          <Facts
            items={[
              ["Número do registro", entry.id],
              ["Identificador do evento", entry.event_id],
              ["Identificador da requisição", entry.request_id],
              ["Identificador da sessão", entry.session_ref],
              ["Navegador", entry.user_agent],
              ["Pedido (completo)", entry.order_id],
              [
                "Assinatura",
                entry.integrity === "ok"
                  ? "Confere"
                  : entry.integrity === "antigo"
                    ? "Anterior às assinaturas"
                    : "Não confere",
              ],
            ]}
          />
        </div>
      </details>
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section>
      <h3 className="mb-3 font-sans text-sm font-semibold text-foreground">{title}</h3>
      {children}
    </section>
  );
}

function Facts({ items }: { items: [string, ReactNode][] }) {
  return (
    <dl className="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
      {items
        .filter(
          ([, value]) => value !== null && value !== undefined && value !== "" && value !== false,
        )
        .map(([label, value]) => (
          <div key={label} className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="break-words text-foreground">{value}</dd>
          </div>
        ))}
    </dl>
  );
}

/** Um nível de grupos ("Solicitante: nome") basta para o que a auditoria guarda. */
function flatten(values: Record<string, unknown>): [string, ReactNode][] {
  return Object.entries(values).flatMap(([key, value]): [string, ReactNode][] =>
    value !== null && typeof value === "object" && !Array.isArray(value)
      ? Object.entries(value).map(([inner, item]) => [
          `${fieldLabel(key)}: ${fieldLabel(inner).toLowerCase()}`,
          item === null ? null : fieldValue(inner, item),
        ])
      : [[fieldLabel(key), value === null ? null : fieldValue(key, value)]],
  );
}

function Changes({ before, after }: { before: Values; after: Values }) {
  const keys = [...new Set([...Object.keys(before ?? {}), ...Object.keys(after ?? {})])];
  return (
    <Section title="Antes e depois">
      <table className="w-full table-fixed text-left text-sm">
        <thead>
          <tr className="border-b border-border text-xs text-muted-foreground">
            <th scope="col" className="w-1/4 py-2 pr-3 font-medium">
              Campo
            </th>
            <th scope="col" className="py-2 pr-3 font-medium">
              Antes
            </th>
            <th scope="col" className="py-2 font-medium">
              Depois
            </th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {keys.map((key) => (
            <tr key={key} className="align-top">
              <th scope="row" className="py-2 pr-3 font-normal text-muted-foreground">
                {fieldLabel(key)}
              </th>
              <td className="py-2 pr-3 break-words text-muted-foreground">
                {before && key in before ? fieldValue(key, before[key]) : "Sem valor"}
              </td>
              <td className="py-2 break-words text-foreground">
                {after && key in after ? fieldValue(key, after[key]) : "Sem valor"}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Section>
  );
}

function RefundStages({ refund }: { refund: Refund }) {
  const cents = (value: number) => fieldValue("_centavos", value);
  const gateway = refund.provider === "mercadopago" ? "Mercado Pago" : refund.provider;
  const confirmed = refund.status === "confirmado";
  return (
    <Panel className="shadow-none">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h3 className="font-sans font-semibold text-foreground">Situação atual do estorno</h3>
        <RefundStatus value={refund.status} />
      </div>
      <Facts
        items={[
          ["Valor pago pelo cliente", cents(refund.paid_cents)],
          ["Já devolvido neste pedido", cents(refund.refunded_cents)],
          ["Restante", cents(refund.remaining_cents)],
          ["Transação original", refund.transaction_id],
        ]}
      />
      <ol className="mt-6 space-y-5">
        <Stage
          title="1. Solicitado"
          done={refund.source === "painel"}
          waiting="Não houve pedido pela loja: a devolução nasceu no gateway."
        >
          <Facts
            items={[
              ["Quem solicitou", refund.requester_name],
              ["E-mail", refund.requester_email],
              ["Perfil", refund.requester_role_label],
              ["Data", auditDateTime(refund.created_at)],
              ["Valor solicitado", cents(refund.amount_cents)],
              ["Motivo", refund.reason],
            ]}
          />
        </Stage>
        <Stage
          title="2. Processamento no gateway"
          done={refund.processed_at !== null}
          waiting={refund.source === "painel" ? "Ainda não enviado." : (refund.reason ?? "")}
        >
          <Facts
            items={[
              ["Gateway", gateway],
              ["Último envio", refund.processed_at && auditDateTime(refund.processed_at)],
              ["Tentativas", refund.attempts],
              ["Número do estorno no gateway", refund.provider_refund_id],
              ["Resposta do gateway", refund.provider_status],
              ["Código do erro", refund.error_code],
              ["Mensagem", refund.error_message],
              ["Última consulta", refund.checked_at && auditDateTime(refund.checked_at)],
            ]}
          />
        </Stage>
        <Stage
          title="3. Confirmação"
          done={confirmed}
          waiting={
            refund.status === "recusado"
              ? "O gateway recusou. O valor não foi devolvido."
              : "O gateway ainda não confirmou. O valor não foi dado como devolvido."
          }
        >
          <Facts
            items={[
              ["Valor devolvido", refund.confirmed_cents !== null && cents(refund.confirmed_cents)],
              ["Confirmado em", refund.confirmed_at && auditDateTime(refund.confirmed_at)],
              [
                "Confirmado por",
                refund.confirmed_via === "webhook"
                  ? `Aviso do ${gateway}, com assinatura válida`
                  : `Consulta ao ${gateway}`,
              ],
              ["Número do aviso", refund.confirmation_event],
            ]}
          />
        </Stage>
      </ol>
    </Panel>
  );
}

function Stage({
  title,
  done,
  waiting,
  children,
}: {
  title: string;
  done: boolean;
  waiting: string;
  children: ReactNode;
}) {
  return (
    <li className="border-t border-border pt-4">
      <h4 className="mb-3 font-sans text-sm font-medium text-foreground">{title}</h4>
      {done ? children : <p className="text-sm text-muted-foreground">{waiting}</p>}
    </li>
  );
}
