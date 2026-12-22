import { dateTime, money } from "@/lib/api";
import { SearchList } from "./shared";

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
