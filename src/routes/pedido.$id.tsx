import { createFileRoute, Link } from "@tanstack/react-router";
import { AddressText } from "@/components/market/Addresses";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import { Totals } from "@/components/market/Totals";
import {
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Status,
  statusLabel,
} from "@/components/market/ui";
import { api, dateTime, money } from "@/lib/api";
import { useAction, useApi, type Order } from "@/lib/market";

export const Route = createFileRoute("/pedido/$id")({
  head: () => ({
    meta: [{ title: "Pedido | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: Pedido,
});

function Pedido() {
  const { id } = Route.useParams();
  return (
    <Shell>
      <RequireUser>{() => <OrderView id={id} />}</RequireUser>
    </Shell>
  );
}

function OrderView({ id }: { id: string }) {
  const path = `/pedidos/${encodeURIComponent(id)}`;
  const { data, error } = useApi<{ data: Order }>(path);
  const pay = useAction(
    () => api<{ data: { payment_url: string } }>(`${path}/pagar`, { method: "POST" }),
    (result) => window.location.assign(result.data.payment_url),
  );
  const act = useAction((action: string) => api(`${path}/${action}`, { method: "POST" }));
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const order = data.data;
  const waiting = order.status === "aguardando_pagamento";
  const failure = pay.error ?? act.error;

  return (
    <>
      <Link
        to="/conta"
        search={{ aba: "pedidos" }}
        className="text-sm text-muted-foreground hover:text-foreground"
      >
        ← Meus pedidos
      </Link>
      <div className="mt-3 flex flex-wrap items-start justify-between gap-3">
        <PageTitle>Pedido de {dateTime(order.created_at)}</PageTitle>
        <Status value={order.status} />
      </div>
      {failure && (
        <div className="mb-5">
          <Notice tone="error">{failure.message}</Notice>
        </div>
      )}
      <div className="grid items-start gap-6 lg:grid-cols-[1fr_340px]">
        <div className="space-y-5">
          {order.seller_orders.map((part) => (
            <Panel key={part.id}>
              <div className="mb-4 flex items-center justify-between gap-3">
                <h2 className="text-lg font-semibold text-foreground">{part.store?.name}</h2>
                <Status value={part.status} />
              </div>
              <ul className="space-y-2 text-sm">
                {part.items.map((item) => (
                  <li key={item.id} className="flex justify-between gap-4">
                    <span className="text-muted-foreground">
                      {item.quantity} × {item.product_name} ({item.variant_name})
                    </span>
                    <span className="whitespace-nowrap">
                      {money(item.unit_price_cents * item.quantity)}
                    </span>
                  </li>
                ))}
              </ul>
              {part.tracking_code && (
                <p className="mt-4 text-sm text-muted-foreground">
                  {part.carrier}: <span className="text-foreground">{part.tracking_code}</span>
                </p>
              )}
              {part.status === "enviado" && (
                <button
                  type="button"
                  className={`${secondaryButton} mt-4`}
                  disabled={act.isPending}
                  onClick={() => {
                    if (window.confirm("Confirma que recebeu os produtos desta loja?"))
                      act.mutate(`entregas/${part.id}/confirmar`);
                  }}
                >
                  Recebi este pedido
                </button>
              )}
            </Panel>
          ))}
          {order.histories && (
            <Panel title="Histórico">
              <ol className="space-y-2 text-sm text-muted-foreground">
                {order.histories.map((event) => (
                  <li key={event.id} className="flex justify-between gap-4">
                    <span>
                      {statusLabel(event.status)}
                      {event.seller_order_id &&
                        ` (${order.seller_orders.find((p) => p.id === event.seller_order_id)?.store?.name})`}
                    </span>
                    <span>{dateTime(event.created_at)}</span>
                  </li>
                ))}
              </ol>
            </Panel>
          )}
        </div>
        <div className="space-y-5">
          <Panel title="Resumo">
            <Totals cart={order} />
            {waiting && (
              <div className="mt-5 space-y-3">
                <button
                  type="button"
                  className={`${primaryButton} w-full`}
                  disabled={pay.isPending}
                  onClick={() => pay.mutate(undefined)}
                >
                  Pagar agora
                </button>
                <button
                  type="button"
                  className={`${secondaryButton} w-full`}
                  disabled={act.isPending}
                  onClick={() => window.confirm("Cancelar este pedido?") && act.mutate("cancelar")}
                >
                  Cancelar pedido
                </button>
                <p className="text-xs text-muted-foreground">
                  Pague até {dateTime(order.expires_at)}. A confirmação pode levar alguns minutos.
                </p>
              </div>
            )}
          </Panel>
          <Panel title="Entrega">
            <AddressText address={order.shipping_address} />
          </Panel>
        </div>
      </div>
    </>
  );
}
