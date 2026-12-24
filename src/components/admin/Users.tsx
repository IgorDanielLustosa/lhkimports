import { useState } from "react";
import { Notice, primaryButton, secondaryButton, Select, Tabs } from "@/components/market/ui";
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { api, dateTime } from "@/lib/api";
import { useAction, useApi, type User } from "@/lib/market";
import { cn } from "@/lib/utils";
import { Failure, SearchList, useCommand } from "./shared";

type Change = {
  id: number;
  from_role: string;
  to_role: string;
  status: string;
  open: boolean;
  created_at: string;
  expires_at: string | null;
  invite_sent_at: string | null;
  invite_failed_at: string | null;
  confirmed_at: string | null;
  email_verified_at: string | null;
  mfa_verified_at: string | null;
  activated_at: string | null;
  cancelled_at: string | null;
};
type Person = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: string;
  created_at: string;
  suspended_at: string | null;
  email_verified: boolean;
  mfa: boolean;
  member: {
    role: string;
    active: boolean;
    joined_at: string;
    rejoined_at: string | null;
    left_at: string | null;
  } | null;
  change: Change | null;
  can_manage: boolean;
};

/** Funções de quem é Funcionário, da que tem menos acesso para a que tem mais. */
const JOBS: Record<string, [label: string, can: string]> = {
  atendimento: ["Atendimento", "pedidos, solicitações e clientes"],
  estoquista: ["Estoquista", "produtos, estoque e preparo dos pedidos"],
  financeiro: ["Financeiro", "pedidos, reembolsos, custos e relatórios"],
  gerente: ["Gerente", "pedidos, produtos, estoque, promoções, entregas, clientes e relatórios"],
  admin: ["Administrador da loja", "toda a loja, menos usuários e conta de pagamento"],
};
const category = (role: string) =>
  role === "cliente"
    ? "Cliente"
    : role === "proprietario"
      ? "Dono"
      : role === "master"
        ? "Administrador do sistema"
        : "Funcionário";
const roleLabel = (role: string) =>
  JOBS[role] ? `Funcionário · ${JOBS[role][0]}` : category(role);

const STATUS: Record<string, [string, "ok" | "wait" | "bad"]> = {
  pending_invitation: ["Aguardando confirmação", "wait"],
  pending_email_verification: ["Aguardando verificação de e-mail", "wait"],
  pending_mfa_setup: ["Aguardando configuração do MFA", "wait"],
  active: ["Ativo", "ok"],
  expired: ["Expirado", "bad"],
  cancelled: ["Cancelado", "bad"],
};

function ChangeStatus({ change }: { change: Change }) {
  const failed = change.status === "pending_invitation" && change.invite_failed_at;
  const [label, tone] = failed
    ? (["Falha no envio do convite", "bad"] as const)
    : (STATUS[change.status] ?? [change.status, "wait"]);
  return (
    <span
      className={cn(
        "inline-block rounded-full border px-2.5 py-1 text-xs font-medium",
        tone === "ok" && "border-success/40 text-success",
        tone === "wait" && "border-gold/40 text-gold",
        tone === "bad" && "border-destructive/40 text-destructive",
      )}
    >
      {label}
    </span>
  );
}

function Facts({ items }: { items: [string, string | null | undefined][] }) {
  return (
    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
      {items.map(([label, value]) => (
        <div key={label} className="min-w-0">
          <dt className="text-xs text-muted-foreground">{label}</dt>
          <dd className="break-words text-foreground">{value || "Não informado"}</dd>
        </div>
      ))}
    </dl>
  );
}

const changeFacts = (change: Change): [string, string][] =>
  (
    [
      ["Pedida em", change.created_at],
      ["Convite enviado em", change.invite_sent_at],
      ["Convite confirmado em", change.confirmed_at],
      ["E-mail verificado em", change.email_verified_at],
      ["MFA validado em", change.mfa_verified_at],
      ["Ativada em", change.activated_at],
      ["Cancelada em", change.cancelled_at],
      [
        change.status === "expired" ? "Venceu em" : "Vale até",
        change.activated_at ? null : change.expires_at,
      ],
    ] as [string, string | null][]
  ).flatMap(([label, value]) => (value ? [[label, dateTime(value)] as [string, string]] : []));

