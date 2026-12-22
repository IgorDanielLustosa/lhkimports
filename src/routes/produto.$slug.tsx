import { createFileRoute, Link, notFound, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { Shell } from "@/components/market/Shell";
import { Notice, primaryButton, Thumb } from "@/components/market/ui";
import { site } from "@/config/site";
import { api, ApiError, money } from "@/lib/api";
import { useAction, useCart, useUser, type ProductDetail } from "@/lib/market";
import { cn } from "@/lib/utils";

export const Route = createFileRoute("/produto/$slug")({
  loader: async ({ params }) => {
    try {
      const result = await api<{ data: ProductDetail }>(
        `/catalogo/produtos/${encodeURIComponent(params.slug)}`,
      );
      return result.data;
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) throw notFound();
      throw error;
    }
  },
  head: ({ loaderData, params }) => ({
    meta: loaderData
      ? [
          { title: `${loaderData.name} | LHK Imports` },
          { name: "description", content: loaderData.description.slice(0, 155) },
          { property: "og:title", content: loaderData.name },
          ...(loaderData.images[0]
            ? [{ property: "og:image", content: loaderData.images[0] }]
            : []),
        ]
      : [],
    links: [{ rel: "canonical", href: `${site.url}/produto/${params.slug}` }],
  }),
  component: Produto,
});

function Produto() {
  const product = Route.useLoaderData();
  const navigate = useNavigate();
  const { data: user } = useUser();
  const { data: cart } = useCart();
  const [variantId, setVariantId] = useState(
    (product.variants.find((variant) => variant.stock > 0) ?? product.variants[0])?.id,
  );
  const [image, setImage] = useState(0);
  const variant = product.variants.find((item) => item.id === variantId);
  const inCart =
    cart?.stores.flatMap((s) => s.items).find((i) => i.variant_id === variantId)?.quantity ?? 0;
  const add = useAction(
    () =>
      api("/carrinho", { method: "PUT", body: { variant_id: variantId, quantity: inCart + 1 } }),
    () => void navigate({ to: "/carrinho" }),
  );
  if (!variant) return null;
  const soldOut = variant.stock <= inCart;

  return (
    <Shell>
      <nav aria-label="Caminho" className="mb-6 text-sm text-muted-foreground">
        <Link to="/loja" className="hover:text-foreground">
          Loja
        </Link>
        {" / "}
        <Link
          to="/loja"
          search={{ categoria: product.category.slug }}
          className="hover:text-foreground"
        >
          {product.category.name}
        </Link>
      </nav>
      <div className="grid gap-8 lg:grid-cols-2 lg:gap-14">
        <div>
          {product.images[image] ? (
            <img
              src={product.images[image]}
              alt={product.name}
              className="aspect-square w-full rounded-2xl object-cover"
            />
          ) : (
            <Thumb src={null} className="aspect-square w-full text-6xl" />
          )}
          {product.images.length > 1 && (
            <div className="mt-3 flex gap-3 overflow-x-auto">
              {product.images.map((src, index) => (
                <button
                  key={src}
                  type="button"
                  aria-label={`Foto ${index + 1}`}
                  onClick={() => setImage(index)}
                >
                  <Thumb
                    src={src}
                    className={cn("h-16 w-16", index === image && "ring-2 ring-gold")}
                  />
                </button>
              ))}
            </div>
          )}
        </div>
        <div>
          {product.brand && <p className="text-sm text-gold">{product.brand}</p>}
          <h1 className="mt-1 font-display text-3xl text-foreground sm:text-4xl">{product.name}</h1>
          <p className="mt-2 text-sm text-muted-foreground">
            Vendido por{" "}
            <Link
              to="/loja"
              search={{ loja: product.store.slug }}
              className="text-foreground underline"
            >
              {product.store.name}
            </Link>
          </p>
          <p className="mt-6 text-3xl font-semibold text-gold">{money(variant.price_cents)}</p>
          {product.variants.length > 1 && (
            <fieldset className="mt-6">
              <legend className="mb-2 text-sm text-muted-foreground">Opção</legend>
              <div className="flex flex-wrap gap-2">
                {product.variants.map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    aria-pressed={item.id === variantId}
                    onClick={() => setVariantId(item.id)}
                    className={cn(
                      "rounded-full border px-4 py-2 text-sm",
                      item.id === variantId
                        ? "border-gold bg-accent text-foreground"
                        : "border-border text-muted-foreground",
                    )}
                  >
                    {item.name}
                  </button>
                ))}
              </div>
            </fieldset>
          )}
          <p className="mt-6 text-sm text-muted-foreground">
            {variant.stock === 0
              ? "Esgotado"
              : variant.stock <= 3
                ? `Últimas ${variant.stock} unidades`
                : "Em estoque"}
            {" · "}Frete {money(product.store.shipping_cents)}, até {product.store.shipping_days}{" "}
            dias
          </p>
          <button
            type="button"
            disabled={soldOut || add.isPending}
            onClick={() => (user ? add.mutate(undefined) : void navigate({ to: "/entrar" }))}
            className={`${primaryButton} mt-6 w-full sm:w-auto sm:px-10`}
          >
            {variant.stock === 0
              ? "Esgotado"
              : soldOut
                ? "Tudo já está no carrinho"
                : "Adicionar ao carrinho"}
          </button>
          {add.error && (
            <div className="mt-4">
              <Notice tone="error">
                {add.error.status === 403
                  ? "Confirme seu e-mail para comprar. O link foi enviado no cadastro."
                  : add.error.message}
              </Notice>
            </div>
          )}
          <h2 className="mt-10 text-lg font-semibold text-foreground">Descrição</h2>
          <p className="mt-3 text-sm leading-relaxed whitespace-pre-line text-muted-foreground">
            {product.description}
          </p>
        </div>
      </div>
    </Shell>
  );
}
