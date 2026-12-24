import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { ContactData } from "@/components/account/ContactData";
import { MfaQr, RecoveryCodes } from "@/components/account/mfa";
import { Addresses } from "@/components/market/Addresses";
import { PagedList } from "@/components/market/PagedList";
import { ProductGrid } from "@/components/market/ProductGrid";
import { PageTitle, RequireUser, Shell } from "@/components/market/Shell";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Status,
  Tabs,
} from "@/components/market/ui";
import { VerifyEmail } from "@/components/market/VerifyEmail";
import { api, dateTime, money, orderNumber } from "@/lib/api";
import {
  useAction,
  useApi,
  type Activation,
  type Order,
  type ProductCard,
  type User,
} from "@/lib/market";

const TABS = [
  { id: "pedidos", label: "Pedidos" },
  { id: "favoritos", label: "Favoritos" },
  { id: "enderecos", label: "Endereços" },
  { id: "dados", label: "Meus dados" },
  { id: "seguranca", label: "Segurança" },
];

export const Route = createFileRoute("/conta")({
  validateSearch: (raw: Record<string, unknown>): { aba?: string } => {
    const tab = TABS.find((item) => item.id === raw["aba"]);
    return tab ? { aba: tab.id } : {};
  },
  head: () => ({
    meta: [{ title: "Minha conta | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: () => (
    <Shell>
      <RequireUser>{(user) => <Account user={user} />}</RequireUser>
    </Shell>
  ),
});

function Account({ user }: { user: User }) {
  const { aba = "pedidos" } = Route.useSearch();
  const setTab = Route.useNavigate();
  const navigate = useNavigate();
  const client = useQueryClient();
  const { data: pending } = useApi<{ data: Activation | null }>(
    "/perfil/pendente",
    user.email_verified,
  );
  const logout = useAction(
    () => api("/sair", { method: "POST" }),
    () => {
      client.clear();
      void navigate({ to: "/" });
    },
  );
  return (
    <>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <PageTitle>Olá, {user.name.split(" ")[0]}</PageTitle>
        <button type="button" className={secondaryButton} onClick={() => logout.mutate(undefined)}>
          Sair
        </button>
      </div>
      {pending?.data && pending.data.status !== "pending_invitation" && (
        <div className="mb-6">
          <Notice>
            Falta pouco para ativar seu perfil de {pending.data.to}.{" "}
            <Link to="/ativar-acesso" className="underline">
              Continuar a ativação
            </Link>
          </Notice>
        </div>
      )}
      <Tabs
        // Telefone e CPF são da conta de cliente; a equipe continua como estava.
        items={TABS.filter((tab) => tab.id !== "dados" || user.role === "cliente")}
        current={aba}
        onChange={(id) => void setTab({ search: { aba: id }, replace: true })}
      />
      {aba === "seguranca" ? (
        <Security user={user} />
      ) : aba === "dados" && user.role === "cliente" ? (
        <ContactData />
      ) : aba === "enderecos" ? (
        <Panel className="max-w-3xl">
          <Addresses />
        </Panel>
      ) : !user.email_verified ? (
        <VerifyEmail email={user.email} />
      ) : aba === "favoritos" ? (
        <Favorites />
      ) : (
        <PagedList<Order> path="/pedidos" empty="Você ainda não fez pedidos.">
          {(order) => (
            <Link
              to="/pedido/$id"
              params={{ id: order.id }}
              className="flex flex-wrap items-center justify-between gap-3"
            >
              <span>
                <span className="block text-foreground">
                  {order.items.map((item) => item.product_name).join(", ")}
                </span>
                <span className="text-xs text-muted-foreground">
                  {orderNumber(order.id)} · {dateTime(order.created_at)}
                </span>
              </span>
              <span className="flex items-center gap-4">
                <span>{money(order.total_cents)}</span>
                <Status value={order.status} />
              </span>
            </Link>
          )}
        </PagedList>
      )}
    </>
  );
}

function Favorites() {
  const { data, error } = useApi<{ data: ProductCard[] }>("/favoritos");
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  if (data.data.length === 0)
    return (
      <p className="py-8 text-center text-sm text-muted-foreground">
        Os produtos que você salvar aparecem aqui.
      </p>
    );
  return <ProductGrid products={data.data} />;
}

function DeleteAccount() {
  const navigate = useNavigate();
  const client = useQueryClient();
  const remove = useAction(
    (body: unknown) => api("/conta/excluir", { method: "POST", body }),
    () => {
      client.clear();
      void navigate({ to: "/" });
    },
  );
  return (
    <Panel title="Excluir conta" className="lg:col-span-2">
      <form
        className="max-w-md space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          if (window.confirm("Excluir sua conta? Não é possível desfazer."))
            remove.mutate(Object.fromEntries(new FormData(event.currentTarget)));
        }}
      >
        <p className="text-sm text-muted-foreground">
          Apagamos nome, e-mail, endereços, carrinho e favoritos. Os registros das compras são
          mantidos pelo prazo exigido em lei.
        </p>
        <Field
          label="Confirme sua senha"
          name="password"
          type="password"
          autoComplete="current-password"
          required
        />
        {remove.error && <Notice tone="error">{remove.error.message}</Notice>}
        <button type="submit" className={secondaryButton} disabled={remove.isPending}>
          Excluir minha conta
        </button>
      </form>
    </Panel>
  );
}

function Security({ user }: { user: User }) {
  const password = useAction((body: unknown) =>
    api<{ message: string }>("/conta/senha", { method: "PUT", body }),
  );
  const { data: sessions } = useApi<{
    data: { device: string; ip: string | null; last_activity: string; current: boolean }[];
  }>("/conta/sessoes");
  const endSessions = useAction(() => api("/conta/sessoes", { method: "DELETE" }));

  return (
    <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
      {/* Cliente confirma só o e-mail; as duas etapas são da equipe. */}
      {(user.permissions.length > 0 || user.mfa) && <Mfa active={user.mfa} />}
      <Panel title="Trocar senha">
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const form = event.currentTarget;
            password.mutate(Object.fromEntries(new FormData(form)), {
              onSuccess: () => form.reset(),
            });
          }}
        >
          <Field
            label="Senha atual"
            name="password"
            type="password"
            autoComplete="current-password"
            required
            error={fieldError(password.error, "password")}
          />
          <Field
            label="Nova senha"
            name="new_password"
            type="password"
            autoComplete="new-password"
            minLength={12}
            required
            hint="Pelo menos 12 caracteres."
            error={fieldError(password.error, "new_password")}
          />
          <Field
            label="Repita a nova senha"
            name="new_password_confirmation"
            type="password"
            autoComplete="new-password"
            required
          />
          {password.data && <Notice>{password.data.message}</Notice>}
          <button type="submit" className={primaryButton} disabled={password.isPending}>
            Trocar senha
          </button>
        </form>
      </Panel>
      <Panel title="Onde sua conta está aberta" className="lg:col-span-2">
        <ul className="divide-y divide-border text-sm">
          {sessions?.data.map((session) => (
            <li key={session.device + session.last_activity} className="py-3">
              <p className="break-words text-foreground">{session.device}</p>
              <p className="text-xs text-muted-foreground">
                {session.current ? "Esta sessão" : dateTime(session.last_activity)} · {session.ip}
              </p>
            </li>
          ))}
        </ul>
        {(sessions?.data.length ?? 0) > 1 && (
          <button
            type="button"
            className={`${secondaryButton} mt-4`}
            onClick={() => endSessions.mutate(undefined)}
          >
            Encerrar as outras sessões
          </button>
        )}
      </Panel>
      {user.role === "cliente" && <DeleteAccount />}
    </div>
  );
}