export function Users({ me }: { me: User }) {
  const [group, setGroup] = useState("");
  return (
    <>
      <p className="mb-5 max-w-2xl text-sm text-muted-foreground">
        A pessoa cria a conta no site e confirma o e-mail. Depois, você escolhe o perfil dela aqui.
        Mais acesso só vale depois que ela confirma o convite, o e-mail e o autenticador. Tirar
        alguém da equipe vale na hora.
      </p>
      <Tabs
        items={[
          { id: "", label: "Todos" },
          { id: "pendentes", label: "Pendentes" },
        ]}
        current={group}
        onChange={setGroup}
      />
      <People me={me} group={group} empty="Ninguém encontrado." />
    </>
  );
}

export function Team({ me }: { me: User }) {
  const [group, setGroup] = useState("equipe");
  return (
    <>
      <details className="mb-5 max-w-2xl text-sm">
        <summary className="cursor-pointer text-gold">O que cada perfil pode fazer</summary>
        <ul className="mt-3 space-y-1.5 text-muted-foreground">
          <li>
            <strong className="text-foreground">Administrador do sistema:</strong> está acima de
            todos. Tem acesso total, é o único que escolhe os donos, e ninguém altera a conta dele.
          </li>
          <li>
            <strong className="text-foreground">Dono:</strong> acesso total à loja, define os
            funcionários e os pagamentos.
          </li>
          {Object.entries(JOBS).map(([role, [label, can]]) => (
            <li key={role}>
              <strong className="text-foreground">{label}:</strong> {can}.
            </li>
          ))}
        </ul>
      </details>
      <Tabs
        items={[
          { id: "equipe", label: "Ativos" },
          { id: "antigos", label: "Antigos" },
        ]}
        current={group}
        onChange={setGroup}
      />
      <People
        me={me}
        group={group}
        empty={group === "equipe" ? "Ninguém na equipe." : "Ninguém saiu da equipe."}
      />
    </>
  );
}

