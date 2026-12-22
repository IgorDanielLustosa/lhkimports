import { createFileRoute } from "@tanstack/react-router";
import { useState } from "react";
import { AddressText } from "@/components/market/Addresses";
import { PagedList } from "@/components/market/PagedList";
import { ProductForm, type SellerProduct } from "@/components/market/ProductForm";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Status,
  Tabs,
  Thumb,
} from "@/components/market/ui";
import { VerifyEmail } from "@/components/market/VerifyEmail";
import { api, dateTime, money, moneyInput, parseMoney } from "@/lib/api";
import { useAction, useApi, type SellerOrder } from "@/lib/market";

type Store = {
  id: number;
  name: string;
  description: string | null;
  status: string;
  shipping_cents: number;
  shipping_days: number;
};
type Wallet = {
  available_cents: number;
  pending_cents: number;
  hold_days: number;
  commission_bps: number;
  entries: { id: number; type: string; amount_cents: number; created_at: string }[];
  payouts: { id: number; amount_cents: number; status: string; created_at: string }[];
};

const TABS = [
  { id: "produtos", label: "Produtos" },
  { id: "pedidos", label: "Pedidos" },
  { id: "saldo", label: "Saldo" },
  { id: "loja", label: "Dados da loja" },
];
const ENTRY: Record<string, string> = {
  venda: "Venda",
  comissao: "Comissão",
  repasse: "Repasse",
  estorno: "Estorno",
};

export const Route = createFileRoute("/vender")({
  head: () => ({
    meta: [
      { title: "Vender | LHK Imports" },
      { name: "description", content: "Abra sua loja na LHK Imports." },
    ],
  }),
  component: () => (
    <Shell>
      <RequireUser>
        {(user) =>
          !user.email_verified ? (
            <VerifyEmail />
          ) : !user.store ? (
            <Apply />
          ) : user.store.status === "aprovada" ? (
            <SellerPanel name={user.store.name} />
          ) : (
            <div className="max-w-xl space-y-4">
              <PageTitle>{user.store.name}</PageTitle>
              <Status value={user.store.status} />
              <p className="text-sm text-muted-foreground">
                {user.store.status === "pendente"
                  ? "Recebemos sua solicitação. Avisaremos por e-mail quando for avaliada."
                  : "Fale com o atendimento para entender a situação da loja."}
              </p>
            </div>
          )
        }
      </RequireUser>
    </Shell>
  ),
});

function StoreForm({ store, path }: { store?: Store; path: "POST" | "PUT" }) {
  const [problem, setProblem] = useState("");
  const save = useAction((body: unknown) => api("/loja", { method: path, body }));
  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        const { shipping, ...data } = Object.fromEntries(new FormData(event.currentTarget));
        const shipping_cents = parseMoney(String(shipping));
        setProblem(shipping_cents === null ? "Use o formato 19,90." : "");
        if (shipping_cents !== null) save.mutate({ ...data, shipping_cents });
      }}
    >
      <Field
        label="Nome da loja"
        name="name"
        defaultValue={store?.name}
        required
        error={fieldError(save.error, "name")}
      />
      {!store && (
        <Field
          label="CPF ou CNPJ"
          name="document"
          inputMode="numeric"
          required
          hint="Guardado com criptografia. Não aparece para os compradores."
          error={fieldError(save.error, "document")}
        />
      )}
      <Field
        label="Descrição (opcional)"
        name="description"
        defaultValue={store?.description ?? ""}
        error={fieldError(save.error, "description")}
      />
      <div className="grid gap-4 sm:grid-cols-2">
        <Field
          label="Frete por pedido (R$)"
          name="shipping"
          inputMode="decimal"
          defaultValue={store ? moneyInput(store.shipping_cents) : ""}
          placeholder="19,90"
          required
          error={problem || fieldError(save.error, "shipping_cents")}
        />
        <Field
          label="Prazo de entrega (dias)"
          name="shipping_days"
          type="number"
          min={1}
          max={90}
          defaultValue={store?.shipping_days}
          required
          error={fieldError(save.error, "shipping_days")}
        />
      </div>
      {save.error && Object.keys(save.error.errors).length === 0 && (
        <Notice tone="error">{save.error.message}</Notice>
      )}
      {save.isSuccess && <Notice>Dados salvos.</Notice>}
      <button type="submit" className={primaryButton} disabled={save.isPending}>
        {store ? "Salvar" : "Enviar para análise"}
      </button>
    </form>
  );
}

function Apply() {
  return (
    <div className="max-w-xl">
      <PageTitle>Abra sua loja</PageTitle>
      <p className="mb-6 text-sm text-muted-foreground">
        Envie os dados abaixo. Depois da aprovação, você cadastra produtos e recebe pedidos por
        aqui.
      </p>
      <Panel>
        <StoreForm path="POST" />
      </Panel>
    </div>
  );
}

function SellerPanel({ name }: { name: string }) {
  const [tab, setTab] = useState("produtos");
  const { data: store } = useApi<{ data: Store }>("/loja", tab === "loja");
  return (
    <>
      <PageTitle>{name}</PageTitle>
      <Tabs items={TABS} current={tab} onChange={setTab} />
      {tab === "produtos" && <Products />}
      {tab === "pedidos" && (
        <PagedList<SellerOrder> path="/loja/pedidos" empty="Nenhum pedido pago ainda.">
          {(order) => <SellerOrderCard order={order} />}
        </PagedList>
      )}
      {tab === "saldo" && <WalletView />}
      {tab === "loja" && store && (
        <Panel className="max-w-xl">
          <StoreForm store={store.data} path="PUT" />
        </Panel>
      )}
    </>
  );
}

