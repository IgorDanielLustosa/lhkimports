import { useState } from "react";
import { api, moneyInput, parseMoney } from "@/lib/api";
import { useAction, useApi, type Category } from "@/lib/market";
import { Field, inputClass, Notice, primaryButton, secondaryButton, Thumb } from "./ui";

export type SellerProduct = {
  id: number;
  name: string;
  slug: string;
  brand: string | null;
  description: string;
  category_id: number;
  status: string;
  images: { id: number; url: string }[];
  variants: { id: number; name: string; price_cents: number; stock: number; active: boolean }[];
};
type Row = {
  key: string;
  id?: number;
  name: string;
  price: string;
  stock: string;
  active: boolean;
};

const emptyRow = (): Row => ({
  key: crypto.randomUUID(),
  name: "Padrão",
  price: "",
  stock: "0",
  active: true,
});

export function ProductForm({ id, onClose }: { id: number | null; onClose: () => void }) {
  const { data, error } = useApi<{ data: SellerProduct }>(`/loja/produtos/${id}`, id !== null);
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (id !== null && !data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  return <Editor key={id ?? "novo"} initial={data?.data} onClose={onClose} />;
}

function Editor({ initial, onClose }: { initial: SellerProduct | undefined; onClose: () => void }) {
  const [product, setProduct] = useState(initial);
  const { data: categories } = useApi<{ data: Category[] }>("/catalogo/categorias");
  const toRows = (from: SellerProduct): Row[] =>
    from.variants.map((v) => ({
      key: String(v.id),
      id: v.id,
      name: v.name,
      price: moneyInput(v.price_cents),
      stock: String(v.stock),
      active: v.active,
    }));
  const [rows, setRows] = useState<Row[]>(() => (initial ? toRows(initial) : [emptyRow()]));
  const [problem, setProblem] = useState("");
  const change = (key: string, patch: Partial<Row>) =>
    setRows((all) => all.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  const save = useAction(
    (body: unknown) =>
      api<{ data: SellerProduct }>(product ? `/loja/produtos/${product.id}` : "/loja/produtos", {
        method: product ? "PUT" : "POST",
        body,
      }),
    (result) => {
      setProduct(result.data);
      setRows(toRows(result.data));
    },
  );
  const stock = useAction(
    (input: { variant: number; quantity: number }) =>
      api<{ data: { id: number; stock: number } }>(
        `/loja/produtos/${product?.id}/variacoes/${input.variant}/estoque`,
        { method: "POST", body: { quantity: input.quantity } },
      ),
    (result) => change(String(result.data.id), { stock: String(result.data.stock) }),
  );
  const addImage = useAction(
    (file: File) => {
      const body = new FormData();
      body.append("image", file);
      return api<{ data: { id: number; url: string } }>(`/loja/produtos/${product?.id}/fotos`, {
        method: "POST",
        body,
      });
    },
    ({ data }) => setProduct((p) => p && { ...p, images: [...p.images, data] }),
  );
  const removeImage = useAction((imageId: number) =>
    api(`/loja/produtos/${product?.id}/fotos/${imageId}`, { method: "DELETE" }).then(() =>
      setProduct((p) => p && { ...p, images: p.images.filter((image) => image.id !== imageId) }),
    ),
  );
  const failure =
    problem || (save.error ?? stock.error ?? addImage.error ?? removeImage.error)?.message;

  return (
    <div className="max-w-3xl space-y-6">
      <button
        type="button"
        onClick={onClose}
        className="text-sm text-muted-foreground hover:text-foreground"
      >
        ← Produtos
      </button>
      <form
        className="space-y-5"
        onSubmit={(event) => {
          event.preventDefault();
          const variants = rows.map((row) => ({
            id: row.id ?? null,
            name: row.name,
            price_cents: parseMoney(row.price),
            active: row.active,
            ...(row.id ? {} : { stock: Number(row.stock) }),
          }));
          if (variants.some((variant) => variant.price_cents === null)) {
            setProblem("Informe os preços no formato 199,90.");
            return;
          }
          setProblem("");
          save.mutate({ ...Object.fromEntries(new FormData(event.currentTarget)), variants });
        }}
      >
        <Field label="Nome do produto" name="name" defaultValue={product?.name} required />
        <div className="grid gap-5 sm:grid-cols-3">
          <Field label="Marca (opcional)" name="brand" defaultValue={product?.brand ?? ""} />
          <label className="text-sm text-muted-foreground">
            <span className="mb-1.5 block">Categoria</span>
            <select
              key={categories ? "pronto" : "carregando"}
              name="category_id"
              defaultValue={product?.category_id ?? ""}
              required
              className={inputClass}
            >
              <option value="" disabled className="bg-card">
                Escolha
              </option>
              {categories?.data.map((category) => (
                <option key={category.id} value={category.id} className="bg-card">
                  {category.name}
                </option>
              ))}
            </select>
          </label>
          <label className="text-sm text-muted-foreground">
            <span className="mb-1.5 block">Situação</span>
            <select
              name="status"
              defaultValue={product?.status === "ativo" ? "ativo" : "rascunho"}
              className={inputClass}
            >
              <option value="rascunho" className="bg-card">
                Rascunho
              </option>
              <option value="ativo" className="bg-card">
                À venda
              </option>
            </select>
          </label>
        </div>
        <label className="block text-sm text-muted-foreground">
          <span className="mb-1.5 block">Descrição</span>
          <textarea
            name="description"
            defaultValue={product?.description}
            required
            minLength={10}
            rows={6}
            className={inputClass}
          />
        </label>
        <fieldset className="space-y-3">
          <legend className="mb-2 text-sm font-semibold text-foreground">
            Opções, preço e estoque
          </legend>
          {rows.map((row) => (
            <div key={row.key} className="grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
              <Field
                label="Opção"
                value={row.name}
                onChange={(event) => change(row.key, { name: event.target.value })}
                required
              />
              <Field
                label="Preço (R$)"
                inputMode="decimal"
                placeholder="199,90"
                value={row.price}
                onChange={(event) => change(row.key, { price: event.target.value })}
                required
              />
              {row.id ? (
                <div className="text-sm">
                  <span className="mb-1.5 block text-muted-foreground">Estoque: {row.stock}</span>
                  <button
                    type="button"
                    className={`${secondaryButton} w-full`}
                    onClick={() => {
                      const text = window.prompt(
                        "Quantas unidades entraram? Use número negativo para retirar.",
                      );
                      const quantity = Number(text);
                      if (text && Number.isInteger(quantity) && quantity !== 0)
                        stock.mutate({ variant: row.id!, quantity });
                    }}
                  >
                    Ajustar
                  </button>
                </div>
              ) : (
                <Field
                  label="Estoque"
                  type="number"
                  min={0}
                  value={row.stock}
                  onChange={(event) => change(row.key, { stock: event.target.value })}
                />
              )}
              {row.id ? (
                <label className="flex items-center gap-2 py-3 text-sm text-muted-foreground">
                  <input
                    type="checkbox"
                    className="accent-gold"
                    checked={row.active}
                    onChange={(event) => change(row.key, { active: event.target.checked })}
                  />
                  Disponível
                </label>
              ) : (
                rows.length > 1 && (
                  <button
                    type="button"
                    className="py-3 text-left text-sm text-muted-foreground hover:text-red-300"
                    onClick={() => setRows((all) => all.filter((item) => item.key !== row.key))}
                  >
                    Remover
                  </button>
                )
              )}
            </div>
          ))}
          <button
            type="button"
            className={secondaryButton}
            onClick={() => setRows((all) => [...all, { ...emptyRow(), name: "" }])}
          >
            Adicionar opção
          </button>
        </fieldset>
        {failure && <Notice tone="error">{failure}</Notice>}
        {save.isSuccess && !failure && <Notice>Produto salvo.</Notice>}
        <button type="submit" className={primaryButton} disabled={save.isPending}>
          {product ? "Salvar alterações" : "Salvar e adicionar fotos"}
        </button>
      </form>
      {product && (
        <section>
          <h2 className="mb-3 text-sm font-semibold text-foreground">Fotos</h2>
          <div className="flex flex-wrap gap-4">
            {product.images.map((image) => (
              <div key={image.id} className="text-center">
                <Thumb src={image.url} className="h-28 w-28" />
                <button
                  type="button"
                  className="mt-1 text-xs text-muted-foreground hover:text-red-300"
                  onClick={() => removeImage.mutate(image.id)}
                >
                  Remover
                </button>
              </div>
            ))}
            {product.images.length < 8 && (
              <label className="flex h-28 w-28 cursor-pointer items-center justify-center rounded-lg border border-dashed border-gold/40 text-center text-xs text-muted-foreground focus-within:ring-2 focus-within:ring-gold hover:text-foreground">
                {addImage.isPending ? "Enviando…" : "Adicionar foto"}
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  className="sr-only"
                  onChange={(event) => {
                    const file = event.target.files?.[0];
                    if (file) addImage.mutate(file);
                    event.target.value = "";
                  }}
                />
              </label>
            )}
          </div>
          <p className="mt-3 text-xs text-muted-foreground">
            JPG, PNG ou WebP, até 5 MB. A primeira foto é a principal.
          </p>
        </section>
      )}
    </div>
  );
}
