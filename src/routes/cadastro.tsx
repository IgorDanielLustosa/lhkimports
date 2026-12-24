import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { PageTitle, Shell } from "@/components/market/Shell";
import { CpfField, PhoneField } from "@/components/market/ContactFields";
import { VerifyEmail } from "@/components/market/VerifyEmail";
import { Field, fieldError, Notice, Panel, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction } from "@/lib/market";

export const Route = createFileRoute("/cadastro")({
  head: () => ({
    meta: [{ title: "Criar conta | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: Cadastro,
});

function Cadastro() {
  const navigate = useNavigate();
  // Só na memória desta página, até o código ser confirmado.
  const [account, setAccount] = useState({ email: "", password: "" });
  const register = useAction((body: unknown) =>
    api<{ message: string }>("/cadastro", { method: "POST", body }),
  );

  return (
    <Shell>
      <div className="mx-auto max-w-md">
        <PageTitle>{register.data ? "Confirme seu e-mail" : "Criar conta"}</PageTitle>
        <Panel>
          {register.data ? (
            <VerifyEmail
              email={account.email}
              password={account.password}
              onDone={() => void navigate({ to: "/entrar", search: { verificado: 1 } })}
            />
          ) : (
            <form
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                const data = new FormData(event.currentTarget);
                setAccount({
                  email: String(data.get("email")).trim(),
                  password: String(data.get("password")),
                });
                register.mutate(Object.fromEntries(data));
              }}
            >
              <Field
                label="Nome"
                name="name"
                autoComplete="name"
                required
                error={fieldError(register.error, "name")}
              />
              <Field
                label="E-mail"
                name="email"
                type="email"
                autoComplete="email"
                required
                error={fieldError(register.error, "email")}
              />
              <PhoneField label="Telefone com DDD (opcional)" error={register.error} />
              <CpfField
                label="CPF (opcional)"
                hint="Só é preciso para usar cupom. Guardado com criptografia."
                error={register.error}
              />
              <Field
                label="Senha"
                name="password"
                type="password"
                autoComplete="new-password"
                minLength={12}
                required
                hint="Pelo menos 12 caracteres. Uma frase funciona bem."
                error={fieldError(register.error, "password")}
              />
              <Field
                label="Repita a senha"
                name="password_confirmation"
                type="password"
                autoComplete="new-password"
                required
              />
              {register.error && Object.keys(register.error.errors).length === 0 && (
                <Notice tone="error">{register.error.message}</Notice>
              )}
              <button
                type="submit"
                disabled={register.isPending}
                className={`${primaryButton} w-full`}
              >
                Criar conta
              </button>
              <p className="text-xs text-muted-foreground">
                Ao criar a conta, você concorda com os{" "}
                <Link to="/termos-de-uso" className="underline">
                  Termos de Uso
                </Link>{" "}
                e a{" "}
                <Link to="/politica-de-privacidade" className="underline">
                  Política de Privacidade
                </Link>
                .
              </p>
            </form>
          )}
        </Panel>
      </div>
    </Shell>
  );
}
