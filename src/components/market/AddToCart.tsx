import { Link, useNavigate } from "@tanstack/react-router";
import { ShoppingCart } from "lucide-react";
import { api, type ApiError } from "@/lib/api";
import { useAction, useCart, useUser, type ProductCard } from "@/lib/market";
import { cn } from "@/lib/utils";
import { secondaryButton } from "./ui";

/** Inclui mais uma unidade no carrinho. Sem login, leva para a página de entrada. */
export function useAddToCart(variantId: number | null, onDone?: () => void) {
  const { data: user } = useUser();
  const { data: cart } = useCart();
  const navigate = useNavigate();
  const inCart = cart?.items.find((item) => item.variant_id === variantId)?.quantity ?? 0;
  const add = useAction(
    () =>
      api("/carrinho", { method: "PUT", body: { variant_id: variantId, quantity: inCart + 1 } }),
    onDone,
  );
  return {
    ...add,
    inCart,
    add: () => (user ? add.mutate(undefined) : void navigate({ to: "/entrar" })),
  };
}

export const cartError = (error: ApiError) =>
  error.status === 403
    ? "Confirme seu e-mail para comprar. O link foi enviado no cadastro."
    : error.message;

const cardButton = cn(secondaryButton, "relative z-10 w-full px-3 py-2");

/** Botão do cartão de produto: compra direta quando existe uma única opção. */
export function CardAction({ product }: { product: ProductCard }) {
  const { add, inCart, isPending, error } = useAddToCart(product.variant_id);
  if (!product.in_stock) return null;
  if (product.variant_id === null)
    return (
      <Link to="/produto/$slug" params={{ slug: product.slug }} className={cardButton}>
        Escolher opção
      </Link>
    );
  return (
    <>
      <button
        type="button"
        onClick={add}
        disabled={isPending}
        aria-label={`Adicionar ${product.name} ao carrinho`}
        className={cardButton}
      >
        <ShoppingCart className="h-4 w-4 text-gold" aria-hidden="true" />
        {inCart > 0 ? `No carrinho (${inCart})` : "Adicionar"}
      </button>
      {error && (
        <p role="alert" className="mt-2 text-xs text-destructive">
          {cartError(error)}
        </p>
      )}
    </>
  );
}
