import { useState } from "react";
import {
  Check,
  Field,
  Notice,
  primaryButton,
  secondaryButton,
  Select,
  TextArea,
  Thumb,
} from "@/components/market/ui";
import { api, moneyInput, parseMoney } from "@/lib/api";
import { useAction, useApi, type Brand, type Category } from "@/lib/market";
import { toIso, toLocalInput } from "./shared";

type Variant = {
  id: number;
  name: string;
  sku: string | null;
  barcode: string | null;
  price_cents: number;
  promo_price_cents: number | null;
  promo_starts_at: string | null;
  promo_ends_at: string | null;
  cost_cents?: number | null;
  stock: number;
  min_stock: number;
  active: boolean;
};
const SIZES = [
  ["weight_g", "Peso (g)"],
  ["height_cm", "Altura (cm)"],
  ["width_cm", "Largura (cm)"],
  ["length_cm", "Comprimento (cm)"],
] as const;
export type AdminProduct = {
  id: number;
  name: string;
  summary: string | null;
  description: string;
  category_id: number;
  brand_id: number | null;
  status: string;
  featured: boolean;
  images: { id: number; url: string }[];
  variants: Variant[];
} & Record<(typeof SIZES)[number][0], number | null>;

/** Uma opção em edição: os valores são texto até salvar. */
type Row = {
  key: string;
  id?: number;
  name: string;
  sku: string;
  barcode: string;
  price: string;
  promo: string;
  starts: string;
  ends: string;
  cost: string;
  stock: string;
  min: string;
  active: boolean;
};

const emptyRow = (name: string): Row => ({
  key: crypto.randomUUID(),
  name,
  sku: "",
  barcode: "",
  price: "",
  promo: "",
  starts: "",
  ends: "",
  cost: "",
  stock: "0",
  min: "0",
  active: true,
});
const optionalMoney = (cents: number | null | undefined) =>
  cents == null ? "" : moneyInput(cents);
const toRows = (product: AdminProduct): Row[] =>
  product.variants.map((v) => ({
    key: String(v.id),
    id: v.id,
    name: v.name,
    sku: v.sku ?? "",
    barcode: v.barcode ?? "",
    price: moneyInput(v.price_cents),
    promo: optionalMoney(v.promo_price_cents),
    starts: toLocalInput(v.promo_starts_at),
    ends: toLocalInput(v.promo_ends_at),
    cost: optionalMoney(v.cost_cents),
    stock: String(v.stock),
    min: String(v.min_stock),
    active: v.active,
  }));

type Props = { canCost: boolean; canStock: boolean; onClose: () => void };

