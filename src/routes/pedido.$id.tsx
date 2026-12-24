import { createFileRoute, Link } from "@tanstack/react-router";
import { AddressText } from "@/components/market/Addresses";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import { Totals } from "@/components/market/Totals";
import {
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Select,
  Status,
  statusLabel,
  TextArea,
} from "@/components/market/ui";
import { api, dateTime, money, orderNumber } from "@/lib/api";
import { useAction, useApi, type Order } from "@/lib/market";
import { cn } from "@/lib/utils";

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
        <PageTitle>Pedido {orderNumber(order.id)}</PageTitle>
        <Status value={order.status} />
      </div>
      {failure && (
        <div className="mb-5">
          <Notice tone="error">{failure.message}</Notice>
        </div>
      )}
      <Progress status={order.status} />
      <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[1fr_340px]">
        <div className="space-y-5">
          <Panel title="Produtos">
            <ul className="space-y-3 text-sm">
              {order.items.map((item) => (
                <li key={item.id}>
                  <div className="flex justify-between gap-4">
                    <span className="text-muted-foreground">
                      {item.quantity} × {item.product_name} ({item.variant_name})
                    </span>
                    <span className="whitespace-nowrap">
                      {money(item.unit_price_cents * item.quantity)}
                    </span>
                  </div>
                  {order.status === "entregue" && item.variant && (
                    <ReviewForm productId={item.variant.product_id} />
                  )}
                </li>
              ))}
            </ul>
            {order.tracking_code && (
              <p className="mt-4 text-sm text-muted-foreground">
                {order.carrier}: <span className="text-foreground">{order.tracking_code}</span>
              </p>
            )}
            {order.status === "enviado" && (
              <button
                type="button"
                className={`${secondaryButton} mt-4`}
                disabled={act.isPending}
                onClick={() =>
                  window.confirm("Confirma que recebeu os produtos?") && act.mutate("recebido")
                }
              >
                Recebi este pedido
              </button>
            )}
          </Panel>
          <Requests order={order} path={path} />
          {order.histories && (
            <Panel title="Histórico">
              <ol className="space-y-2 text-sm text-muted-foreground">
                {order.histories.map((event) => (
                  <li key={event.id} className="flex justify-between gap-4">
                    <span>{statusLabel(event.status)}</span>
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
            <p className="mb-3 text-sm text-foreground">
              {order.shipping_method}, até {order.shipping_days} dias
            </p>
            <AddressText address={order.shipping_address} />
          </Panel>
        </div>
      </div>
    </>
  );
}

const STEPS = [
  { label: "Pedido feito", from: ["aguardando_pagamento"] },
  { label: "Pago", from: ["pago"] },
  { label: "Em preparação", from: ["em_preparacao", "pronto_para_envio"] },
  { label: "Enviado", from: ["enviado"] },
  { label: "Entregue", from: ["entregue"] },
];

function Progress({ status }: { status: string }) {
  const current = STEPS.findIndex((step) => step.from.includes(status));
  if (current < 0) return null;
  return (
    <ol aria-label="Andamento do pedido" className="mb-8 grid grid-cols-5 gap-2">
      {STEPS.map((step, index) => (
        <li key={step.label} aria-current={index === current ? "step" : undefined}>
          <span
            className={cn(
              "block h-1.5 rounded-full",
              index <= current ? "bg-primary" : "bg-border",
            )}
          />
          <span
            className={cn(
              "mt-2 block text-xs leading-tight",
              index <= current ? "text-foreground" : "text-muted-foreground",
            )}
          >
            {step.label}
          </span>
        </li>
      ))}
    </ol>
  );
}

const REQUEST_TYPES: Record<string, string> = {
  cancelamento: "Cancelamento",
  troca: "Troca",
  devolucao: "Devolução",
};

function Requests({ order, path }: { order: Order; path: string }) {
  const send = useAction((body: unknown) => api(`${path}/solicitacoes`, { method: "POST", body }));
  const requests = order.requests ?? [];
  const types = ["pago", "em_preparacao", "pronto_para_envio"].includes(order.status)
    ? ["cancelamento"]
    : ["enviado", "entregue"].includes(order.status)
      ? ["devolucao", "troca"]
      : [];
  const open = types.length > 0 && !requests.some((item) => item.status === "solicitada");
  if (!open && requests.length === 0) return null;
  return (
    <Panel title="Cancelamento, troca ou devolução">
      {requests.length > 0 && (
        <ul className="mb-5 space-y-4 text-sm">
          {requests.map((item) => (
            <li key={item.id}>
              <div className="flex items-center justify-between gap-3">
                <span className="text-foreground">{REQUEST_TYPES[item.type]}</span>
                <Status value={item.status} />
              </div>
              <p className="mt-1 text-muted-foreground">{item.reason}</p>
              {item.answer && <p className="mt-1 text-foreground">Resposta: {item.answer}</p>}
            </li>
          ))}
        </ul>
      )}
      {open && (
        <details>
          <summary className="cursor-pointer text-sm text-muted-foreground hover:text-foreground">
            Fazer uma solicitação
          </summary>
          <form
            className="mt-4 space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              send.mutate(Object.fromEntries(new FormData(event.currentTarget)));
            }}
          >
            <Select label="O que você precisa" name="type">
              {types.map((type) => (
                <option key={type} value={type}>
                  {REQUEST_TYPES[type]}
                </option>
              ))}
            </Select>
            <TextArea label="Motivo" name="reason" required minLength={5} maxLength={1000} />
            {send.error && <Notice tone="error">{send.error.message}</Notice>}
            <button type="submit" className={secondaryButton} disabled={send.isPending}>
              Enviar solicitação
            </button>
          </form>
        </details>
      )}
    </Panel>
  );
}

function ReviewForm({ productId }: { productId: number }) {
  const send = useAction((body: unknown) =>
    api<{ message: string }>(`/avaliacoes/${productId}`, { method: "POST", body }),
  );
  if (send.data) return <p className="mt-2 text-sm text-success">{send.data.message}</p>;
  return (
    <details className="mt-1">
      <summary className="cursor-pointer text-gold">Avaliar produto</summary>
      <form
        className="mt-3 space-y-3"
        onSubmit={(event) => {
          event.preventDefault();
          send.mutate(Object.fromEntries(new FormData(event.currentTarget)));
        }}
      >
        <Select label="Nota" name="rating" defaultValue="5">
          {[5, 4, 3, 2, 1].map((n) => (
            <option key={n}>{n}</option>
          ))}
        </Select>
        <TextArea label="Comentário (opcional)" name="comment" maxLength={1000} />
        {send.error && <Notice tone="error">{send.error.message}</Notice>}
        <button type="submit" className={secondaryButton} disabled={send.isPending}>
          Enviar avaliação
        </button>
      </form>
    </details>
  );
}
