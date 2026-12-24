import { useState } from "react";
import { PagedList } from "@/components/market/PagedList";
import { Stars } from "@/components/market/ProductGrid";
import type { Banner as PublicBanner } from "@/lib/market";
import {
  Check,
  Field,
  primaryButton,
  secondaryButton,
  Select,
  Status,
  Thumb,
} from "@/components/market/ui";
import { dateTime, money, moneyInput, parseMoney } from "@/lib/api";
import { EditableList, Failure, toIso, toLocalInput, useCommand } from "./shared";

/** Formulário de um cadastro simples: valida, envia e fecha. */
function RecordForm({
  path,
  id,
  method,
  build,
  close,
  children,
}: {
  path: string;
  id: number | undefined;
  method?: "POST";
  /** Monta o corpo; devolve um texto quando algo está errado. */
  build: (form: FormData) => object | string;
  close: () => void;
  children: React.ReactNode;
}) {
  const command = useCommand();
  const [problem, setProblem] = useState("");
  return (
    <form
      className="space-y-5"
      onSubmit={(event) => {
        event.preventDefault();
        const body = build(new FormData(event.currentTarget));
        setProblem(typeof body === "string" ? body : "");
        if (typeof body !== "string")
          command.mutate(
            { path: id ? `${path}/${id}` : path, method: method ?? (id ? "PUT" : "POST"), body },
            { onSuccess: close },
          );
      }}
    >
      {children}
      <Failure error={problem ? { message: problem } : command.error} />
      <div className="flex gap-3">
        <button type="submit" className={primaryButton} disabled={command.isPending}>
          Salvar
        </button>
        <button type="button" className={secondaryButton} onClick={close}>
          Fechar
        </button>
      </div>
    </form>
  );
}

const MONEY_HELP = "Informe os valores no formato 199,90.";
/** Valor opcional: vazio vira null e texto inválido vira undefined. */
const optional = (form: FormData, name: string): number | null | undefined => {
  const text = String(form.get(name) ?? "").trim();
  return text ? (parseMoney(text) ?? undefined) : null;
};
const active = (on: boolean) => (
  <span className={on ? "text-success" : "text-destructive"}>{on ? "Ativo" : "Inativo"}</span>
);

type Coupon = {
  id: number;
  code: string;
  type: string;
  value: number;
  min_items_cents: number;
  max_uses: number | null;
  max_uses_per_customer: number | null;
  uses: number;
  starts_at: string | null;
  ends_at: string | null;
  active: boolean;
  announced: boolean;
};

export function Coupons() {
  const describe = (coupon: Coupon) =>
    coupon.type === "percentual"
      ? `${coupon.value}% de desconto`
      : coupon.type === "valor"
        ? `${money(coupon.value)} de desconto`
        : "Entrega grátis";
  return (
    <EditableList<Coupon>
      path="/admin/cupons"
      empty="Nenhum cupom."
      createLabel="Novo cupom"
      form={(coupon, close) => <CouponForm key={coupon?.id} coupon={coupon} close={close} />}
    >
      {(coupon) => (
        <>
          <p className="font-mono text-foreground">{coupon.code}</p>
          <p className="text-xs text-muted-foreground">
            {describe(coupon)} · {coupon.uses}
            {coupon.max_uses && ` de ${coupon.max_uses}`} usos
            {coupon.ends_at && ` · até ${dateTime(coupon.ends_at)}`} · {active(coupon.active)}
          </p>
        </>
      )}
    </EditableList>
  );
}

