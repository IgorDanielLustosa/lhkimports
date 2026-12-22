import { PagedList } from "@/components/market/PagedList";
import { secondaryButton } from "@/components/market/ui";
import { dateTime, money } from "@/lib/api";
import type { User } from "@/lib/market";
import { Failure, SearchList, useCommand } from "./shared";

export function Customers() {
  return (
    <SearchList<{
      id: number;
      name: string;
      email: string;
      created_at: string;
      suspended_at: string | null;
      paid_orders: number;
      spent_cents: number | null;
    }>
      path="/admin/clientes"
      label="Buscar por nome ou e-mail"
      empty="Nenhum cliente encontrado."
    >
      {(customer) => (
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p className="text-foreground">{customer.name}</p>
            <p className="text-xs text-muted-foreground">
              {customer.email} · desde {dateTime(customer.created_at)}
              {customer.suspended_at && " · suspenso"}
            </p>
          </div>
          <p className="text-sm">
            {customer.paid_orders} {customer.paid_orders === 1 ? "pedido" : "pedidos"} ·{" "}
            {money(Number(customer.spent_cents ?? 0))}
          </p>
        </div>
      )}
    </SearchList>
  );
}

const ROLES: Record<string, [label: string, can: string]> = {
  master: ["Master", "acesso total, e o único que escolhe os donos"],
  proprietario: ["Dono", "acesso total à loja, define os funcionários e os pagamentos"],
  admin: ["Administrador", "toda a loja, menos equipe e conta de pagamento"],
  gerente: ["Gerente", "pedidos, produtos, estoque, promoções, entregas, clientes e relatórios"],
  financeiro: ["Financeiro", "pedidos, reembolsos, custos e relatórios"],
  estoquista: ["Estoquista", "produtos, estoque e preparo dos pedidos"],
  atendimento: ["Atendimento", "pedidos, solicitações e clientes"],
  cliente: ["Cliente", "só compra na loja, sem acesso ao painel"],
};
const roleLabel = (role: string) => ROLES[role]?.[0] ?? role;

export function Team({ me }: { me: User }) {
  // A API confere de novo quem pode mudar o quê.
  const allowed = Object.keys(ROLES).filter(
    (role) => role !== "master" && (role !== "proprietario" || me.role === "master"),
  );
  const command = useCommand();
  const change = (id: number, body: unknown) =>
    command.mutate({ path: `usuarios/${id}`, method: "PUT", body });
  return (
    <>
      <p className="mb-4 max-w-2xl text-sm text-muted-foreground">
        Peça para a pessoa criar uma conta no site e confirmar o e-mail. Depois escolha o perfil
        dela aqui. Para abrir o painel, ela precisa ativar a verificação em duas etapas.
      </p>
      <details className="mb-6 max-w-2xl text-sm">
        <summary className="cursor-pointer text-gold">O que cada perfil pode fazer</summary>
        <ul className="mt-3 space-y-1.5 text-muted-foreground">
          {Object.entries(ROLES).map(([role, [label, can]]) => (
            <li key={role}>
              <strong className="text-foreground">{label}:</strong> {can}.
            </li>
          ))}
        </ul>
      </details>
      <Failure error={command.error} />
      <SearchList<{
        id: number;
        name: string;
        email: string;
        role: string;
        suspended_at: string | null;
        mfa_confirmed_at: string | null;
      }>
        path="/admin/usuarios"
        label="Buscar por nome ou e-mail"
        empty="Ninguém encontrado."
      >
        {(person) => (
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <p className="text-foreground">{person.name}</p>
              <p className="text-xs text-muted-foreground">
                {person.email}
                {person.mfa_confirmed_at && " · duas etapas ativa"}
                {person.suspended_at && " · suspenso"}
              </p>
            </div>
            {person.id === me.id || !allowed.includes(person.role) ? (
              <span className="text-sm text-muted-foreground">
                {person.id === me.id ? `Você · ${roleLabel(person.role)}` : roleLabel(person.role)}
              </span>
            ) : (
              <div className="flex items-center gap-2">
                <select
                  aria-label={`Perfil de ${person.name}`}
                  value={person.role}
                  disabled={command.isPending}
                  onChange={(event) =>
                    window.confirm(
                      `Mudar o perfil de ${person.name} para ${roleLabel(event.target.value)}?`,
                    ) && change(person.id, { role: event.target.value })
                  }
                  className="rounded-lg border border-input bg-card px-3 py-2 text-sm"
                >
                  {allowed.map((role) => (
                    <option key={role} value={role}>
                      {roleLabel(role)}
                    </option>
                  ))}
                </select>
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() =>
                    window.confirm(
                      person.suspended_at ? "Reativar esta conta?" : "Suspender esta conta?",
                    ) && change(person.id, { suspended: !person.suspended_at })
                  }
                >
                  {person.suspended_at ? "Reativar" : "Suspender"}
                </button>
              </div>
            )}
          </div>
        )}
      </SearchList>
    </>
  );
}

export function Audit() {
  return (
    <PagedList<{
      id: number;
      action: string;
      user_id: number | null;
      ip: string | null;
      created_at: string;
    }>
      path="/admin/auditoria"
      empty="Nenhum registro."
    >
      {(entry) => (
        <div className="flex flex-wrap justify-between gap-2 text-sm">
          <span className="font-mono text-foreground">{entry.action}</span>
          <span className="text-muted-foreground">
            usuário {entry.user_id ?? "não identificado"} · {entry.ip} ·{" "}
            {dateTime(entry.created_at)}
          </span>
        </div>
      )}
    </PagedList>
  );
}
