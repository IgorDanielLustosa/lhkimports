import { Link } from "@tanstack/react-router";
import { Star } from "lucide-react";
import { money } from "@/lib/api";
import type { ProductCard } from "@/lib/market";
import { cn } from "@/lib/utils";
import { CardAction } from "./AddToCart";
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
    <span className={cn("block font-semibold text-foreground", className)}>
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
    <ul className="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 xl:grid-cols-4">
      {products.map((product) => (
        <li
          key={product.slug}
          className="surface-panel relative flex flex-col overflow-hidden rounded-xl transition-colors hover:border-gold/60"
        >
          <Thumb
            src={product.image}
            className={cn(
              "aspect-square w-full rounded-none text-3xl",
              !product.in_stock && "opacity-45",
            )}
          />
          {!product.in_stock ? (
            <span className="absolute top-3 left-3 rounded-md bg-foreground px-2 py-1 text-xs text-background">
              Esgotado
            </span>
          ) : (
            product.regular_cents > product.price_cents && (
              <span className="absolute top-3 left-3 rounded-md bg-primary px-2 py-1 text-xs font-semibold text-primary-foreground">
                -{Math.round((1 - product.price_cents / product.regular_cents) * 100)}%
              </span>
            )
          )}
          <div className="flex flex-1 flex-col p-3 sm:p-4">
            {product.brand && (
              <span className="text-xs text-muted-foreground">{product.brand}</span>
            )}
            {/* O link cobre o cartão inteiro; o botão fica por cima. */}
            <Link
              to="/produto/$slug"
              params={{ slug: product.slug }}
              className="mt-0.5 text-sm text-foreground after:absolute after:inset-0 sm:text-base"
            >
              {product.name}
            </Link>
            {product.rating !== null && (
              <span className="mt-1.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                <Stars value={product.rating} /> ({product.reviews})
              </span>
            )}
            <Price
              price={product.price_cents}
              regular={product.regular_cents}
              className="mt-auto pt-3 pb-3 text-lg"
            />
            <CardAction product={product} />
          </div>
        </li>
      ))}
    </ul>
  );
}
