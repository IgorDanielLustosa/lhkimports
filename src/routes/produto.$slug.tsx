import { createFileRoute, Link, notFound, useNavigate } from "@tanstack/react-router";
import { Heart } from "lucide-react";
import { useState } from "react";
import { Shell } from "@/components/market/Shell";
import { Price, ProductGrid, Stars } from "@/components/market/ProductGrid";
import { Notice, primaryButton, secondaryButton, Thumb } from "@/components/market/ui";
import { site } from "@/config/site";
import { api, ApiError } from "@/lib/api";
import {
  useAction,
  useApi,
  useCart,
  useUser,
  type ProductCard,
  type ProductDetail,
} from "@/lib/market";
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
          {
            name: "description",
            content: (loaderData.summary ?? loaderData.description).slice(0, 155),
          },
          { property: "og:title", content: loaderData.name },
          ...(loaderData.images[0]
            ? [{ property: "og:image", content: loaderData.images[0] }]
            : []),
        ]
      : [],
    links: [{ rel: "canonical", href: `${site.url}/produto/${params.slug}` }],
    scripts: loaderData
      ? [{ type: "application/ld+json", children: productSchema(loaderData) }]
      : [],
  }),
  component: Produto,
});

/** Dados estruturados para buscadores. "<" é escapado para o texto não fechar a tag. */
function productSchema(product: ProductDetail): string {
  return JSON.stringify({
    "@context": "https://schema.org",
    "@type": "Product",
    name: product.name,
    description: product.summary ?? product.description,
    image: product.images,
    ...(product.brand && { brand: { "@type": "Brand", name: product.brand.name } }),
    ...(product.rating.count > 0 && {
      aggregateRating: {
        "@type": "AggregateRating",
        ratingValue: product.rating.average,
        reviewCount: product.rating.count,
      },
    }),
    offers: product.variants.map((variant) => ({
      "@type": "Offer",
      price: (variant.price_cents / 100).toFixed(2),
      priceCurrency: "BRL",
      availability: `https://schema.org/${variant.stock > 0 ? "InStock" : "OutOfStock"}`,
    })),
  }).replace(/</g, "\\u003c");
}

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
  const inCart = cart?.items.find((item) => item.variant_id === variantId)?.quantity ?? 0;
  const add = useAction(
    () =>
      api("/carrinho", { method: "PUT", body: { variant_id: variantId, quantity: inCart + 1 } }),
    () => void navigate({ to: "/carrinho" }),
  );
  const { data: favorites } = useApi<{ data: ProductCard[] }>(
    "/favoritos",
    Boolean(user?.email_verified),
  );
  const saved = favorites?.data.some((item) => item.id === product.id) ?? false;
  const favorite = useAction(() =>
    api(`/favoritos/${product.id}`, { method: saved ? "DELETE" : "PUT" }),
  );
  if (!variant) return null;
  const size = [product.height_cm, product.width_cm, product.length_cm];
  const details = [
    ["Código (SKU)", variant.sku],
    ["Peso", product.weight_g && `${(product.weight_g / 1000).toLocaleString("pt-BR")} kg`],
    ["Medidas (A × L × C)", size.every(Boolean) && `${size.join(" × ")} cm`],
  ].filter((row): row is [string, string] => Boolean(row[1]));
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
          {product.brand && <p className="text-sm text-gold">{product.brand.name}</p>}
          <h1 className="mt-1 font-display text-3xl text-foreground sm:text-4xl">{product.name}</h1>
          {product.rating.count > 0 && (
            <p className="mt-3 flex items-center gap-2 text-sm text-muted-foreground">
              <Stars value={product.rating.average} />
              {product.rating.average.toLocaleString("pt-BR")} ({product.rating.count}{" "}
              {product.rating.count === 1 ? "avaliação" : "avaliações"})
            </p>
          )}
          {product.summary && <p className="mt-4 text-muted-foreground">{product.summary}</p>}
          <Price
            price={variant.price_cents}
            regular={variant.regular_cents}
            className="mt-6 text-3xl"
          />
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
            {" · "}O frete é calculado no fechamento da compra.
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
          <button
            type="button"
            disabled={favorite.isPending}
            onClick={() => (user ? favorite.mutate(undefined) : void navigate({ to: "/entrar" }))}
            className={`${secondaryButton} mt-3 w-full sm:mt-6 sm:ml-3 sm:w-auto`}
          >
            <Heart
              aria-hidden="true"
              className={cn("h-4 w-4 text-gold", saved && "fill-current")}
            />
            {saved ? "Salvo" : "Salvar"}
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
          {details.length > 0 && (
            <dl className="mt-6 divide-y divide-border border-y border-border text-sm">
              {details.map(([label, value]) => (
                <div key={label} className="flex justify-between gap-4 py-2.5">
                  <dt className="text-muted-foreground">{label}</dt>
                  <dd className="text-foreground">{value}</dd>
                </div>
              ))}
            </dl>
          )}
        </div>
      </div>
      {product.reviews.length > 0 && (
        <section className="mt-16">
          <h2 className="mb-6 font-display text-3xl text-foreground">Avaliações</h2>
          <ul className="grid gap-4 md:grid-cols-2">
            {product.reviews.map((review) => (
              <li key={review.id} className="surface-panel rounded-2xl p-5 text-sm">
                <Stars value={review.rating} />
                {review.comment && <p className="mt-3 text-foreground">{review.comment}</p>}
                <p className="mt-3 text-xs text-muted-foreground">{review.author}</p>
              </li>
            ))}
          </ul>
        </section>
      )}
      {product.related.length > 0 && (
        <section className="mt-16">
          <h2 className="mb-6 font-display text-3xl text-foreground">Veja também</h2>
          <ProductGrid products={product.related} />
        </section>
      )}
    </Shell>
  );
}
