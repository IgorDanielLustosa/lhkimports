import { createFileRoute, Link } from "@tanstack/react-router";
import { PageTitle, Shell } from "@/components/market/Shell";
import { primaryButton, secondaryButton, Thumb } from "@/components/market/ui";
import { site } from "@/config/site";
import { api, money } from "@/lib/api";
import type { Category, ProductCard } from "@/lib/market";
import { cn } from "@/lib/utils";

const ORDERS = ["recentes", "menor-preco", "maior-preco"] as const;
type Search = {
  busca?: string;
  categoria?: string;
  loja?: string;
  ordem?: (typeof ORDERS)[number];
  page?: number;
};
type Result = { data: ProductCard[]; meta: { page: number; pages: number; total: number } };

export const Route = createFileRoute("/loja")({
  validateSearch: (raw: Record<string, unknown>): Search => {
    const text = (key: string) => {
      const value = raw[key];
      return typeof value === "string" || typeof value === "number"
        ? String(value).slice(0, 80)
        : "";
    };
    const page = Math.trunc(Number(raw["page"]));
    const ordem = ORDERS.find((order) => order === raw["ordem"]);
    return {
      ...(text("busca") && { busca: text("busca") }),
      ...(text("categoria") && { categoria: text("categoria") }),
      ...(text("loja") && { loja: text("loja") }),
      ...(ordem && ordem !== "recentes" && { ordem }),
      ...(page > 1 && { page }),
    };
  },
  loaderDeps: ({ search }) => search,
  loader: async ({ deps }) => {
    const query = new URLSearchParams(
      Object.entries(deps).map(([key, value]) => [key, String(value)]),
    );
    const [products, categories] = await Promise.all([
      api<Result>(`/catalogo/produtos?${query}`),
      api<{ data: Category[] }>("/catalogo/categorias"),
    ]);
    return { products, categories: categories.data };
  },
  head: () => ({
    meta: [
      { title: "Loja | LHK Imports" },
      { name: "description", content: "Produtos de lojas parceiras da LHK Imports." },
    ],
    links: [{ rel: "canonical", href: `${site.url}/loja` }],
  }),
  errorComponent: LojaIndisponivel,
  component: Loja,
});

function Loja() {
  const { products, categories } = Route.useLoaderData();
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  const { page: _page, ...filters } = search;
  const { categoria: _categoria, ...withoutCategory } = filters;
  const current = categories.find((category) => category.slug === search.categoria);
  const pill = "rounded-full border px-4 py-2 text-sm whitespace-nowrap transition-colors";
  const active = "border-gold bg-accent text-foreground";
  const idle = "border-border text-muted-foreground hover:text-foreground";

  return (
    <Shell search={search.busca ?? ""}>
      <PageTitle>
        {search.busca
          ? `Resultados para “${search.busca}”`
          : (current?.name ?? "Todos os produtos")}
      </PageTitle>
      <nav aria-label="Categorias" className="-mx-5 mb-6 flex gap-2 overflow-x-auto px-5 pb-1">
        <Link
          to="/loja"
          search={withoutCategory}
          className={cn(pill, search.categoria ? idle : active)}
        >
          Todas
        </Link>
        {categories.map((category) => (
          <Link
            key={category.id}
            to="/loja"
            search={{ ...filters, categoria: category.slug }}
            className={cn(pill, category.slug === search.categoria ? active : idle)}
          >
            {category.name}
          </Link>
        ))}
      </nav>
      <div className="mb-5 flex items-center justify-between gap-4 text-sm text-muted-foreground">
        <span>
          {products.meta.total} {products.meta.total === 1 ? "produto" : "produtos"}
        </span>
        <label className="flex items-center gap-2">
          Ordenar
          <select
            value={search.ordem ?? "recentes"}
            onChange={(event) => {
              const ordem = ORDERS.find((order) => order === event.target.value);
              void navigate({ search: { ...filters, ...(ordem && { ordem }) } });
            }}
            className="rounded-lg border border-input bg-card px-3 py-2 text-foreground"
          >
            <option value="recentes">Mais recentes</option>
            <option value="menor-preco">Menor preço</option>
            <option value="maior-preco">Maior preço</option>
          </select>
        </label>
      </div>
      {products.data.length === 0 ? (
        <div className="py-16 text-center text-muted-foreground">
          <p>Nenhum produto encontrado.</p>
          <a href="/#sob-encomenda" className={`${secondaryButton} mt-5`}>
            Pedir sob encomenda
          </a>
        </div>
      ) : (
        <ul className="grid grid-cols-2 gap-4 sm:gap-5 lg:grid-cols-4">
          {products.data.map((product) => (
            <li key={product.slug}>
              <Link
                to="/produto/$slug"
                params={{ slug: product.slug }}
                className="surface-panel flex h-full flex-col overflow-hidden rounded-2xl transition-colors hover:border-gold/50"
              >
                <Thumb src={product.image} className="aspect-square w-full rounded-none text-3xl" />
                <span className="flex flex-1 flex-col p-4">
                  <span className="text-sm text-foreground sm:text-base">{product.name}</span>
                  <span className="mt-1 text-xs text-muted-foreground">{product.store.name}</span>
                  <span className="mt-auto pt-3 text-lg font-semibold text-gold">
                    {money(product.price_cents)}
                  </span>
                  {!product.in_stock && <span className="text-xs text-red-300">Esgotado</span>}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
      {products.meta.pages > 1 && (
        <nav aria-label="Páginas" className="mt-10 flex items-center justify-center gap-4 text-sm">
          {products.meta.page > 1 && (
            <Link
              to="/loja"
              search={{ ...filters, page: products.meta.page - 1 }}
              className={secondaryButton}
            >
              Anterior
            </Link>
          )}
          <span className="text-muted-foreground">
            Página {products.meta.page} de {products.meta.pages}
          </span>
          {products.meta.page < products.meta.pages && (
            <Link
              to="/loja"
              search={{ ...filters, page: products.meta.page + 1 }}
              className={secondaryButton}
            >
              Próxima
            </Link>
          )}
        </nav>
      )}
    </Shell>
  );
}

function LojaIndisponivel() {
  return (
    <Shell>
      <div className="mx-auto max-w-xl py-16 text-center">
        <PageTitle>A loja está em preparação</PageTitle>
        <p className="mb-6 text-muted-foreground">
          Enquanto isso, conte o que você procura e nossa equipe encontra para você.
        </p>
        <a href="/#sob-encomenda" className={primaryButton}>
          Pedir sob encomenda
        </a>
      </div>
    </Shell>
  );
}