function CouponForm({ coupon, close }: { coupon: Coupon | null; close: () => void }) {
  const [type, setType] = useState(coupon?.type ?? "percentual");
  return (
    <RecordForm
      path="cupons"
      id={coupon?.id}
      close={close}
      build={(form) => {
        const value =
          type === "percentual"
            ? Number(form.get("value"))
            : type === "valor"
              ? optional(form, "value")
              : 0;
        const min = optional(form, "min");
        if (value === undefined || min === undefined) return MONEY_HELP;
        return {
          code: form.get("code"),
          type,
          value: type === "frete" ? null : value,
          min_items_cents: min,
          max_uses: form.get("max_uses") || null,
          max_uses_per_customer: form.get("max_uses_per_customer") || null,
          starts_at: toIso(form.get("starts_at")),
          ends_at: toIso(form.get("ends_at")),
          active: form.has("active"),
          announced: form.has("announced"),
        };
      }}
    >
      <div className="grid gap-5 sm:grid-cols-3">
        <Field label="Código" name="code" defaultValue={coupon?.code} required maxLength={30} />
        <Select label="Tipo" value={type} onChange={(event) => setType(event.target.value)}>
          <option value="percentual">Porcentagem</option>
          <option value="valor">Valor fixo</option>
          <option value="frete">Entrega grátis</option>
        </Select>
        {type !== "frete" && (
          <Field
            key={type}
            label={type === "percentual" ? "Desconto (%)" : "Desconto (R$)"}
            name="value"
            required
            inputMode="decimal"
            defaultValue={
              coupon?.type !== type
                ? ""
                : type === "percentual"
                  ? coupon.value
                  : moneyInput(coupon.value)
            }
          />
        )}
        <Field
          label="Compra mínima (R$)"
          name="min"
          inputMode="decimal"
          defaultValue={coupon?.min_items_cents ? moneyInput(coupon.min_items_cents) : ""}
        />
        <Field
          label="Limite de usos"
          name="max_uses"
          type="number"
          min={1}
          defaultValue={coupon?.max_uses ?? ""}
        />
        <Field
          label="Usos por cliente (vazio = sem limite)"
          name="max_uses_per_customer"
          type="number"
          min={1}
          defaultValue={coupon?.max_uses_per_customer ?? ""}
        />
        <Check label="Ativo" name="active" defaultChecked={coupon?.active ?? true} />
        <Check
          label="Anunciar no topo do site"
          name="announced"
          defaultChecked={coupon?.announced ?? false}
        />
        <Field
          label="Começa em"
          name="starts_at"
          type="datetime-local"
          defaultValue={toLocalInput(coupon?.starts_at ?? null)}
        />
        <Field
          label="Termina em"
          name="ends_at"
          type="datetime-local"
          defaultValue={toLocalInput(coupon?.ends_at ?? null)}
        />
      </div>
    </RecordForm>
  );
}

type Method = {
  id: number;
  name: string;
  states: string[] | null;
  price_cents: number;
  free_above_cents: number | null;
  days: number;
  active: boolean;
};

export function Shipping() {
  return (
    <>
      <p className="mb-4 max-w-2xl text-sm text-muted-foreground">
        O cliente vê as formas de entrega que atendem o estado dele. Sem nenhuma forma ativa, não é
        possível comprar.
      </p>
      <EditableList<Method>
        path="/admin/entregas"
        empty="Cadastre a primeira forma de entrega para começar a vender."
        createLabel="Nova forma de entrega"
        form={(method, close) => (
          <RecordForm
            key={method?.id}
            path="entregas"
            id={method?.id}
            close={close}
            build={(form) => {
              const price = optional(form, "price");
              const free = optional(form, "free");
              if (typeof price !== "number" || free === undefined) return MONEY_HELP;
              const states = String(form.get("states"))
                .toUpperCase()
                .match(/[A-Z]{2}/g);
              return {
                name: form.get("name"),
                states: states && [...new Set(states)],
                price_cents: price,
                free_above_cents: free,
                days: form.get("days"),
                active: form.has("active"),
              };
            }}
          >
            <div className="grid gap-5 sm:grid-cols-3">
              <Field label="Nome" name="name" defaultValue={method?.name} required maxLength={60} />
              <Field
                label="Preço (R$)"
                name="price"
                inputMode="decimal"
                required
                defaultValue={method ? moneyInput(method.price_cents) : ""}
              />
              <Field
                label="Prazo em dias"
                name="days"
                type="number"
                min={1}
                max={120}
                required
                defaultValue={method?.days ?? ""}
              />
              <Field
                label="Estados atendidos"
                name="states"
                placeholder="DF, GO"
                hint="Vazio atende o Brasil todo."
                defaultValue={method?.states?.join(", ") ?? ""}
              />
              <Field
                label="Grátis acima de (R$)"
                name="free"
                inputMode="decimal"
                hint="Vazio não oferece entrega grátis."
                defaultValue={
                  method?.free_above_cents == null ? "" : moneyInput(method.free_above_cents)
                }
              />
              <Check label="Ativo" name="active" defaultChecked={method?.active ?? true} />
            </div>
          </RecordForm>
        )}
      >
        {(method) => (
          <>
            <p className="text-foreground">{method.name}</p>
            <p className="text-xs text-muted-foreground">
              {method.states?.length ? method.states.join(", ") : "Brasil todo"} ·{" "}
              {money(method.price_cents)} · até {method.days} dias
              {method.free_above_cents !== null &&
                ` · grátis acima de ${money(method.free_above_cents)}`}{" "}
              · {active(method.active)}
            </p>
          </>
        )}
      </EditableList>
    </>
  );
}

