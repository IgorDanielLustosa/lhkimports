import { createFileRoute, getRouteApi, Link, notFound } from "@tanstack/react-router";
import { SlidersHorizontal } from "lucide-react";
import { useState } from "react";
import { Banners } from "@/components/market/Banners";
import { Filters } from "@/components/market/Filters";
import { ProductGrid } from "@/components/market/ProductGrid";
import { PageTitle, Shell } from "@/components/market/Shell";
import { primaryButton, secondaryButton } from "@/components/market/ui";
import { WhatsAppButton } from "@/components/site/WhatsAppButton";
import { site } from "@/config/site";
import { api, ApiError } from "@/lib/api";
import type { ProductCard } from "@/lib/market";
import { ORDERS, parseShopSearch, type Order } from "@/lib/shop-search";
import { cn } from "@/lib/utils";
import { messages, whatsappLink } from "@/lib/whatsapp";

const title = "LHK Imports | Loja online em Brasília";
type Result = { data: ProductCard[]; meta: { page: number; pages: number; total: number } };

export const Route = createFileRoute("/")({
  validateSearch: parseShopSearch,
  loaderDeps: ({ search }) => search,
  loader: async ({ deps }): Promise<Result | null> => {
    const query = new URLSearchParams(
      Object.entries(deps).map(([key, value]) => [key, String(value)]),
    );
    try {
      return await api<Result>(`/catalogo/produtos?${query}`);
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) throw notFound();
      return null;
    }
  },
  head: () => ({
    meta: [
      { title },
      { name: "description", content: site.shortDescription },
      { property: "og:title", content: title },
      { property: "og:description", content: site.shortDescription },
      { property: "og:url", content: `${site.url}/` },
    ],
    links: [{ rel: "canonical", href: `${site.url}/` }],
    scripts: [
      {
        type: "application/ld+json",
        children: JSON.stringify({
          "@context": "https://schema.org",
          "@graph": [
            {
              "@type": "Organization",
              name: site.name,
              url: site.url,
              description: site.shortDescription,
              contactPoint: {
                "@type": "ContactPoint",
                contactType: "customer service",
                telephone: `+${site.whatsappNumber}`,
                availableLanguage: "pt-BR",
              },
            },
            {
              "@type": "WebSite",
              name: site.name,
              url: site.url,
              inLanguage: "pt-BR",
              potentialAction: {
                "@type": "SearchAction",
                target: `${site.url}/?busca={busca}`,
                "query-input": "required name=busca",
              },
            },
          ],
        }),
      },
    ],
  }),
  component: Loja,
});

function Loja() {
  const products = Route.useLoaderData();
  const { categories, brands } = getRouteApi("__root__").useLoaderData();
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  const [open, setOpen] = useState(false);
  if (!products) return <EmPreparacao />;

  const { page: _page, ordem, ...filters } = search;
  const { busca: _busca, ...narrowing } = filters;
  const active = Object.keys(narrowing).length;
  const isHome = Object.keys(filters).length === 0 && products.meta.page === 1;
  const { page, pages, total } = products.meta;
  const heading = search.busca
    ? `Resultados para “${search.busca}”`
    : (categories.find((category) => category.slug === search.categoria)?.name ??
      (search.ofertas ? "Ofertas" : "Todos os produtos"));

  return (
    <Shell banner={isHome && <Banners />}>
      <div id="produtos" className="grid grid-cols-1 gap-x-8 lg:grid-cols-[14rem_1fr]">
        <aside aria-label="Filtros">
          <button
            type="button"
            aria-expanded={open}
            onClick={() => setOpen(!open)}
            className={cn(secondaryButton, "mb-5 w-full lg:hidden")}
          >
            <SlidersHorizontal className="h-4 w-4 text-gold" aria-hidden="true" />
            Filtros{active > 0 && ` (${active})`}
          </button>
          <div className={cn("mb-8 lg:block", !open && "hidden")}>
            <Filters search={search} categories={categories} brands={brands} />
          </div>
        </aside>
        <div className="min-w-0">
          <div className="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div>
              {isHome ? (
                <h2 className="font-display text-3xl">{heading}</h2>
              ) : (
                <h1 className="font-display text-3xl">{heading}</h1>
              )}
              <p className="mt-1 text-sm text-muted-foreground">
                {total} {total === 1 ? "produto" : "produtos"}
                {Object.keys(filters).length > 0 && (
                  <>
                    {" · "}
                    <Link to="/" className="underline hover:text-foreground">
                      Limpar filtros
                    </Link>
                  </>
                )}
              </p>
            </div>
            <label className="flex items-center gap-2 text-sm text-muted-foreground">
              Ordenar
              <select
                value={ordem ?? "destaques"}
                onChange={(event) =>
                  void navigate({ search: { ...filters, ordem: event.target.value as Order } })
                }
                className="rounded-lg border border-input bg-card px-3 py-2 text-foreground"
              >
                {Object.entries(ORDERS).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </select>
            </label>
          </div>
          {products.data.length === 0 ? (
            <p className="rounded-2xl border border-dashed border-input py-16 text-center text-muted-foreground">
              Nenhum produto encontrado.
            </p>
          ) : (
            <ProductGrid products={products.data} />
          )}
          {pages > 1 && (
            <nav
              aria-label="Páginas"
              className="mt-10 flex items-center justify-center gap-4 text-sm"
            >
              {page > 1 && (
                <Link to="/" search={{ ...search, page: page - 1 }} className={secondaryButton}>
                  Anterior
                </Link>
              )}
              <span className="text-muted-foreground">
                Página {page} de {pages}
              </span>
              {page < pages && (
                <Link to="/" search={{ ...search, page: page + 1 }} className={secondaryButton}>
                  Próxima
                </Link>
              )}
            </nav>
          )}
        </div>
      </div>
      <WhatsAppButton />
    </Shell>
  );
}

/** Aparece enquanto o catálogo não responde. */
function EmPreparacao() {
  return (
    <Shell>
      <div className="mx-auto max-w-xl py-20 text-center">
        <PageTitle>A loja está em preparação</PageTitle>
        <p className="mb-8 text-muted-foreground">
          Em breve você verá aqui todos os nossos produtos. Se precisar, fale com a nossa equipe.
        </p>
        <a
          href={whatsappLink(messages.general)}
          target="_blank"
          rel="noopener noreferrer"
          className={primaryButton}
        >
          Falar no WhatsApp
        </a>
      </div>
    </Shell>
  );
}
