import { createFileRoute, Link } from "@tanstack/react-router";
import { useEffect, useState } from "react";
import { PageTitle, Shell } from "@/components/market/Shell";
import { Field, Notice, Panel, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction } from "@/lib/market";

export const Route = createFileRoute("/redefinir-senha")({
  head: () => ({
    meta: [
      { title: "Nova senha | LHK Imports" },
      { name: "robots", content: "noindex" },
      { name: "referrer", content: "no-referrer" },
    ],
  }),
  component: Redefinir,
});

function Redefinir() {
  const [link, setLink] = useState<{ token: string; email: string }>();
  useEffect(() => {
    const params = new URLSearchParams(window.location.hash.slice(1));
    const token = params.get("token");
    const email = params.get("email");
    if (token && email) setLink({ token, email });
    // Tira o token do endereço e do histórico.
    window.history.replaceState(window.history.state, "", window.location.pathname);
  }, []);
  const reset = useAction((body: object) =>
    api<{ message: string }>("/senha/redefinir", { method: "POST", body: { ...link, ...body } }),
  );
  return (
    <Shell>
      <div className="mx-auto max-w-md">
        <PageTitle>Nova senha</PageTitle>
        <Panel>
          {reset.data ? (
            <div className="space-y-5">
              <Notice>{reset.data.message}</Notice>
              <Link to="/entrar" className={`${primaryButton} w-full`}>
                Entrar
              </Link>
            </div>
          ) : !link ? (
            <Notice tone="error">
              Link inválido ou incompleto.{" "}
              <Link to="/recuperar-senha" className="underline">
                Peça um novo
              </Link>
              .
            </Notice>
          ) : (
            <form
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                reset.mutate(Object.fromEntries(new FormData(event.currentTarget)));
              }}
            >
              <Field
                label="Nova senha"
                name="password"
                type="password"
                autoComplete="new-password"
                minLength={12}
                required
                hint="Pelo menos 12 caracteres."
              />
              <Field
                label="Repita a senha"
                name="password_confirmation"
                type="password"
                autoComplete="new-password"
                required
              />
              {reset.error && <Notice tone="error">{reset.error.message}</Notice>}
              <button
                type="submit"
                disabled={reset.isPending}
                className={`${primaryButton} w-full`}
              >
                Salvar nova senha
              </button>
            </form>
          )}
        </Panel>
      </div>
    </Shell>
  );
}
