import { PagedList } from "@/components/market/PagedList";
import { dateTime, money } from "@/lib/api";
import { eventLabel, SearchList } from "./shared";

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
          <span className="text-foreground">{eventLabel(entry.action)}</span>
          <span className="text-muted-foreground">
            usuário {entry.user_id ?? "não identificado"} · {entry.ip} ·{" "}
            {dateTime(entry.created_at)}
          </span>
        </div>
      )}
    </PagedList>
  );
}