function Mfa({ active }: { active: boolean }) {
  const [codes, setCodes] = useState<string[]>();
  const start = useAction(() =>
    api<{ secret: string; uri: string }>("/conta/mfa", { method: "POST" }),
  );
  const confirm = useAction(
    (code: unknown) =>
      api<{ recovery_codes: string[] }>("/conta/mfa/confirmar", { method: "POST", body: { code } }),
    (result) => setCodes(result.recovery_codes),
  );
  const disable = useAction(
    (body: unknown) => api("/conta/mfa/desativar", { method: "POST", body }),
    () => {
      setCodes(undefined);
      start.reset();
    },
  );
  const renew = useAction(
    (body: unknown) =>
      api<{ recovery_codes: string[] }>("/conta/mfa/codigos", { method: "POST", body }),
    (result) => setCodes(result.recovery_codes),
  );

  return (
    <Panel title="Verificação em duas etapas">
      {codes ? (
        <div className="space-y-4">
          <RecoveryCodes codes={codes} />
          <button type="button" className={secondaryButton} onClick={() => setCodes(undefined)}>
            Já guardei
          </button>
        </div>
      ) : active ? (
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const body = Object.fromEntries(new FormData(event.currentTarget));
            const submitter = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement;
            disable.reset();
            renew.reset();
            (submitter.value === "desativar" ? disable : renew).mutate(body);
          }}
        >
          <p className="text-sm text-muted-foreground">
            Ativa. Para trocar os códigos de recuperação ou desativar, informe a senha e o código do
            aplicativo.
          </p>
          <Field
            label="Senha"
            name="password"
            type="password"
            autoComplete="current-password"
            required
          />
          <Field label="Código" name="code" autoComplete="one-time-code" required />
          {(disable.error ?? renew.error) && (
            <Notice tone="error">{(disable.error ?? renew.error)?.message}</Notice>
          )}
          <div className="flex flex-wrap gap-3">
            <button
              type="submit"
              value="codigos"
              className={primaryButton}
              disabled={renew.isPending}
            >
              Gerar novos códigos
            </button>
            <button
              type="submit"
              value="desativar"
              className={secondaryButton}
              disabled={disable.isPending}
            >
              Desativar
            </button>
          </div>
        </form>
      ) : start.data ? (
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            confirm.mutate(new FormData(event.currentTarget).get("code"));
          }}
        >
          <MfaQr {...start.data} />
          <Field
            label="Código de 6 dígitos"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="\d{6}"
            required
            error={confirm.error?.message}
          />
          <button type="submit" className={primaryButton} disabled={confirm.isPending}>
            Ativar
          </button>
        </form>
      ) : (
        <div className="space-y-4">
          <p className="text-sm text-muted-foreground">
            Obrigatória para a equipe abrir o painel. Além da senha, pede um código do seu celular.
          </p>
          {start.error && <Notice tone="error">{start.error.message}</Notice>}
          <button
            type="button"
            className={primaryButton}
            disabled={start.isPending}
            onClick={() => start.mutate(undefined)}
          >
            Configurar
          </button>
        </div>
      )}
    </Panel>
  );
}
