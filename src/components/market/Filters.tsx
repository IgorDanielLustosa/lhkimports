import { Link, useNavigate } from "@tanstack/react-router";
import type { ReactNode } from "react";
import { moneyInput, parseMoney } from "@/lib/api";
import type { Brand, Category } from "@/lib/market";
import type { ShopSearch } from "@/lib/shop-search";
import { cn } from "@/lib/utils";
import { Stars } from "./ProductGrid";
import { Check, Field, secondaryButton } from "./ui";

/** Remove chaves do filtro; a página volta sempre para a primeira. */
function without(search: ShopSearch, ...keys: (keyof ShopSearch)[]): ShopSearch {
  return Object.fromEntries(
    Object.entries(search).filter(
      ([key]) => key !== "page" && !keys.includes(key as keyof ShopSearch),
    ),
  );
}

const option = (active: boolean) =>
  cn(
    "block rounded-md px-2 py-1.5 text-sm",
    active ? "bg-accent font-semibold text-foreground" : "text-muted-foreground hover:bg-accent",
  );

function Group({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section>
      <h2 className="mb-2 font-sans text-sm font-semibold tracking-normal text-foreground">
        {title}
      </h2>
      {children}
    </section>
  );
}

export function Filters({
  search,
  categories,
  brands,
}: {
  search: ShopSearch;
  categories: Category[];
  brands: Brand[];
}) {
  const navigate = useNavigate();
  const go = (next: ShopSearch) => void navigate({ to: "/", search: next });
  const chosen = search.marca?.split(",") ?? [];
  const current = categories.find((category) => category.slug === search.categoria);
  const parent = categories.find((c) => c.id === (current?.parent_id ?? current?.id));
  const children = categories.filter((c) => parent && c.parent_id === parent.id);

  return (
    <div className="space-y-7">
      <Group title="Categoria">
        <ul>
          <li>
            <Link to="/" search={without(search, "categoria")} className={option(!current)}>
              Todas
            </Link>
          </li>
          {(parent ? [parent, ...children] : categories.filter((c) => c.parent_id === null)).map(
            (category) => (
              <li key={category.id} className={cn(category.parent_id !== null && "pl-3")}>
                <Link
                  to="/"
                  search={{ ...without(search), categoria: category.slug }}
                  className={option(category.id === current?.id)}
                >
                  {category.name}
                </Link>
              </li>
            ),
          )}
        </ul>
      </Group>
      {brands.length > 0 && (
        <Group title="Marca">
          <div className="max-h-64 overflow-y-auto pl-2">
            {brands.map((brand) => (
              <label
                key={brand.id}
                className="flex cursor-pointer items-center gap-2 py-1.5 text-sm text-muted-foreground hover:text-foreground"
              >
                <input
                  type="checkbox"
                  className="h-4 w-4 accent-gold"
                  checked={chosen.includes(brand.slug)}
                  onChange={(event) => {
                    const next = event.target.checked
                      ? [...chosen, brand.slug]
                      : chosen.filter((slug) => slug !== brand.slug);
                    go({
                      ...without(search, "marca"),
                      ...(next.length > 0 && { marca: next.join(",") }),
                    });
                  }}
                />
                {brand.name}
              </label>
            ))}
          </div>
        </Group>
      )}
      <Group title="Preço">
        <form
          key={`${search.min}-${search.max}`}
          className="grid grid-cols-2 gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const min = parseMoney(String(form.get("min") ?? ""));
            const max = parseMoney(String(form.get("max") ?? ""));
            go({ ...without(search, "min", "max"), ...(min && { min }), ...(max && { max }) });
          }}
        >
          <Field
            label="De (R$)"
            name="min"
            inputMode="decimal"
            defaultValue={search.min ? moneyInput(search.min) : ""}
          />
          <Field
            label="Até (R$)"
            name="max"
            inputMode="decimal"
            defaultValue={search.max ? moneyInput(search.max) : ""}
          />
          <button type="submit" className={cn(secondaryButton, "col-span-2 py-2")}>
            Aplicar preço
          </button>
        </form>
      </Group>
      <Group title="Avaliação">
        <Link
          to="/"
          search={
            search.nota === 4 ? without(search, "nota") : { ...without(search), nota: 4 as const }
          }
          className={cn(option(search.nota === 4), "flex items-center gap-2")}
        >
          <Stars value={4} /> ou mais
        </Link>
      </Group>
      <Group title="Disponibilidade">
        <div className="pl-2">
          <Check
            label="Só com estoque"
            checked={Boolean(search.disponivel)}
            onChange={(event) =>
              go({
                ...without(search, "disponivel"),
                ...(event.target.checked && { disponivel: 1 as const }),
              })
            }
          />
          <Check
            label="Só ofertas"
            checked={Boolean(search.ofertas)}
            onChange={(event) =>
              go({
                ...without(search, "ofertas"),
                ...(event.target.checked && { ofertas: 1 as const }),
              })
            }
          />
        </div>
      </Group>
    </div>
  );
}
