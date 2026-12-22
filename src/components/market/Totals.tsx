import { money } from "@/lib/api";
import type { Cart } from "@/lib/market";

export function Totals({
  cart,
}: {
  cart: Pick<Cart, "items_cents" | "shipping_cents" | "total_cents">;
}) {
  return (
    <dl className="space-y-2 text-sm">
      <div className="flex justify-between text-muted-foreground">
        <dt>Produtos</dt>
        <dd>{money(cart.items_cents)}</dd>
      </div>
      <div className="flex justify-between text-muted-foreground">
        <dt>Frete</dt>
        <dd>{money(cart.shipping_cents)}</dd>
      </div>
      <div className="flex justify-between border-t border-border pt-3 text-lg font-semibold text-foreground">
        <dt>Total</dt>
        <dd>{money(cart.total_cents)}</dd>
      </div>
    </dl>
  );
}
