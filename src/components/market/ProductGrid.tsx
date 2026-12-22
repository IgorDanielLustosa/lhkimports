import { Link } from "@tanstack/react-router";
import { Star } from "lucide-react";
import { money } from "@/lib/api";
import type { ProductCard } from "@/lib/market";
import { cn } from "@/lib/utils";
import { Thumb } from "./ui";

export function Stars({ value }: { value: number }) {
  return (
    <span role="img" aria-label={`${value} de 5`} className="inline-flex gap-0.5 text-gold">
      {[1, 2, 3, 4, 5].map((n) => (
        <Star
          key={n}
          aria-hidden="true"
          className={cn("h-3.5 w-3.5", n <= Math.round(value) && "fill-current")}
        />
      ))}
    </span>
  );
}

/** Preço vigente e, quando há promoção, o preço normal riscado. */
export function Price({
  price,
  regular,
  className,
}: {
  price: number;
  regular: number;
  className?: string;
}) {
  return (
    <span className={cn("block font-semibold text-gold", className)}>
      {regular > price && (
        <span className="block text-sm font-normal text-muted-foreground">
          <span className="sr-only">De </span>
          <s>{money(regular)}</s>
        </span>
      )}
      {money(price)}
    </span>
  );
}

export function ProductGrid({ products }: { products: ProductCard[] }) {
  return (
    <ul className="grid grid-cols-2 gap-4 sm:gap-5 lg:grid-cols-4">
      {products.map((product) => (
        <li key={product.slug}>
          <Link
            to="/produto/$slug"
            params={{ slug: product.slug }}
            className="surface-panel relative flex h-full flex-col overflow-hidden rounded-2xl transition-colors hover:border-gold/50"
          >
            <Thumb
              src={product.image}
              className={cn(
                "aspect-square w-full rounded-none text-3xl",
                !product.in_stock && "opacity-45",
              )}
            />
            {!product.in_stock ? (
              <span className="absolute top-3 left-3 rounded-full border border-border bg-background/90 px-2.5 py-1 text-xs text-foreground">
                Esgotado
              </span>
            ) : (
              product.regular_cents > product.price_cents && (
                <span className="absolute top-3 left-3 rounded-full bg-gold px-2.5 py-1 text-xs font-semibold text-primary-foreground">
                  -{Math.round((1 - product.price_cents / product.regular_cents) * 100)}%
                </span>
              )
            )}
            <span className="flex flex-1 flex-col p-4">
              {product.brand && (
                <span className="text-xs text-muted-foreground">{product.brand}</span>
              )}
              <span className="mt-0.5 text-sm text-foreground sm:text-base">{product.name}</span>
              {product.rating !== null && (
                <span className="mt-1.5">
                  <Stars value={product.rating} />
                </span>
              )}
              <Price
                price={product.price_cents}
                regular={product.regular_cents}
                className="mt-auto pt-3 text-lg"
              />
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
