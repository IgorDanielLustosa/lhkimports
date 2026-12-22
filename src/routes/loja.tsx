import { createFileRoute, Link } from "@tanstack/react-router";
import { SlidersHorizontal } from "lucide-react";
import { PageTitle, Shell } from "@/components/market/Shell";
import { ProductGrid } from "@/components/market/ProductGrid";
import { Check, Field, primaryButton, secondaryButton, Select } from "@/components/market/ui";
import { site } from "@/config/site";
import { api, moneyInput, parseMoney } from "@/lib/api";
import type { Brand, Category, ProductCard } from "@/lib/market";
import { cn } from "@/lib/utils";

const ORDERS = ["recentes", "menor-preco", "maior-preco"] as const;
type Search = {
  busca?: string;
  categoria?: string;
  marca?: string;
  min?: number;
  max?: number;
  disponivel?: 1;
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
    const cents = (key: string) => {
      const value = Math.trunc(Number(raw[key]));
      return value > 0 ? value : 0;
    };
    const page = Math.trunc(Number(raw["page"]));
    const ordem = ORDERS.find((order) => order === raw["ordem"]);
    return {
      ...(text("busca") && { busca: text("busca") }),
      ...(text("categoria") && { categoria: text("categoria") }),
      ...(text("marca") && { marca: text("marca") }),
      ...(cents("min") && { min: cents("min") }),
      ...(cents("max") && { max: cents("max") }),
      ...(raw["disponivel"] ? { disponivel: 1 as const } : {}),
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
      api<{ data: Category[]; brands: Brand[] }>("/catalogo/categorias"),
    ]);
    return { products, categories: categories.data, brands: categories.brands };
  },
  head: () => ({
    meta: [
      { title: "Loja | LHK Imports" },
      { name: "description", content: "Produtos à venda na LHK Imports." },
    ],
    links: [{ rel: "canonical", href: `${site.url}/loja` }],
  }),
  errorComponent: LojaIndisponivel,
  component: Loja,
});

function Loja() {
  const { products, categories, brands } = Route.useLoaderData();
  const search = Route.useSearch();
  const navigate = Route.useNavigate();
  const { page: _page, ...filters } = search;
  const { categoria: _categoria, ...withoutCategory } = filters;
  const current = categories.find((category) => category.slug === search.categoria);
  const parent = current?.parent_id ?? current?.id ?? null;
  // Categorias principais e, dentro de uma delas, as subcategorias.
  const visible = categories.filter((c) => c.parent_id === null || c.parent_id === parent);
  const filtering = Boolean(search.marca || search.min || search.max || search.disponivel);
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
        {visible.map((category) => (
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
      <details className="group mb-6" open={filtering || undefined}>
        <summary className={`${secondaryButton} cursor-pointer list-none`}>
          <SlidersHorizontal className="h-4 w-4 text-gold" aria-hidden="true" />
          Filtros{filtering && " ativos"}
        </summary>
        <form
          key={JSON.stringify(filters)}
          className="mt-4 grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const { marca: _m, min: _min, max: _max, disponivel: _d, ...rest } = filters;
            const marca = String(form.get("marca") ?? "");
            const min = parseMoney(String(form.get("min") ?? ""));
            const max = parseMoney(String(form.get("max") ?? ""));
            void navigate({
              search: {
                ...rest,
                ...(marca && { marca }),
                ...(min && { min }),
                ...(max && { max }),
                ...(form.get("disponivel") && { disponivel: 1 as const }),
              },
            });
          }}
        >
          {brands.length > 0 && (
            <Select
              label="Marca"
              name="marca"
              defaultValue={search.marca ?? ""}
              className="col-span-2 sm:w-44"
            >
              <option value="">Todas</option>
              {brands.map((brand) => (
                <option key={brand.id} value={brand.slug}>
                  {brand.name}
                </option>
              ))}
            </Select>
          )}
          <Field
            label="Preço de (R$)"
            name="min"
            inputMode="decimal"
            defaultValue={search.min ? moneyInput(search.min) : ""}
            className="sm:w-36"
          />
          <Field
            label="até (R$)"
            name="max"
            inputMode="decimal"
            defaultValue={search.max ? moneyInput(search.max) : ""}
            className="sm:w-36"
          />
          <Check
            label="Só com estoque"
            name="disponivel"
            defaultChecked={Boolean(search.disponivel)}
          />
          <button type="submit" className={secondaryButton}>
            Filtrar
          </button>
          {filtering && (
            <Link
              to="/loja"
              search={search.categoria ? { categoria: search.categoria } : {}}
              className="py-3 text-center text-sm text-muted-foreground underline hover:text-foreground"
            >
              Limpar filtros
            </Link>
          )}
        </form>
      </details>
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
        <ProductGrid products={products.data} />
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
