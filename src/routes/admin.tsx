import { createFileRoute, Link } from "@tanstack/react-router";
import { useState } from "react";
import { PagedList } from "@/components/market/PagedList";
import type { SellerProduct } from "@/components/market/ProductForm";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import {
  Field,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Status,
  Tabs,
  Thumb,
} from "@/components/market/ui";
import { api, dateTime, money } from "@/lib/api";
import { useAction, useApi, type Category, type SellerOrder, type User } from "@/lib/market";

const TABS = [
  { id: "resumo", label: "Resumo", permission: "pedidos.ver" },
  { id: "pedidos", label: "Pedidos", permission: "pedidos.ver" },
  { id: "lojas", label: "Lojas", permission: "lojas.gerir" },
  { id: "produtos", label: "Produtos", permission: "produtos.moderar" },
  { id: "categorias", label: "Categorias", permission: "categorias.gerir" },
  { id: "repasses", label: "Repasses", permission: "repasses.gerir" },
  { id: "usuarios", label: "Usuários", permission: "usuarios.gerir" },
  { id: "auditoria", label: "Auditoria", permission: "auditoria.ver" },
];

export const Route = createFileRoute("/admin")({
  head: () => ({
    meta: [{ title: "Painel | LHK Imports" }, { name: "robots", content: "noindex, nofollow" }],
  }),
  component: () => (
    <Shell>
      <PageTitle>Painel</PageTitle>
      <RequireUser>
        {(user) =>
          user.permissions.length === 0 ? (
            <Notice tone="error">Você não tem acesso a esta área.</Notice>
          ) : !user.mfa ? (
            <Notice>
              Para abrir o painel, ative a{" "}
              <Link to="/conta" search={{ aba: "seguranca" }} className="underline">
                verificação em duas etapas
              </Link>
              .
            </Notice>
          ) : (
            <AdminPanel user={user} />
          )
        }
      </RequireUser>
    </Shell>
  ),
});

function AdminPanel({ user }: { user: User }) {
  const [tab, setTab] = useState("resumo");
  const can = (permission: string) => user.permissions.includes(permission);
  return (
    <>
      <Tabs items={TABS.filter((t) => can(t.permission))} current={tab} onChange={setTab} />
      {tab === "resumo" && <Summary />}
      {tab === "pedidos" && <Orders canRefund={can("pedidos.reembolsar")} />}
      {tab === "lojas" && <Stores canCommission={can("comissoes.gerir")} />}
      {tab === "produtos" && <Products />}
      {tab === "categorias" && <Categories />}
      {tab === "repasses" && <Payouts />}
      {tab === "usuarios" && <Users me={user.id} />}
      {tab === "auditoria" && <Audit />}
    </>
  );
}

function useCommand() {
  return useAction((input: { path: string; method: "PUT" | "POST"; body?: unknown }) =>
    api(`/admin/${input.path}`, { method: input.method, body: input.body }),
  );
}

function Failure({ action }: { action: ReturnType<typeof useCommand> }) {
  return action.error ? (
    <div className="mb-4">
      <Notice tone="error">{action.error.message}</Notice>
    </div>
  ) : null;
}

function Summary() {
  const { data, error } = useApi<{ data: Record<string, number> }>("/admin/resumo");
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const value = (key: string) => data.data[key] ?? 0;
  return (
    <dl className="grid grid-cols-2 gap-4 lg:grid-cols-3">
      {[
        ["Vendas pagas", money(value("sales_cents"))],
        ["Comissões", money(value("commission_cents"))],
        ["Pedidos pagos", value("paid_orders")],
        ["Lojas em análise", value("pending_stores")],
        ["Repasses pedidos", value("pending_payouts")],
        ["Produtos à venda", value("active_products")],
      ].map(([label, number]) => (
        <Panel key={label}>
          <dt className="text-sm text-muted-foreground">{label}</dt>
          <dd className="mt-1 text-2xl font-semibold text-foreground">{number}</dd>
        </Panel>
      ))}
    </dl>
  );
}

type AdminOrder = {
  id: string;
  status: string;
  total_cents: number;
  created_at: string;
  user: { name: string; email: string };
  seller_orders: SellerOrder[];
  payment: { status: string } | null;
};

