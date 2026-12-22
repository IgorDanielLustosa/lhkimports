import { useState } from "react";
import { AddressText } from "@/components/market/Addresses";
import { PagedList } from "@/components/market/PagedList";
import {
  Field,
  secondaryButton,
  primaryButton,
  Select,
  Status,
  statusLabel,
} from "@/components/market/ui";
import { dateTime, money, orderNumber } from "@/lib/api";
import type { Address, Order, OrderRequest } from "@/lib/market";
import { Failure, useCommand } from "./shared";

type AdminOrder = Omit<Order, "shipping_address"> & {
  shipping_address?: Address;
  user: { name: string; email: string };
  payment: { status: string } | null;
};
const FILTERS = [
  "aguardando_pagamento",
  "pago",
  "em_preparacao",
  "pronto_para_envio",
  "enviado",
  "entregue",
  "cancelado",
  "reembolsado",
];
const TO_SHIP = ["pago", "em_preparacao", "pronto_para_envio"];

export function Orders({ canOperate, canRefund }: { canOperate: boolean; canRefund: boolean }) {
  const [status, setStatus] = useState("");
  const command = useCommand();
  return (
    <>
      <Select
        label="Situação"
        value={status}
        onChange={(event) => setStatus(event.target.value)}
        className="mb-5 max-w-xs"
      >
        <option value="">Todas</option>
        {FILTERS.map((item) => (
          <option key={item} value={item}>
            {statusLabel(item)}
          </option>
        ))}
      </Select>
      <Failure error={command.error} />
      <PagedList<AdminOrder>
        key={status}
        path={`/admin/pedidos?status=${status}`}
        empty="Nenhum pedido aqui."
      >
        {(order) => {
          const move = (next: string, extra: object = {}) =>
            command.mutate({
              path: `pedidos/${order.id}/situacao`,
              method: "PUT",
              body: { status: next, ...extra },
            });
          return (
            <div className="space-y-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="text-foreground">{order.user.name}</p>
                  <p className="text-xs text-muted-foreground">
                    {orderNumber(order.id)} · {dateTime(order.created_at)}
                  </p>
                </div>
                <div className="flex items-center gap-3">
                  <span>{money(order.total_cents)}</span>
                  <Status value={order.status} />
                </div>
              </div>
              <div className="grid gap-4 text-sm sm:grid-cols-2">
                <ul className="space-y-1 text-muted-foreground">
                  {order.items.map((item) => (
                    <li key={item.id}>
                      {item.quantity} × {item.product_name} ({item.variant_name})
                    </li>
                  ))}
                </ul>
                {order.shipping_address && (
                  <div>
                    <p className="text-foreground">{order.shipping_method}</p>
                    <AddressText address={order.shipping_address} />
                    <p className="text-muted-foreground">{order.shipping_address.phone}</p>
                  </div>
                )}
              </div>
              {order.tracking_code && (
                <p className="text-sm text-muted-foreground">
                  {order.carrier}: {order.tracking_code}
                </p>
              )}
              <div className="flex flex-wrap items-end gap-3">
                {canOperate && order.status === "pago" && (
                  <button
                    type="button"
                    className={secondaryButton}
                    onClick={() => move("em_preparacao")}
                  >
                    Começar a preparar
                  </button>
                )}
                {canOperate && order.status === "em_preparacao" && (
                  <button
                    type="button"
                    className={secondaryButton}
                    onClick={() => move("pronto_para_envio")}
                  >
                    Pronto para envio
                  </button>
                )}
                {canOperate && TO_SHIP.includes(order.status) && (
                  <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                      event.preventDefault();
                      move("enviado", Object.fromEntries(new FormData(event.currentTarget)));
                    }}
                  >
                    <Field label="Transportadora" name="carrier" required className="w-44" />
                    <Field
                      label="Código de rastreio"
                      name="tracking_code"
                      required
                      className="w-44"
                    />
                    <button type="submit" className={primaryButton} disabled={command.isPending}>
                      Marcar como enviado
                    </button>
                  </form>
                )}
                {canOperate && order.status === "enviado" && (
                  <button
                    type="button"
                    className={secondaryButton}
                    onClick={() =>
                      window.confirm("Confirmar que este pedido foi entregue?") && move("entregue")
                    }
                  >
                    Marcar como entregue
                  </button>
                )}
                {canRefund &&
                  ["aprovado", "reembolso_pendente"].includes(order.payment?.status ?? "") && (
                    <button
                      type="button"
                      className={secondaryButton}
                      disabled={command.isPending}
                      onClick={() =>
                        window.confirm(
                          `Devolver ${money(order.total_cents)} ao cliente? Não é possível desfazer.`,
                        ) &&
                        command.mutate({ path: `pedidos/${order.id}/reembolsar`, method: "POST" })
                      }
                    >
                      Reembolsar
                    </button>
                  )}
              </div>
            </div>
          );
        }}
      </PagedList>
    </>
  );
}

type AdminRequest = OrderRequest & {
  order_id: string;
  user: { name: string; email: string };
  order: { status: string; total_cents: number };
};
const TYPES: Record<string, string> = {
  cancelamento: "Cancelamento",
  troca: "Troca",
  devolucao: "Devolução",
};

export function Requests() {
  const command = useCommand();
  return (
    <>
      <p className="mb-4 text-sm text-muted-foreground">
        A resposta vai por e-mail ao cliente. O reembolso é feito na aba Pedidos.
      </p>
      <Failure error={command.error} />
      <PagedList<AdminRequest> path="/admin/solicitacoes" empty="Nenhuma solicitação.">
        {(item) => (
          <div className="space-y-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-base text-foreground">
                {TYPES[item.type]}: {item.user.name}
              </p>
              <Status value={item.status} />
            </div>
            <p className="text-xs text-muted-foreground">
              Pedido {orderNumber(item.order_id)} · {money(item.order.total_cents)} ·{" "}
              {statusLabel(item.order.status)} · {dateTime(item.created_at)}
            </p>
            <p className="text-muted-foreground">{item.reason}</p>
            {item.answer && <p>Resposta: {item.answer}</p>}
            {["solicitada", "aprovada"].includes(item.status) && (
              <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(event) => {
                  event.preventDefault();
                  command.mutate({
                    path: `solicitacoes/${item.id}`,
                    method: "PUT",
                    body: Object.fromEntries(new FormData(event.currentTarget)),
                  });
                }}
              >
                <Field
                  label="Resposta ao cliente"
                  name="answer"
                  required
                  minLength={3}
                  maxLength={1000}
                  className="min-w-60 flex-1"
                />
                <Select label="Decisão" name="status" className="w-40">
                  {item.status === "solicitada" && <option value="aprovada">Aprovar</option>}
                  <option value="concluida">Concluir</option>
                  <option value="recusada">Recusar</option>
                </Select>
                <button type="submit" className={secondaryButton} disabled={command.isPending}>
                  Responder
                </button>
              </form>
            )}
          </div>
        )}
      </PagedList>
    </>
  );
}