type Banner = PublicBanner & { active: boolean };

export function Banners() {
  const command = useCommand();
  return (
    <>
      <Failure error={command.error} />
      <EditableList<Banner>
        path="/admin/banners"
        empty="Nenhum banner."
        createLabel="Novo banner"
        form={(banner, close) => (
          <RecordForm
            key={banner?.id}
            path="banners"
            id={banner?.id}
            method="POST"
            close={close}
            build={(form) => {
              const image = form.get("image");
              if (image instanceof File && image.size === 0) form.delete("image");
              form.set("active", form.has("active") ? "1" : "0");
              return form;
            }}
          >
            <Field
              label="Título"
              name="title"
              defaultValue={banner?.title}
              required
              maxLength={100}
            />
            <Field
              label="Texto (opcional)"
              name="subtitle"
              defaultValue={banner?.subtitle ?? ""}
              maxLength={200}
            />
            <Field
              label="Página que abre"
              name="link"
              defaultValue={banner?.link ?? "/"}
              required
              hint="Um endereço do próprio site, como /loja?categoria=games."
            />
            <Field
              label="Imagem"
              name="image"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              hint="JPG, PNG ou WebP, até 5 MB."
            />
            <Check label="Ativo" name="active" defaultChecked={banner?.active ?? true} />
          </RecordForm>
        )}
      >
        {(banner) => (
          <div className="flex items-center gap-4">
            <Thumb src={banner.image} className="h-14 w-24 shrink-0" />
            <div>
              <p className="text-foreground">{banner.title}</p>
              <p className="text-xs text-muted-foreground">
                {banner.link} · {active(banner.active)}{" "}
                <button
                  type="button"
                  className="ml-2 underline hover:text-destructive"
                  onClick={() =>
                    window.confirm("Excluir este banner?") &&
                    command.mutate({ path: `banners/${banner.id}`, method: "DELETE" })
                  }
                >
                  Excluir
                </button>
              </p>
            </div>
          </div>
        )}
      </EditableList>
    </>
  );
}

export function Reviews() {
  const command = useCommand();
  return (
    <>
      <Failure error={command.error} />
      <PagedList<{
        id: number;
        rating: number;
        comment: string | null;
        status: string;
        user: { name: string };
        product: { name: string };
      }>
        path="/admin/avaliacoes"
        empty="Nenhuma avaliação."
      >
        {(review) => (
          <div className="flex flex-wrap items-start justify-between gap-4 text-sm">
            <div className="min-w-0 flex-1">
              <p className="text-base text-foreground">{review.product.name}</p>
              <p className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                <Stars value={review.rating} /> {review.user.name}
              </p>
              {review.comment && <p className="mt-2 text-muted-foreground">{review.comment}</p>}
            </div>
            <div className="flex items-center gap-2">
              <Status value={review.status} />
              {["publicada", "oculta"]
                .filter((status) => status !== review.status)
                .map((status) => (
                  <button
                    key={status}
                    type="button"
                    className={secondaryButton}
                    onClick={() =>
                      command.mutate({
                        path: `avaliacoes/${review.id}`,
                        method: "PUT",
                        body: { status },
                      })
                    }
                  >
                    {status === "publicada" ? "Publicar" : "Ocultar"}
                  </button>
                ))}
            </div>
          </div>
        )}
      </PagedList>
    </>
  );
}
