import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { Addresses } from "@/components/market/Addresses";
import { CpfField } from "@/components/market/ContactFields";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import { Totals } from "@/components/market/Totals";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
} from "@/components/market/ui";
import { api, money } from "@/lib/api";
import { useAction, useCart } from "@/lib/market";

export const Route = createFileRoute("/checkout")({
  head: () => ({
    meta: [{ title: "Finalizar compra | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: () => (
    <Shell>
      <PageTitle>Finalizar compra</PageTitle>
      <RequireUser>{() => <CheckoutView />}</RequireUser>
    </Shell>
  ),
});

function CheckoutView() {
  const navigate = useNavigate();
  const [address, setAddress] = useState<number>();
  const [shipping, setShipping] = useState<number>();
  const [coupon, setCoupon] = useState("");
  const {
    data: cart,
    error,
    isPlaceholderData,
  } = useCart({ endereco: address, entrega: shipping, cupom: coupon });
  const ready = Boolean(address) && typeof cart?.shipping_cents === "number" && !isPlaceholderData;
  // A mesma chave em toda a tela: clicar duas vezes não cria dois pedidos.
  const [key] = useState(() => crypto.randomUUID());
  const place = useAction(
    () =>
      api<{ data: { id: string; payment_url: string | null } }>("/pedidos", {
        method: "POST",
        body: {
          address_id: address,
          shipping_id: shipping,
          coupon: cart?.coupon_error ? null : coupon || null,
          idempotency_key: key,
          total_cents: cart?.total_cents,
        },
      }),
    ({ data }) => {
      if (data.payment_url) window.location.assign(data.payment_url);
      else void navigate({ to: "/pedido/$id", params: { id: data.id } });
    },
  );
  const saveCpf = useAction((cpf: string) => api("/conta/dados", { method: "PUT", body: { cpf } }));
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (place.isSuccess) return <Notice>Pedido criado. Abrindo o pagamento…</Notice>;
  if (!cart) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  if (!cart.available)
    return (
      <Notice>
        Revise seu{" "}
        <Link to="/carrinho" className="underline">
          carrinho
        </Link>{" "}
        antes de continuar.
      </Notice>
    );

  return (
    <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[1fr_340px]">
      <div className="space-y-5">
        <Panel title="Endereço de entrega">
          <Addresses selected={address} onSelect={setAddress} />
        </Panel>
        {address && (
          <Panel title="Forma de entrega">
            {cart.shipping_options.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                {isPlaceholderData
                  ? "Calculando…"
                  : "Ainda não entregamos neste endereço. Fale com a gente pelo WhatsApp."}
              </p>
            ) : (
              <div className="space-y-3">
                {cart.shipping_options.map((option) => (
                  <label
                    key={option.id}
                    className="flex cursor-pointer items-center gap-3 rounded-xl border border-border p-4 text-sm"
                  >
                    <input
                      type="radio"
                      name="shipping"
                      className="accent-gold"
                      checked={shipping === option.id}
                      onChange={() => setShipping(option.id)}
                    />
                    <span className="flex-1">
                      <span className="block text-foreground">{option.name}</span>
                      <span className="text-muted-foreground">até {option.days} dias</span>
                    </span>
                    {option.price_cents === 0 ? "Grátis" : money(option.price_cents)}
                  </label>
                ))}
              </div>
            )}
          </Panel>
        )}
      </div>
      <Panel title="Resumo" className="lg:sticky lg:top-28">
        <Totals cart={cart} />
        <form
          className="mt-5 flex items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            setCoupon(String(new FormData(event.currentTarget).get("cupom") ?? "").trim());
          }}
        >
          <Field
            label="Cupom"
            name="cupom"
            maxLength={30}
            autoComplete="off"
            className="flex-1"
            error={cart.coupon_error ?? undefined}
          />
          <button type="submit" className={secondaryButton}>
            Aplicar
          </button>
        </form>
        {cart.coupon_needs_cpf && (
          <form
            className="mt-4 space-y-3"
            onSubmit={(event) => {
              event.preventDefault();
              saveCpf.mutate(String(new FormData(event.currentTarget).get("cpf")).trim());
            }}
          >
            <CpfField
              label="CPF"
              required
              hint="Só para usar cupom, uma vez por CPF. Fica salvo na sua conta com criptografia."
              error={saveCpf.error}
            />
            {saveCpf.error && !fieldError(saveCpf.error, "cpf") && (
              <Notice tone="error">{saveCpf.error.message}</Notice>
            )}
            <button type="submit" className={secondaryButton} disabled={saveCpf.isPending}>
              {saveCpf.isPending ? "Salvando…" : "Salvar CPF e usar cupom"}
            </button>
          </form>
        )}
        <button
          type="button"
          // Enquanto o CPF é salvo, o desconto ainda não entrou no total.
          disabled={!ready || place.isPending || saveCpf.isPending}
          onClick={() => place.mutate(undefined)}
          className={`${primaryButton} mt-5 w-full`}
        >
          {place.isPending ? "Criando pedido…" : "Ir para o pagamento"}
        </button>
        <p className="mt-3 text-xs text-muted-foreground">
          {ready
            ? "O pagamento é feito no ambiente do provedor. Não vemos nem guardamos os dados do cartão."
            : "Escolha o endereço e a forma de entrega para continuar."}
        </p>
        {place.error && (
          <div className="mt-4">
            <Notice tone="error">{place.error.message}</Notice>
          </div>
        )}
      </Panel>
    </div>
  );
}
