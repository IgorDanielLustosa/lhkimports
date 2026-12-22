import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { PageTitle, Shell } from "@/components/market/Shell";
import { Field, fieldError, Notice, Panel, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction, type User } from "@/lib/market";

export const Route = createFileRoute("/entrar")({
  validateSearch: (raw: Record<string, unknown>): { verificado?: 1 } =>
    Number(raw["verificado"]) === 1 ? { verificado: 1 } : {},
  head: () => ({
    meta: [{ title: "Entrar | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: Entrar,
});

function Entrar() {
  const { verificado } = Route.useSearch();
  const navigate = useNavigate();
  const [mfa, setMfa] = useState(false);
  const login = useAction(
    (body: unknown) =>
      api<{ user?: User; mfa_required?: true }>("/entrar", { method: "POST", body }),
    (result) => {
      if (result.mfa_required) return setMfa(true);
      // A equipe só abre o painel depois de ativar as duas etapas.
      const setup = result.user?.permissions.length && !result.user.mfa;
      void navigate({ to: "/conta", search: setup ? { aba: "seguranca" } : {} });
    },
  );

  return (
    <Shell>
      <div className="mx-auto max-w-md">
        <PageTitle>Entrar</PageTitle>
        <Panel>
          <form
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              login.mutate(Object.fromEntries(new FormData(event.currentTarget)));
            }}
          >
            {verificado && (
              <Notice>E-mail confirmado. Sua conta está liberada, agora é só entrar.</Notice>
            )}
            <Field label="E-mail" name="email" type="email" autoComplete="email" required />
            <Field
              label="Senha"
              name="password"
              type="password"
              autoComplete="current-password"
              required
            />
            {mfa && (
              <Field
                label="Código de verificação"
                name="code"
                autoComplete="one-time-code"
                autoFocus
                required
                hint="Código do aplicativo ou um código de recuperação."
                error={fieldError(login.error, "code")}
              />
            )}
            {login.error && !fieldError(login.error, "code") && (
              <Notice tone="error">{login.error.message}</Notice>
            )}
            <button type="submit" disabled={login.isPending} className={`${primaryButton} w-full`}>
              {login.isPending ? "Entrando…" : "Entrar"}
            </button>
          </form>
          <div className="mt-6 flex justify-between text-sm">
            <Link to="/cadastro" className="text-gold hover:underline">
              Criar conta
            </Link>
            <Link to="/recuperar-senha" className="text-muted-foreground hover:text-foreground">
              Esqueci minha senha
            </Link>
          </div>
        </Panel>
      </div>
    </Shell>
  );
}