function Orders({ canRefund }: { canRefund: boolean }) {
  const command = useCommand();
  return (
    <>
      <Failure action={command} />
      <PagedList<AdminOrder> path="/admin/pedidos" empty="Nenhum pedido ainda.">
        {(order) => (
          <div>
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p className="text-foreground">{order.user.name}</p>
                <p className="text-xs text-muted-foreground">
                  {order.id} · {dateTime(order.created_at)}
                </p>
              </div>
              <div className="flex items-center gap-3">
                <span>{money(order.total_cents)}</span>
                <Status value={order.status} />
              </div>
            </div>
            <ul className="mt-4 space-y-2 text-sm">
              {order.seller_orders.map((part) => (
                <li key={part.id} className="flex flex-wrap items-center justify-between gap-2">
                  <span className="text-muted-foreground">
                    {part.store?.name} {part.tracking_code && `· ${part.tracking_code}`}
                  </span>
                  <span className="flex items-center gap-2">
                    <Status value={part.status} />
                    {part.status === "enviado" && (
                      <button
                        type="button"
                        className={secondaryButton}
                        onClick={() =>
                          window.confirm("Confirmar que este pedido foi entregue?") &&
                          command.mutate({ path: `entregas/${part.id}/confirmar`, method: "POST" })
                        }
                      >
                        Confirmar entrega
                      </button>
                    )}
                  </span>
                </li>
              ))}
            </ul>
            {canRefund &&
              (order.status === "pago" || order.payment?.status === "reembolso_pendente") && (
                <button
                  type="button"
                  className={`${secondaryButton} mt-4`}
                  disabled={command.isPending}
                  onClick={() =>
                    window.confirm(
                      `Devolver ${money(order.total_cents)} ao cliente? Não é possível desfazer.`,
                    ) && command.mutate({ path: `pedidos/${order.id}/reembolsar`, method: "POST" })
                  }
                >
                  Reembolsar
                </button>
              )}
          </div>
        )}
      </PagedList>
    </>
  );
}

type AdminStore = {
  id: number;
  name: string;
  status: string;
  commission_bps: number;
  user: { name: string; email: string };
};

function Stores({ canCommission }: { canCommission: boolean }) {
  const command = useCommand();
  const setStatus = (store: AdminStore, status: string) =>
    command.mutate({ path: `lojas/${store.id}`, method: "PUT", body: { status } });
  return (
    <>
      <Failure action={command} />
      <PagedList<AdminStore> path="/admin/lojas" empty="Nenhuma loja ainda.">
        {(store) => (
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <p className="text-foreground">{store.name}</p>
              <p className="text-xs text-muted-foreground">
                {store.user.name} · {store.user.email} · comissão{" "}
                {(store.commission_bps / 100).toLocaleString("pt-BR")}%
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Status value={store.status} />
              {store.status !== "aprovada" && (
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() => setStatus(store, "aprovada")}
                >
                  Aprovar
                </button>
              )}
              {store.status === "pendente" && (
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() => setStatus(store, "recusada")}
                >
                  Recusar
                </button>
              )}
              {store.status === "aprovada" && (
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() =>
                    window.confirm(`Suspender ${store.name}? Os produtos saem da loja.`) &&
                    setStatus(store, "suspensa")
                  }
                >
                  Suspender
                </button>
              )}
              {canCommission && (
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() => {
                    const text = window.prompt(
                      "Nova comissão em % (vale para os próximos pedidos)",
                      String(store.commission_bps / 100).replace(".", ","),
                    );
                    const percent = Number(text?.replace(",", "."));
                    if (text && Number.isFinite(percent))
                      command.mutate({
                        path: `lojas/${store.id}/comissao`,
                        method: "PUT",
                        body: { commission_bps: Math.round(percent * 100) },
                      });
                  }}
                >
                  Comissão
                </button>
              )}
            </div>
          </div>
        )}
      </PagedList>
    </>
  );
}

function Products() {
  const command = useCommand();
  return (
    <>
      <Failure action={command} />
      <PagedList<SellerProduct & { store: { name: string } }>
        path="/admin/produtos"
        empty="Nenhum produto ainda."
      >
        {(product) => (
          <div className="flex flex-wrap items-center gap-4">
            <Thumb src={product.images[0]?.url} className="h-14 w-14 shrink-0" />
            <div className="min-w-0 flex-1">
              <p className="text-foreground">{product.name}</p>
              <p className="text-xs text-muted-foreground">{product.store.name}</p>
            </div>
            <Status value={product.status} />
            <button
              type="button"
              className={secondaryButton}
              onClick={() =>
                command.mutate({
                  path: `produtos/${product.id}`,
                  method: "PUT",
                  body: { blocked: product.status !== "bloqueado" },
                })
              }
            >
              {product.status === "bloqueado" ? "Desbloquear" : "Bloquear"}
            </button>
          </div>
        )}
      </PagedList>
    </>
  );
}

