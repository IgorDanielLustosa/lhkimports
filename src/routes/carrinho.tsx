import { createFileRoute, Link } from "@tanstack/react-router";
import { Minus, Plus, Trash2 } from "lucide-react";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import { Notice, Panel, primaryButton, Thumb } from "@/components/market/ui";
import { Totals } from "@/components/market/Totals";
import { VerifyEmail } from "@/components/market/VerifyEmail";
import { api, money } from "@/lib/api";
import { useAction, useCart } from "@/lib/market";

export const Route = createFileRoute("/carrinho")({
  head: () => ({
    meta: [{ title: "Carrinho | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: () => (
    <Shell>
      <PageTitle>Carrinho</PageTitle>
      <RequireUser>
        {(user) => (user.email_verified ? <CartView /> : <VerifyEmail email={user.email} />)}
      </RequireUser>
    </Shell>
  ),
});

function CartView() {
  const { data: cart, error } = useCart();
  const update = useAction((body: { variant_id: number; quantity: number }) =>
    api("/carrinho", { method: "PUT", body }),
  );
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!cart) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  if (cart.items.length === 0)
    return (
      <div className="py-12 text-center">
        <p className="mb-6 text-muted-foreground">Seu carrinho está vazio.</p>
        <Link to="/" className={primaryButton}>
          Ver produtos
        </Link>
      </div>
    );

  const round =
    "inline-flex h-10 w-10 items-center justify-center rounded-full border border-border transition-colors hover:border-gold/60 disabled:opacity-40";
  return (
    <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[1fr_340px]">
      <div className="space-y-5">
        {update.error && <Notice tone="error">{update.error.message}</Notice>}
        <Panel>
          <ul className="divide-y divide-border">
            {cart.items.map((item) => (
              <li key={item.id} className="flex flex-wrap gap-4 py-4 first:pt-0 sm:flex-nowrap">
                <Thumb src={item.image} className="h-20 w-20 shrink-0" />
                <div className="min-w-0 flex-1">
                  <Link
                    to="/produto/$slug"
                    params={{ slug: item.slug }}
                    className="text-foreground hover:text-gold"
                  >
                    {item.product}
                  </Link>
                  <p className="text-xs text-muted-foreground">{item.variant}</p>
                  {!item.available && (
                    <p className="mt-1 text-xs text-destructive">
                      {item.stock > 0
                        ? `Só há ${item.stock} em estoque. Diminua a quantidade.`
                        : "Indisponível. Remova para continuar."}
                    </p>
                  )}
                  <div className="mt-3 flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      aria-label={`Diminuir ${item.product}`}
                      disabled={update.isPending || item.quantity <= 1}
                      onClick={() =>
                        update.mutate({
                          variant_id: item.variant_id,
                          quantity: item.quantity - 1,
                        })
                      }
                      className={round}
                    >
                      <Minus className="h-4 w-4" />
                    </button>
                    <span className="w-6 text-center text-sm tabular-nums">{item.quantity}</span>
                    <button
                      type="button"
                      aria-label={`Aumentar ${item.product}`}
                      disabled={update.isPending || item.quantity >= item.stock}
                      onClick={() =>
                        update.mutate({
                          variant_id: item.variant_id,
                          quantity: item.quantity + 1,
                        })
                      }
                      className={round}
                    >
                      <Plus className="h-4 w-4" />
                    </button>
                    <button
                      type="button"
                      aria-label={`Remover ${item.product}`}
                      disabled={update.isPending}
                      onClick={() => update.mutate({ variant_id: item.variant_id, quantity: 0 })}
                      className="ml-1 p-2.5 text-muted-foreground hover:text-destructive"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  </div>
                </div>
                <span className="w-full text-right text-sm whitespace-nowrap text-foreground sm:w-auto">
                  {money(item.price_cents * item.quantity)}
                </span>
              </li>
            ))}
          </ul>
        </Panel>
      </div>
      <Panel title="Resumo" className="lg:sticky lg:top-28">
        <Totals cart={cart} />
        {cart.available ? (
          <Link to="/checkout" className={`${primaryButton} mt-5 w-full`}>
            Continuar
          </Link>
        ) : (
          <p className="mt-5 text-sm text-destructive">
            Ajuste os itens indisponíveis para continuar.
          </p>
        )}
      </Panel>
    </div>
  );
}