export function ProductForm({ id, ...props }: Props & { id: number | null }) {
  const { data, error } = useApi<{ data: AdminProduct }>(`/admin/produtos/${id}`, id !== null);
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (id !== null && !data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  return <Editor key={id ?? "novo"} initial={data?.data} {...props} />;
}

function Editor({
  initial,
  canCost,
  canStock,
  onClose,
}: Props & { initial: AdminProduct | undefined }) {
  const [product, setProduct] = useState(initial);
  const [rows, setRows] = useState<Row[]>(() => (initial ? toRows(initial) : [emptyRow("Padrão")]));
  const [problem, setProblem] = useState("");
  const { data: groups } = useApi<{ data: Category[]; brands: Brand[] }>("/catalogo/categorias");
  const change = (key: string, patch: Partial<Row>) =>
    setRows((all) => all.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  const save = useAction(
    (body: unknown) =>
      api<{ data: AdminProduct }>(product ? `/admin/produtos/${product.id}` : "/admin/produtos", {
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
      api<{ data: { id: number; stock: number } }>(`/admin/estoque/${input.variant}`, {
        method: "POST",
        body: { quantity: input.quantity },
      }),
    (result) => change(String(result.data.id), { stock: String(result.data.stock) }),
  );
  const addImage = useAction(
    (file: File) => {
      const body = new FormData();
      body.append("image", file);
      return api<{ data: { id: number; url: string } }>(`/admin/produtos/${product?.id}/fotos`, {
        method: "POST",
        body,
      });
    },
    ({ data }) => setProduct((p) => p && { ...p, images: [...p.images, data] }),
  );
  const removeImage = useAction((imageId: number) =>
    api(`/admin/produtos/${product?.id}/fotos/${imageId}`, { method: "DELETE" }).then(() =>
      setProduct((p) => p && { ...p, images: p.images.filter((image) => image.id !== imageId) }),
    ),
  );
  const failure =
    problem || (save.error ?? stock.error ?? addImage.error ?? removeImage.error)?.message;

  const submit = (form: FormData) => {
    const texts = rows.flatMap((row) => [row.price, ...[row.promo, row.cost].filter(Boolean)]);
    if (texts.some((text) => parseMoney(text) === null)) {
      setProblem("Informe os valores no formato 199,90.");
      return;
    }
    setProblem("");
    const text = Object.fromEntries(form);
    save.mutate({
      ...text,
      brand_id: text["brand_id"] || null,
      ...Object.fromEntries(SIZES.map(([name]) => [name, text[name] || null])),
      featured: form.has("featured"),
      variants: rows.map((row) => ({
        id: row.id ?? null,
        name: row.name,
        sku: row.sku || null,
        barcode: row.barcode || null,
        price_cents: parseMoney(row.price),
        promo_price_cents: row.promo ? parseMoney(row.promo) : null,
        promo_starts_at: toIso(row.starts),
        promo_ends_at: toIso(row.ends),
        ...(canCost && { cost_cents: row.cost ? parseMoney(row.cost) : null }),
        min_stock: Number(row.min),
        active: row.active,
        ...(row.id ? {} : { stock: Number(row.stock) }),
      })),
    });
  };

  return (
    <div className="max-w-4xl space-y-6">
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
          submit(new FormData(event.currentTarget));
        }}
      >
        <Field label="Nome do produto" name="name" defaultValue={product?.name} required />
        <Field
          label="Resumo (opcional)"
          name="summary"
          maxLength={255}
          defaultValue={product?.summary ?? ""}
          hint="Aparece no topo da página e nos buscadores."
        />
        <TextArea
          label="Descrição"
          name="description"
          defaultValue={product?.description}
          required
          minLength={10}
          rows={6}
        />
        <div
          key={groups ? "pronto" : "carregando"}
          className="grid grid-cols-1 gap-5 sm:grid-cols-3"
        >
          <Select
            label="Categoria"
            name="category_id"
            defaultValue={product?.category_id ?? ""}
            required
          >
            <option value="" disabled>
              Escolha
            </option>
            {groups?.data.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </Select>
          <Select label="Marca" name="brand_id" defaultValue={product?.brand_id ?? ""}>
            <option value="">Sem marca</option>
            {groups?.brands.map((brand) => (
              <option key={brand.id} value={brand.id}>
                {brand.name}
              </option>
            ))}
          </Select>
          <Select label="Situação" name="status" defaultValue={product?.status ?? "rascunho"}>
            <option value="rascunho">Rascunho</option>
            <option value="ativo">À venda</option>
            <option value="arquivado">Arquivado</option>
          </Select>
        </div>
        <div className="grid grid-cols-2 gap-5 sm:grid-cols-4">
          {SIZES.map(([name, label]) => (
            <Field
              key={name}
              label={label}
              name={name}
              type="number"
              min={1}
              defaultValue={product?.[name] ?? ""}
            />
          ))}
        </div>
        <Check
          label="Mostrar em destaque na página inicial"
          name="featured"
          defaultChecked={product?.featured}
        />
        <fieldset className="space-y-4">
          <legend className="mb-2 text-sm font-semibold text-foreground">
            Opções, preço e estoque
          </legend>
          {rows.map((row) => {
            const input = (field: keyof Row, label: string, extra: object = {}) => (
              <Field
                label={label}
                value={String(row[field])}
                onChange={(event) => change(row.key, { [field]: event.target.value })}
                {...extra}
              />
            );
            const decimal = { inputMode: "decimal", placeholder: "199,90" };
            return (
              <div key={row.key} className="space-y-4 rounded-2xl border border-border p-4">
                <div className="grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
                  {input("name", "Opção", { required: true, placeholder: "Cor ou tamanho" })}
                  {input("sku", "SKU", { maxLength: 60, placeholder: "Código interno" })}
                  {input("price", "Preço (R$)", { ...decimal, required: true })}
                  {row.id ? (
                    <div className="text-sm">
                      <span className="mb-1.5 block text-muted-foreground">
                        Estoque: {row.stock}
                      </span>
                      {canStock && (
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
                      )}
                    </div>
                  ) : (
                    input("stock", "Estoque", { type: "number", min: 0 })
                  )}
                </div>
                <details>
                  <summary className="cursor-pointer text-sm text-muted-foreground hover:text-foreground">
                    Promoção, {canCost && "custo, "}estoque mínimo e código de barras
                  </summary>
                  <div className="mt-4 grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
                    {input("promo", "Preço promocional (R$)", decimal)}
                    {input("starts", "Início da promoção", { type: "datetime-local" })}
                    {input("ends", "Fim da promoção", { type: "datetime-local" })}
                    {canCost && input("cost", "Custo (R$)", decimal)}
                    {input("min", "Estoque mínimo", { type: "number", min: 0 })}
                    {input("barcode", "Código de barras", {
                      inputMode: "numeric",
                      pattern: "\\d{8,14}",
                    })}
                  </div>
                </details>
                {row.id ? (
                  <Check
                    label="Disponível"
                    checked={row.active}
                    onChange={(event) => change(row.key, { active: event.target.checked })}
                  />
                ) : (
                  rows.length > 1 && (
                    <button
                      type="button"
                      className="text-sm text-muted-foreground hover:text-destructive"
                      onClick={() => setRows((all) => all.filter((item) => item.key !== row.key))}
                    >
                      Remover opção
                    </button>
                  )
                )}
              </div>
            );
          })}
          <button
            type="button"
            className={secondaryButton}
            onClick={() => setRows((all) => [...all, emptyRow("")])}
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
                  className="mt-1 text-xs text-muted-foreground hover:text-destructive"
                  onClick={() => removeImage.mutate(image.id)}
                >
                  Remover foto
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