function Categories() {
  const command = useCommand();
  const { data } = useApi<{ data: Category[] }>("/catalogo/categorias");
  return (
    <Panel className="max-w-xl">
      <ul className="mb-5 flex flex-wrap gap-2 text-sm">
        {data?.data.map((category) => (
          <li key={category.id} className="rounded-full border border-border px-3 py-1.5">
            {category.name}
          </li>
        ))}
      </ul>
      <Failure action={command} />
      <form
        className="flex items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          command.mutate(
            {
              path: "categorias",
              method: "POST",
              body: Object.fromEntries(new FormData(form)),
            },
            { onSuccess: () => form.reset() },
          );
        }}
      >
        <Field label="Nova categoria" name="name" required className="flex-1" />
        <button type="submit" className={primaryButton} disabled={command.isPending}>
          Criar
        </button>
      </form>
    </Panel>
  );
}

type AdminPayout = {
  id: number;
  amount_cents: number;
  status: string;
  reference: string | null;
  created_at: string;
  store: { name: string };
};

function Payouts() {
  const command = useCommand();
  const settle = (id: number, body: unknown) =>
    command.mutate({ path: `repasses/${id}`, method: "PUT", body });
  return (
    <>
      <p className="mb-4 text-sm text-muted-foreground">
        Faça a transferência no banco e depois registre o comprovante aqui.
      </p>
      <Failure action={command} />
      <PagedList<AdminPayout> path="/admin/repasses" empty="Nenhum repasse solicitado.">
        {(payout) => (
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <p className="text-foreground">
                {payout.store.name}: {money(payout.amount_cents)}
              </p>
              <p className="text-xs text-muted-foreground">
                {dateTime(payout.created_at)} {payout.reference && `· ${payout.reference}`}
              </p>
            </div>
            <div className="flex items-center gap-2">
              <Status value={payout.status} />
              {payout.status === "solicitado" && (
                <>
                  <button
                    type="button"
                    className={secondaryButton}
                    onClick={() => {
                      const reference = window.prompt("Código do comprovante da transferência");
                      if (reference) settle(payout.id, { paid: true, reference });
                    }}
                  >
                    Registrar pagamento
                  </button>
                  <button
                    type="button"
                    className={secondaryButton}
                    onClick={() =>
                      window.confirm("Recusar? O valor volta para o saldo da loja.") &&
                      settle(payout.id, { paid: false })
                    }
                  >
                    Recusar
                  </button>
                </>
              )}
            </div>
          </div>
        )}
      </PagedList>
    </>
  );
}

type AdminUser = {
  id: number;
  name: string;
  email: string;
  role: string;
  suspended_at: string | null;
  mfa_confirmed_at: string | null;
};
const ROLES = ["cliente", "atendimento", "financeiro", "gerente", "admin"];

function Users({ me }: { me: number }) {
  const [search, setSearch] = useState("");
  const command = useCommand();
  const change = (id: number, body: unknown) =>
    command.mutate({ path: `usuarios/${id}`, method: "PUT", body });
  return (
    <>
      <form
        className="mb-5 flex max-w-xl items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(String(new FormData(event.currentTarget).get("busca") ?? ""));
        }}
      >
        <Field label="Buscar por nome ou e-mail" name="busca" className="flex-1" />
        <button type="submit" className={secondaryButton}>
          Buscar
        </button>
      </form>
      <Failure action={command} />
      <PagedList<AdminUser>
        key={search}
        path={`/admin/usuarios?busca=${encodeURIComponent(search)}`}
        empty="Nenhum usuário encontrado."
      >
        {(item) => (
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div>
              <p className="text-foreground">{item.name}</p>
              <p className="text-xs text-muted-foreground">
                {item.email}
                {item.mfa_confirmed_at && " · duas etapas ativa"}
              </p>
            </div>
            {item.id === me ? (
              <span className="text-sm text-muted-foreground">Você</span>
            ) : (
              <div className="flex items-center gap-2">
                <select
                  aria-label={`Perfil de ${item.name}`}
                  value={item.role}
                  disabled={command.isPending}
                  onChange={(event) =>
                    window.confirm(`Mudar o perfil de ${item.name}?`) &&
                    change(item.id, { role: event.target.value })
                  }
                  className="rounded-lg border border-input bg-card px-3 py-2 text-sm"
                >
                  {ROLES.map((role) => (
                    <option key={role}>{role}</option>
                  ))}
                </select>
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() =>
                    window.confirm(
                      item.suspended_at ? "Reativar esta conta?" : "Suspender esta conta?",
                    ) && change(item.id, { suspended: !item.suspended_at })
                  }
                >
                  {item.suspended_at ? "Reativar" : "Suspender"}
                </button>
              </div>
            )}
          </div>
        )}
      </PagedList>
    </>
  );
}

function Audit() {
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
