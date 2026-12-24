import { useState } from "react";
import { Field, Notice, Panel, secondaryButton } from "@/components/market/ui";
import { download, money } from "@/lib/api";
import { useAction, useApi } from "@/lib/market";
import { Failure } from "./shared";

export function Pending({ onOpen }: { onOpen: (tab: string) => void }) {
  const { data, error } = useApi<{ data: Record<string, number> }>("/admin/pendencias");
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  return (
    <ul className="grid grid-cols-2 gap-4 lg:grid-cols-3">
      {(
        [
          ["to_prepare", "Pedidos para preparar", "pedidos"],
          ["to_ship", "Pedidos para enviar", "pedidos"],
          ["requests", "Solicitações abertas", "solicitacoes"],
          ["refunds", "Valores a devolver", "pedidos"],
          ["reviews", "Avaliações a analisar", "avaliacoes"],
          ["low_stock", "Estoque no mínimo", "estoque"],
        ] as const
      ).map(([key, label, tab]) => (
        <li key={key}>
          <button
            type="button"
            onClick={() => onOpen(tab)}
            className="surface-panel h-full w-full rounded-2xl p-5 text-left transition-colors hover:border-gold/50 sm:p-6"
          >
            <span className="block text-2xl font-semibold text-foreground">
              {data.data[key] ?? 0}
            </span>
            <span className="mt-1 block text-sm text-muted-foreground">{label}</span>
          </button>
        </li>
      ))}
    </ul>
  );
}

type Row = { name: string; total_cents: number; quantity: number };
type ReportData = Record<
  | "sales_cents"
  | "orders"
  | "average_cents"
  | "discount_cents"
  | "shipping_cents"
  | "refunded_cents"
  | "pending_cents"
  | "cost_cents"
  | "items_without_cost"
  | "new_customers"
  | "returning_customers",
  number
> & { top_products: Row[]; categories: Row[] };

const day = (offset: number) =>
  new Date(Date.now() + offset * 86_400_000).toLocaleDateString("en-CA", {
    timeZone: "America/Sao_Paulo",
  });

export function Reports() {
  const [period, setPeriod] = useState({ de: day(-29), ate: day(0) });
  const query = new URLSearchParams(period).toString();
  const { data, error } = useApi<{ data: ReportData }>(`/admin/relatorio?${query}`);
  const save = useAction((type: string) =>
    download(`/admin/exportar/${type}?${query}`, `${type}-${period.de}.csv`),
  );
  const report = data?.data;
  // Margem dos produtos: sem impostos, taxas de pagamento ou frete pago à transportadora.
  const margin = report && report.sales_cents - report.shipping_cents - report.cost_cents;
  return (
    <>
      <form
        className="mb-6 flex flex-wrap items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          const form = new FormData(event.currentTarget);
          setPeriod({ de: String(form.get("de")), ate: String(form.get("ate")) });
        }}
      >
        <Field label="De" name="de" type="date" defaultValue={period.de} required />
        <Field label="Até" name="ate" type="date" defaultValue={period.ate} required />
        <button type="submit" className={secondaryButton}>
          Ver período
        </button>
        <button type="button" className={secondaryButton} onClick={() => save.mutate("pedidos")}>
          Baixar pedidos (CSV)
        </button>
        <button type="button" className={secondaryButton} onClick={() => save.mutate("estoque")}>
          Baixar estoque (CSV)
        </button>
      </form>
      <Failure error={save.error ?? error} />
      {report && margin !== undefined && (
        <div className="space-y-5">
          <dl className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {[
              ["Vendas pagas", money(report.sales_cents)],
              ["Pedidos pagos", report.orders],
              ["Valor médio", money(report.average_cents)],
              ["Margem dos produtos", money(margin)],
              ["Descontos", money(report.discount_cents)],
              ["Reembolsado", money(report.refunded_cents)],
              ["Aguardando pagamento agora", money(report.pending_cents)],
              [
                "Clientes novos / que voltaram",
                `${report.new_customers} / ${report.returning_customers}`,
              ],
            ].map(([label, value]) => (
              <Panel key={label}>
                <dt className="text-sm text-muted-foreground">{label}</dt>
                <dd className="mt-1 text-xl font-semibold text-foreground">{value}</dd>
              </Panel>
            ))}
          </dl>
          <p className="text-xs text-muted-foreground">
            A margem é a venda dos produtos menos o custo cadastrado. Não desconta impostos, taxas
            de pagamento nem o frete pago à transportadora.
            {report.items_without_cost > 0 &&
              ` ${report.items_without_cost} unidades vendidas estavam sem custo cadastrado, então a margem real é menor.`}
          </p>
          <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <Ranking title="Produtos mais vendidos" rows={report.top_products} />
            <Ranking title="Vendas por categoria" rows={report.categories} />
          </div>
        </div>
      )}
    </>
  );
}

function Ranking({ title, rows }: { title: string; rows: Row[] }) {
  return (
    <Panel title={title}>
      {rows.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nenhuma venda no período.</p>
      ) : (
        <table className="w-full text-sm">
          <thead className="text-left text-xs text-muted-foreground">
            <tr>
              <th className="pb-2 font-normal">Nome</th>
              <th className="pb-2 text-right font-normal">Unidades</th>
              <th className="pb-2 text-right font-normal">Vendas</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {rows.map((row) => (
              <tr key={row.name}>
                <td className="py-2.5 text-foreground">{row.name}</td>
                <td className="text-right tabular-nums">{row.quantity}</td>
                <td className="text-right tabular-nums">{money(Number(row.total_cents))}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Panel>
  );
}
