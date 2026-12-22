import { money } from "@/lib/api";
import type { Cart } from "@/lib/market";

export function Totals({
  cart,
}: {
  cart: Pick<Cart, "items_cents" | "discount_cents" | "shipping_cents" | "total_cents">;
}) {
  const row = "flex justify-between text-muted-foreground";
  return (
    <dl className="space-y-2 text-sm">
      <div className={row}>
        <dt>Produtos</dt>
        <dd>{money(cart.items_cents)}</dd>
      </div>
      <div className={row}>
        <dt>Entrega</dt>
        <dd>
          {cart.shipping_cents === null
            ? "a calcular"
            : cart.shipping_cents === 0
              ? "grátis"
              : money(cart.shipping_cents)}
        </dd>
      </div>
      {cart.discount_cents > 0 && (
        <div className="flex justify-between text-emerald-300">
          <dt>Desconto</dt>
          <dd>-{money(cart.discount_cents)}</dd>
        </div>
      )}
      <div className="flex justify-between border-t border-border pt-3 text-lg font-semibold text-foreground">
        <dt>Total</dt>
        <dd>{money(cart.total_cents)}</dd>
      </div>
    </dl>
  );
}
