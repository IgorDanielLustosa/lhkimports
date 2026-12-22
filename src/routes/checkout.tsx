import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { Addresses } from "@/components/market/Addresses";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import { Totals } from "@/components/market/Totals";
import { Notice, Panel, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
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
  const { data: cart, error } = useCart();
  const [address, setAddress] = useState<number>();
  // A mesma chave em toda a tela: clicar duas vezes não cria dois pedidos.
  const [key] = useState(() => crypto.randomUUID());
  const place = useAction(
    () =>
      api<{ data: { id: string; payment_url: string | null } }>("/pedidos", {
        method: "POST",
        body: { address_id: address, idempotency_key: key, total_cents: cart?.total_cents },
      }),
    ({ data }) => {
      if (data.payment_url) window.location.assign(data.payment_url);
      else void navigate({ to: "/pedido/$id", params: { id: data.id } });
    },
  );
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
    <div className="grid items-start gap-6 lg:grid-cols-[1fr_340px]">
      <Panel title="Endereço de entrega">
        <Addresses selected={address} onSelect={setAddress} />
      </Panel>
      <Panel title="Resumo" className="lg:sticky lg:top-28">
        <Totals cart={cart} />
        <button
          type="button"
          disabled={!address || place.isPending}
          onClick={() => place.mutate(undefined)}
          className={`${primaryButton} mt-5 w-full`}
        >
          {place.isPending ? "Criando pedido…" : "Ir para o pagamento"}
        </button>
        <p className="mt-3 text-xs text-muted-foreground">
          {address
            ? "O pagamento é feito no ambiente do provedor. Não vemos nem guardamos os dados do cartão."
            : "Escolha ou cadastre um endereço para continuar."}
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
