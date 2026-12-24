import { api } from "@/lib/api";
import { useAction } from "@/lib/market";
import { Field, fieldError, Notice, primaryButton, secondaryButton } from "./ui";

/** Confirma a conta com o código enviado por e-mail. */
export function VerifyEmail({
  email,
  password,
  onDone,
}: {
  email: string;
  /** Logo após o cadastro, ainda sem sessão: prova que quem confirma é quem criou a senha. */
  password?: string;
  onDone?: () => void;
}) {
  const confirm = useAction(
    (code: string) =>
      api<{ message: string }>("/email/confirmar", {
        method: "POST",
        body: { email, code, password },
      }),
    onDone,
  );
  const resend = useAction(() =>
    api<{ message: string }>("/email/reenviar", { method: "POST", body: { email } }),
  );
  const codeError = fieldError(confirm.error, "code");
  return (
    <div className="max-w-xl space-y-4">
      <Notice>
        Para liberar sua conta, digite o código de 6 dígitos que enviamos para{" "}
        <strong className="break-all">{email}</strong>.
      </Notice>
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          const code = String(new FormData(event.currentTarget).get("code"));
          confirm.mutate(code.replace(/\D/g, ""));
        }}
      >
        <Field
          label="Código do e-mail"
          name="code"
          inputMode="numeric"
          autoComplete="one-time-code"
          maxLength={10}
          required
          hint="Vale por 15 minutos. Confira também a caixa de spam."
          error={codeError}
        />
        {confirm.error && !codeError && <Notice tone="error">{confirm.error.message}</Notice>}
        <div className="flex flex-wrap gap-3">
          <button type="submit" className={primaryButton} disabled={confirm.isPending}>
            {confirm.isPending ? "Conferindo…" : "Confirmar"}
          </button>
          <button
            type="button"
            className={secondaryButton}
            disabled={resend.isPending}
            onClick={() => resend.mutate(undefined)}
          >
            Enviar outro código
          </button>
        </div>
      </form>
      {resend.data && <p className="text-sm text-muted-foreground">{resend.data.message}</p>}
      {resend.error && <Notice tone="error">{resend.error.message}</Notice>}
    </div>
  );
}
