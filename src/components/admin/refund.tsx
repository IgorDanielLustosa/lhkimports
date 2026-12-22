import { useState } from "react";
import {
  Field,
  fieldError,
  primaryButton,
  secondaryButton,
  TextArea,
} from "@/components/market/ui";
import { dateTime, money, moneyInput, parseMoney } from "@/lib/api";
import { cn } from "@/lib/utils";
import { Failure, useCommand } from "./shared";

export type RefundSummary = {
  id: string;
  status: string;
  amount_cents: number;
  confirmed_cents: number | null;
  reason: string | null;
  requester_name: string | null;
  error_message: string | null;
  created_at: string;
  confirmed_at: string | null;
};

/** Só "confirmado" quer dizer que o dinheiro voltou. */
const REFUND_STATUS: Record<string, [string, "ok" | "wait" | "bad"]> = {
  solicitado: ["Solicitado", "wait"],
  em_processamento: ["Em processamento", "wait"],
  aguardando_confirmacao: ["Aguardando confirmação do gateway", "wait"],
  falha: ["Falha na comunicação, ainda não devolvido", "bad"],
  confirmado: ["Confirmado, valor devolvido", "ok"],
  recusado: ["Recusado, valor não devolvido", "bad"],
};
export const refundStatuses = Object.entries(REFUND_STATUS).map(([id, [label]]) => ({ id, label }));
export const refundLabel = (status: string) => REFUND_STATUS[status]?.[0] ?? status;

export function RefundStatus({ value }: { value: string }) {
  const tone = REFUND_STATUS[value]?.[1] ?? "wait";
  return (
    <span
      className={cn(
        "inline-block rounded-full border px-2.5 py-1 text-xs font-medium",
        tone === "ok" && "border-success/40 text-success",
        tone === "wait" && "border-gold/40 text-gold",
        tone === "bad" && "border-destructive/40 text-destructive",
      )}
    >
      {refundLabel(value)}
    </span>
  );
}

type Paid = {
  status: string;
  amount_cents: number;
  refunded_cents: number;
  refunds: RefundSummary[];
};

export function OrderRefund({
  orderId,
  payment,
  canRefund,
}: {
  orderId: string;
  payment: Paid;
  canRefund: boolean;
}) {
  const [open, setOpen] = useState(false);
  const [amountError, setAmountError] = useState<string>();
  const command = useCommand();
  const remaining = payment.amount_cents - payment.refunded_cents;
  const busy = payment.refunds.some((item) => !["confirmado", "recusado"].includes(item.status));
  const available =
    canRefund &&
    !busy &&
    remaining > 0 &&
    ["aprovado", "reembolso_pendente"].includes(payment.status);
  if (!available && payment.refunds.length === 0) return null;

  return (
    <div className="border-t border-border pt-4">
      <Failure error={fieldError(command.error, "amount_cents") ? null : command.error} />
      {payment.refunds.length > 0 && (
        <>
          <p className="text-sm font-medium text-foreground">Estornos</p>
          <p className="mb-3 text-xs text-muted-foreground">
            Pago {money(payment.amount_cents)} · já devolvido {money(payment.refunded_cents)} ·
            restante {money(remaining)}
          </p>
          <ul className="space-y-3">
            {payment.refunds.map((item) => (
              <li key={item.id} className="text-sm">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                  <span className="text-foreground">
                    {money(item.confirmed_cents ?? item.amount_cents)}
                  </span>
                  <RefundStatus value={item.status} />
                  {item.status === "falha" && canRefund && (
                    <button
                      type="button"
                      className="text-sm text-gold underline"
                      disabled={command.isPending}
                      onClick={() =>
                        command.mutate({ path: `estornos/${item.id}/repetir`, method: "POST" })
                      }
                    >
                      Tentar de novo
                    </button>
                  )}
                </div>
                <p className="mt-1 text-xs text-muted-foreground">
                  {item.requester_name
                    ? `Pedido por ${item.requester_name} em ${dateTime(item.created_at)}`
                    : "Feito fora do sistema, direto no gateway"}
                  {item.confirmed_at && ` · confirmado em ${dateTime(item.confirmed_at)}`}
                  {item.reason && ` · ${item.reason}`}
                </p>
                {item.error_message && (
                  <p className="mt-1 text-xs text-destructive">{item.error_message}</p>
                )}
              </li>
            ))}
          </ul>
        </>
      )}
      {available && !open && (
        <button
          type="button"
          className={cn(secondaryButton, payment.refunds.length > 0 && "mt-4")}
          onClick={() => setOpen(true)}
        >
          Solicitar estorno
        </button>
      )}
      {available && open && (
        <form
          className="mt-4 max-w-xl space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const amount = parseMoney(String(form.get("amount")));
            if (amount === null || amount < 1 || amount > remaining) {
              setAmountError(`Informe um valor até ${money(remaining)}.`);
              return;
            }
            setAmountError(undefined);
            if (!window.confirm(`Pedir ao gateway a devolução de ${money(amount)} ao cliente?`))
              return;
            command.mutate(
              {
                path: `pedidos/${orderId}/reembolsar`,
                method: "POST",
                body: { amount_cents: amount, reason: form.get("reason") },
              },
              { onSuccess: () => setOpen(false) },
            );
          }}
        >
          <Field
            label="Valor a devolver (R$)"
            name="amount"
            inputMode="decimal"
            required
            defaultValue={moneyInput(remaining)}
            hint={`Pode ser parcial. Máximo: ${money(remaining)}.`}
            error={amountError ?? fieldError(command.error, "amount_cents")}
            className="max-w-xs"
          />
          <TextArea label="Motivo" name="reason" required minLength={5} maxLength={500} />
          <p className="text-xs text-muted-foreground">
            O pedido só muda para reembolsado quando o gateway confirmar a devolução.
          </p>
          <div className="flex flex-wrap gap-3">
            <button type="submit" className={primaryButton} disabled={command.isPending}>
              {command.isPending ? "Enviando…" : "Solicitar estorno"}
            </button>
            <button type="button" className={secondaryButton} onClick={() => setOpen(false)}>
              Voltar
            </button>
          </div>
        </form>
      )}
    </div>
  );
}