function People({ me, group, empty }: { me: User; group: string; empty: string }) {
  const [editing, setEditing] = useState<Person>();
  const [history, setHistory] = useState<Person>();
  const [message, setMessage] = useState("");
  const command = useCommand();
  const act = (question: string, path: string, method: "POST" | "PUT", body?: unknown) =>
    window.confirm(question) && command.mutate({ path, method, body });

  return (
    <>
      {message && (
        <div className="mb-4">
          <Notice>{message}</Notice>
        </div>
      )}
      <Failure error={command.error} />
      <SearchList<Person>
        path={`/admin/usuarios${group && `?grupo=${group}`}`}
        label="Buscar por nome ou e-mail"
        empty={empty}
      >
        {(person) => {
          const change = person.change;
          const canResend =
            change &&
            (change.open || change.status === "expired") &&
            (change.to_role !== "proprietario" || me.role === "master");
          return (
            <div className="space-y-4">
              <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                  <p className="text-foreground">{person.name}</p>
                  <p className="text-xs break-words text-muted-foreground">
                    {person.email}
                    {!person.email_verified && " · e-mail não confirmado"}
                    {person.mfa && " · duas etapas ativa"}
                    {person.suspended_at && " · suspenso"}
                  </p>
                  <p className="mt-1 text-sm text-foreground">
                    {person.id === me.id && "Você · "}
                    {roleLabel(person.role)}
                  </p>
                  {group === "antigos" && person.member?.left_at && (
                    <p className="text-xs text-muted-foreground">
                      Era {roleLabel(person.member.role)} · saiu em{" "}
                      {dateTime(person.member.left_at)}
                    </p>
                  )}
                </div>
                {person.can_manage && (
                  <div className="flex flex-wrap gap-2">
                    <button
                      type="button"
                      className={secondaryButton}
                      onClick={() => {
                        setMessage("");
                        setEditing(person);
                      }}
                    >
                      Editar Perfil
                    </button>
                    <button
                      type="button"
                      className={secondaryButton}
                      onClick={() => setHistory(person)}
                    >
                      Histórico
                    </button>
                    <button
                      type="button"
                      className={secondaryButton}
                      disabled={command.isPending}
                      onClick={() =>
                        act(
                          person.suspended_at
                            ? `Reativar a conta de ${person.name}?`
                            : `Suspender a conta de ${person.name}? O acesso acaba na hora.`,
                          `usuarios/${person.id}`,
                          "PUT",
                          { suspended: !person.suspended_at },
                        )
                      }
                    >
                      {person.suspended_at ? "Reativar" : "Suspender"}
                    </button>
                  </div>
                )}
              </div>
              {change && (change.open || change.status !== "active") && (
                <div className="space-y-3 rounded-xl border border-border p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span className="text-foreground">
                      {roleLabel(change.from_role)} → {roleLabel(change.to_role)}
                    </span>
                    <ChangeStatus change={change} />
                  </div>
                  <Facts items={changeFacts(change)} />
                  {person.can_manage && canResend && (
                    <div className="flex flex-wrap gap-2">
                      <button
                        type="button"
                        className={secondaryButton}
                        disabled={command.isPending}
                        onClick={() =>
                          act(
                            "Enviar um novo convite? O link anterior deixa de valer e a pessoa recomeça as etapas.",
                            `alteracoes-de-perfil/${change.id}/reenviar`,
                            "POST",
                          )
                        }
                      >
                        Reenviar convite
                      </button>
                      {change.open && (
                        <button
                          type="button"
                          className={secondaryButton}
                          disabled={command.isPending}
                          onClick={() =>
                            act(
                              "Cancelar esta solicitação?",
                              `alteracoes-de-perfil/${change.id}/cancelar`,
                              "POST",
                            )
                          }
                        >
                          Cancelar solicitação
                        </button>
                      )}
                    </div>
                  )}
                </div>
              )}
            </div>
          );
        }}
      </SearchList>
      {editing && (
        <EditProfile
          me={me}
          person={editing}
          onClose={() => setEditing(undefined)}
          onDone={(text) => {
            setEditing(undefined);
            setMessage(text);
          }}
        />
      )}
      {history && <History person={history} onClose={() => setHistory(undefined)} />}
    </>
  );
}

const dialogClass = "max-h-[90dvh] overflow-y-auto sm:max-w-xl";

