import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { LoginForm } from "@/components/account/LoginForm";
import { PageTitle, Shell } from "@/components/market/Shell";
import { Notice, Panel } from "@/components/market/ui";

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

  return (
    <Shell>
      <div className="mx-auto max-w-md">
        <PageTitle>Entrar</PageTitle>
        <Panel>
          <LoginForm
            onDone={(user) => {
              // A equipe só abre o painel depois de ativar as duas etapas.
              const setup = user.permissions.length > 0 && !user.mfa;
              void navigate({ to: "/conta", search: setup ? { aba: "seguranca" } : {} });
            }}
          >
            {verificado && (
              <Notice>E-mail confirmado. Sua conta está liberada, agora é só entrar.</Notice>
            )}
          </LoginForm>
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