function Products() {
  const [editing, setEditing] = useState<number | null | undefined>();
  if (editing !== undefined)
    return <ProductForm id={editing} onClose={() => setEditing(undefined)} />;
  return (
    <>
      <button type="button" className={`${primaryButton} mb-5`} onClick={() => setEditing(null)}>
        Novo produto
      </button>
      <PagedList<SellerProduct> path="/loja/produtos" empty="Você ainda não tem produtos.">
        {(product) => {
          const stock = product.variants.reduce((sum, variant) => sum + variant.stock, 0);
          return (
            <div className="flex items-center gap-4">
              <Thumb src={product.images[0]?.url} className="h-14 w-14 shrink-0" />
              <div className="min-w-0 flex-1">
                <p className="truncate text-foreground">{product.name}</p>
                <p className="text-xs text-muted-foreground">
                  {product.variants[0] && money(product.variants[0].price_cents)} ·{" "}
                  <span className={stock <= 2 ? "text-red-300" : ""}>{stock} em estoque</span>
                </p>
              </div>
              <span className="hidden sm:block">
                <Status value={product.status} />
              </span>
              <button
                type="button"
                className={secondaryButton}
                aria-label={`Editar ${product.name}`}
                onClick={() => setEditing(product.id)}
              >
                Editar
              </button>
            </div>
          );
        }}
      </PagedList>
    </>
  );
}

function SellerOrderCard({ order }: { order: SellerOrder }) {
  const ship = useAction((body: unknown) =>
    api(`/loja/pedidos/${order.id}/enviar`, { method: "POST", body }),
  );
  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <span className="text-sm text-muted-foreground">
          Pedido {order.id} · {dateTime(order.created_at)}
        </span>
        <Status value={order.status} />
      </div>
      <div className="mt-3 grid gap-4 sm:grid-cols-2">
        <div className="text-sm">
          {order.items.map((item) => (
            <p key={item.id} className="text-foreground">
              {item.quantity} × {item.product_name} ({item.variant_name})
            </p>
          ))}
          <p className="mt-2 text-muted-foreground">
            Você recebe {money(order.items_cents + order.shipping_cents - order.commission_cents)}{" "}
            (comissão de {money(order.commission_cents)})
          </p>
          {order.tracking_code && (
            <p className="mt-1 text-muted-foreground">
              {order.carrier}: {order.tracking_code}
            </p>
          )}
        </div>
        {order.shipping_address && <AddressText address={order.shipping_address} />}
      </div>
      {order.status === "pago" && (
        <form
          className="mt-4 grid items-end gap-3 border-t border-border pt-4 sm:grid-cols-[1fr_1fr_auto]"
          onSubmit={(event) => {
            event.preventDefault();
            ship.mutate(Object.fromEntries(new FormData(event.currentTarget)));
          }}
        >
          <Field label="Transportadora" name="carrier" required />
          <Field label="Código de rastreio" name="tracking_code" required />
          <button type="submit" className={primaryButton} disabled={ship.isPending}>
            Marcar como enviado
          </button>
          {ship.error && (
            <div className="sm:col-span-3">
              <Notice tone="error">{ship.error.message}</Notice>
            </div>
          )}
        </form>
      )}
    </div>
  );
}

function WalletView() {
  const { data, error } = useApi<{ data: Wallet }>("/loja/carteira");
  const payout = useAction((amount_cents: number) =>
    api("/loja/repasses", { method: "POST", body: { amount_cents } }),
  );
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const wallet = data.data;
  return (
    <div className="space-y-5">
      <div className="grid gap-5 sm:grid-cols-2">
        <Panel>
          <p className="text-sm text-muted-foreground">Disponível</p>
          <p className="mt-1 text-3xl font-semibold text-gold">{money(wallet.available_cents)}</p>
          <button
            type="button"
            className={`${primaryButton} mt-4`}
            disabled={wallet.available_cents < 100 || payout.isPending}
            onClick={() => payout.mutate(wallet.available_cents)}
          >
            Pedir repasse
          </button>
          {payout.error && (
            <div className="mt-3">
              <Notice tone="error">{payout.error.message}</Notice>
            </div>
          )}
        </Panel>
        <Panel>
          <p className="text-sm text-muted-foreground">A liberar</p>
          <p className="mt-1 text-3xl font-semibold text-foreground">
            {money(wallet.pending_cents)}
          </p>
          <p className="mt-4 text-sm text-muted-foreground">
            Liberado {wallet.hold_days} dias após a entrega. Sua comissão é de{" "}
            {(wallet.commission_bps / 100).toLocaleString("pt-BR")}% sobre os produtos.
          </p>
        </Panel>
      </div>
      <Panel title="Movimentações">
        {wallet.entries.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhuma movimentação ainda.</p>
        ) : (
          <ul className="divide-y divide-border text-sm">
            {wallet.entries.map((entry) => (
              <li key={entry.id} className="flex justify-between gap-4 py-2.5">
                <span className="text-muted-foreground">
                  {ENTRY[entry.type] ?? entry.type.replaceAll("_", " ")} ·{" "}
                  {dateTime(entry.created_at)}
                </span>
                <span className="whitespace-nowrap tabular-nums">{money(entry.amount_cents)}</span>
              </li>
            ))}
          </ul>
        )}
      </Panel>
      {wallet.payouts.length > 0 && (
        <Panel title="Repasses">
          <ul className="space-y-3 text-sm">
            {wallet.payouts.map((item) => (
              <li key={item.id} className="flex items-center justify-between gap-4">
                <span>
                  {money(item.amount_cents)}{" "}
                  <span className="text-muted-foreground">em {dateTime(item.created_at)}</span>
                </span>
                <Status value={item.status} />
              </li>
            ))}
          </ul>
        </Panel>
      )}
    </div>
  );
}