function EditProfile({
  me,
  person,
  onClose,
  onDone,
}: {
  me: User;
  person: Person;
  onClose: () => void;
  onDone: (message: string) => void;
}) {
  const [kind, setKind] = useState(category(person.role));
  // Quem entra na equipe começa com a função de menor acesso.
  const [job, setJob] = useState(JOBS[person.role] ? person.role : "atendimento");
  const [confirming, setConfirming] = useState(false);
  const role = kind === "Cliente" ? "cliente" : kind === "Dono" ? "proprietario" : job;
  const save = useAction(
    () =>
      api<{ data: Change }>(`/admin/usuarios/${person.id}/perfil`, {
        method: "PUT",
        body: { role },
      }),
    ({ data }) =>
      onDone(
        data.open
          ? `Convite criado para ${person.name}. O novo perfil só vale quando a pessoa concluir as etapas.`
          : `${person.name} agora é ${roleLabel(role)}. As sessões abertas foram encerradas.`,
      ),
  );
  // A API confere de novo quem pode dar cada perfil.
  const kinds = ["Cliente", "Funcionário", ...(me.role === "master" ? ["Dono"] : [])];

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className={dialogClass}>
        <DialogTitle>Editar Perfil</DialogTitle>
        <DialogDescription>
          Os dados pessoais são alterados só pela própria pessoa.
        </DialogDescription>
        <Facts
          items={[
            ["Nome completo", person.name],
            ["E-mail", person.email],
            ["Telefone", person.phone],
            [
              "Status da conta",
              person.suspended_at
                ? "Suspensa"
                : person.email_verified
                  ? "Ativa"
                  : "E-mail não confirmado",
            ],
            ["Perfil atual", roleLabel(person.role)],
            ["Data de cadastro", dateTime(person.created_at)],
            ["Categoria do usuário", person.role === "cliente" ? "Cliente" : "Equipe"],
          ]}
        />
        {confirming ? (
          <div className="space-y-4">
            <Notice>
              Você está prestes a alterar o perfil deste usuário. Essa alteração poderá modificar
              suas permissões e áreas de acesso. Deseja continuar?
            </Notice>
            <p className="text-sm text-foreground">
              {roleLabel(person.role)} → <strong>{roleLabel(role)}</strong>
            </p>
            {save.error && <Notice tone="error">{save.error.message}</Notice>}
            <div className="flex flex-wrap gap-3">
              <button
                type="button"
                className={primaryButton}
                disabled={save.isPending}
                onClick={() => save.mutate(undefined)}
              >
                {save.isPending ? "Salvando…" : "Sim, continuar"}
              </button>
              <button
                type="button"
                className={secondaryButton}
                onClick={() => setConfirming(false)}
              >
                Voltar
              </button>
            </div>
          </div>
        ) : (
          <form
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              save.reset();
              setConfirming(true);
            }}
          >
            <Select label="Perfil" value={kind} onChange={(event) => setKind(event.target.value)}>
              {kinds.map((item) => (
                <option key={item}>{item}</option>
              ))}
            </Select>
            {kind === "Funcionário" && (
              <div>
                <Select label="Função" value={job} onChange={(event) => setJob(event.target.value)}>
                  {Object.entries(JOBS).map(([id, [label]]) => (
                    <option key={id} value={id}>
                      {label}
                    </option>
                  ))}
                </Select>
                <p className="mt-1.5 text-xs text-muted-foreground">Acesso a {JOBS[job]?.[1]}.</p>
              </div>
            )}
            <div className="flex flex-wrap gap-3">
              <button type="submit" className={primaryButton} disabled={role === person.role}>
                Salvar alterações
              </button>
              <button type="button" className={secondaryButton} onClick={onClose}>
                Cancelar
              </button>
            </div>
          </form>
        )}
      </DialogContent>
    </Dialog>
  );
}

function History({ person, onClose }: { person: Person; onClose: () => void }) {
  const { data, error } = useApi<{
    changes: (Change & { requester: string | null })[];
    events: {
      id: number;
      label: string;
      actor: string | null;
      user_id: number | null;
      ip: string;
      created_at: string;
    }[];
  }>(`/admin/usuarios/${person.id}/historico`);
  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className={dialogClass}>
        <DialogTitle>Histórico de {person.name}</DialogTitle>
        <DialogDescription>Mudanças de perfil e eventos de segurança.</DialogDescription>
        {error ? (
          <Notice tone="error">{error.message}</Notice>
        ) : !data ? (
          <p className="text-sm text-muted-foreground">Carregando…</p>
        ) : (
          <>
            {data.changes.length === 0 && (
              <p className="text-sm text-muted-foreground">Nenhuma mudança de perfil.</p>
            )}
            <ul className="space-y-3">
              {data.changes.map((change) => (
                <li key={change.id} className="space-y-3 rounded-xl border border-border p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span className="text-foreground">
                      {roleLabel(change.from_role)} → {roleLabel(change.to_role)}
                    </span>
                    <ChangeStatus change={change} />
                  </div>
                  <Facts
                    items={[["Pedida por", change.requester ?? "Servidor"], ...changeFacts(change)]}
                  />
                </li>
              ))}
            </ul>
            <ul className="divide-y divide-border text-sm">
              {data.events.map((event) => (
                <li key={event.id} className="flex flex-wrap justify-between gap-x-4 py-2">
                  <span className="text-foreground">{event.label}</span>
                  <span className="text-muted-foreground">
                    {event.user_id === null
                      ? "sistema"
                      : event.user_id === person.id
                        ? "a própria pessoa"
                        : (event.actor ?? `usuário ${event.user_id}`)}
                    {event.ip && ` · ${event.ip}`} · {dateTime(event.created_at)}
                  </span>
                </li>
              ))}
            </ul>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
