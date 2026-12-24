import { useState } from "react";
import { PagedList } from "@/components/market/PagedList";
import {
  Field,
  Panel,
  primaryButton,
  secondaryButton,
  Select,
  Status,
  Thumb,
} from "@/components/market/ui";
import { dateTime, money } from "@/lib/api";
import { useApi, type Brand, type Category } from "@/lib/market";
import { ProductForm, type AdminProduct } from "./ProductForm";
import { Failure, SearchList, useCommand } from "./shared";

export function Products({ canCost, canStock }: { canCost: boolean; canStock: boolean }) {
  const [editing, setEditing] = useState<number | "novo" | null>(null);
  if (editing)
    return (
      <ProductForm
        id={editing === "novo" ? null : editing}
        canCost={canCost}
        canStock={canStock}
        onClose={() => setEditing(null)}
      />
    );
  return (
    <>
      <button type="button" className={`${primaryButton} mb-6`} onClick={() => setEditing("novo")}>
        Novo produto
      </button>
      <SearchList<AdminProduct>
        path="/admin/produtos"
        label="Buscar por nome ou SKU"
        empty="Nenhum produto encontrado."
      >
        {(product) => (
          <div className="flex flex-wrap items-center gap-4">
            <Thumb src={product.images[0]?.url} className="h-14 w-14 shrink-0" />
            <div className="min-w-0 flex-1">
              <p className="text-foreground">{product.name}</p>
              <p className="text-xs text-muted-foreground">
                {money(Math.min(...product.variants.map((variant) => variant.price_cents)))} ·{" "}
                {product.variants.reduce((sum, variant) => sum + variant.stock, 0)} em estoque
              </p>
            </div>
            <Status value={product.status} />
            <button
              type="button"
              className={secondaryButton}
              onClick={() => setEditing(product.id)}
            >
              Editar
            </button>
          </div>
        )}
      </SearchList>
    </>
  );
}

export function Groups() {
  const command = useCommand();
  const { data } = useApi<{ data: Category[]; brands: Brand[] }>("/catalogo/categorias");
  const main = data?.data.filter((category) => category.parent_id === null) ?? [];
  const create = (path: string) => (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = event.currentTarget;
    const { name, parent_id } = Object.fromEntries(new FormData(form));
    command.mutate(
      { path, method: "POST", body: { name, parent_id: parent_id || null } },
      { onSuccess: () => form.reset() },
    );
  };
  const line = (category: Category) => (
    <span className="flex items-center justify-between gap-3 py-2">
      {category.name}
      <button
        type="button"
        className="text-xs text-muted-foreground hover:text-destructive"
        aria-label={`Excluir ${category.name}`}
        onClick={() =>
          window.confirm(`Excluir ${category.name}?`) &&
          command.mutate({ path: `categorias/${category.id}`, method: "DELETE" })
        }
      >
        Excluir
      </button>
    </span>
  );
  return (
    <>
      <Failure error={command.error} />
      <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
        <Panel title="Categorias">
          <ul className="mb-5 divide-y divide-border text-sm">
            {main.map((category) => (
              <li key={category.id}>
                {line(category)}
                <ul className="pl-5 text-muted-foreground">
                  {data?.data
                    .filter((child) => child.parent_id === category.id)
                    .map((child) => (
                      <li key={child.id}>{line(child)}</li>
                    ))}
                </ul>
              </li>
            ))}
          </ul>
          <form className="flex flex-wrap items-end gap-3" onSubmit={create("categorias")}>
            <Field label="Nova categoria" name="name" required className="min-w-40 flex-1" />
            <Select label="Dentro de" name="parent_id" className="w-44">
              <option value="">Nenhuma</option>
              {main.map((category) => (
                <option key={category.id} value={category.id}>
                  {category.name}
                </option>
              ))}
            </Select>
            <button type="submit" className={secondaryButton} disabled={command.isPending}>
              Criar categoria
            </button>
          </form>
        </Panel>
        <Panel title="Marcas">
          <ul className="mb-5 flex flex-wrap gap-2 text-sm">
            {data?.brands.map((brand) => (
              <li key={brand.id} className="rounded-full border border-border px-3 py-1.5">
                {brand.name}
              </li>
            ))}
          </ul>
          <form className="flex items-end gap-3" onSubmit={create("marcas")}>
            <Field label="Nova marca" name="name" required className="flex-1" />
            <button type="submit" className={secondaryButton} disabled={command.isPending}>
              Criar marca
            </button>
          </form>
        </Panel>
      </div>
    </>
  );
}

const REASONS: Record<string, string> = {
  entrada: "Entrada",
  ajuste: "Ajuste",
  reserva: "Venda",
  cancelado: "Pedido cancelado",
  reembolsado: "Pedido reembolsado",
};

export function Stock() {
  return (
    <div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-2">
      <section>
        <h2 className="mb-4 text-lg font-semibold text-foreground">No mínimo ou abaixo</h2>
        <PagedList<{
          id: number;
          name: string;
          stock: number;
          min_stock: number;
          product: { name: string };
        }>
          path="/admin/estoque/baixo"
          empty="Nenhum produto com estoque baixo."
        >
          {(item) => (
            <div className="flex justify-between gap-4 text-sm">
              <span className="text-foreground">
                {item.product.name} ({item.name})
              </span>
              <span className="whitespace-nowrap text-destructive">
                {item.stock} de {item.min_stock}
              </span>
            </div>
          )}
        </PagedList>
      </section>
      <section>
        <h2 className="mb-4 text-lg font-semibold text-foreground">Movimentações</h2>
        <PagedList<{
          id: number;
          product: string;
          variant: string;
          quantity: number;
          stock_after: number;
          reason: string;
          created_at: string;
        }>
          path="/admin/estoque/movimentos"
          empty="Nenhuma movimentação."
        >
          {(item) => (
            <div className="flex justify-between gap-4 text-sm">
              <span>
                <span className="text-foreground">
                  {item.product} ({item.variant})
                </span>
                <span className="block text-xs text-muted-foreground">
                  {REASONS[item.reason] ?? item.reason} · {dateTime(item.created_at)}
                </span>
              </span>
              <span className="text-right whitespace-nowrap">
                {item.quantity > 0 && "+"}
                {item.quantity}
                <span className="block text-xs text-muted-foreground">
                  saldo {item.stock_after}
                </span>
              </span>
            </div>
          )}
        </PagedList>
      </section>
    </div>
  );
}
