import { useState, type ReactNode } from "react";
import { Field, fieldError, Notice, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction, type User } from "@/lib/market";

/** Login com senha e, para quem usa, o código do autenticador. */
export function LoginForm({
  onDone,
  children,
}: {
  onDone: (user: User) => void;
  children?: ReactNode;
}) {
  const [mfa, setMfa] = useState(false);
  const login = useAction(
    (body: unknown) =>
      api<{ user?: User; mfa_required?: true }>("/entrar", { method: "POST", body }),
    (result) => (result.user ? onDone(result.user) : setMfa(true)),
  );
  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        login.mutate(Object.fromEntries(new FormData(event.currentTarget)));
      }}
    >
      {children}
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
  );
}
