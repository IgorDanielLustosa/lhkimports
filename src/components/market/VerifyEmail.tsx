import { api } from "@/lib/api";
import { useAction } from "@/lib/market";
import { Notice, secondaryButton } from "./ui";

export function VerifyEmail() {
  const resend = useAction(() => api<{ message: string }>("/email/reenviar", { method: "POST" }));
  return (
    <div className="max-w-xl space-y-4">
      <Notice>Confirme seu e-mail para comprar e vender. Enviamos um link no cadastro.</Notice>
      {resend.data ? (
        <p className="text-sm text-muted-foreground">{resend.data.message}</p>
      ) : (
        <button
          type="button"
          className={secondaryButton}
          disabled={resend.isPending}
          onClick={() => resend.mutate(undefined)}
        >
          Reenviar e-mail
        </button>
      )}
      {resend.error && <Notice tone="error">{resend.error.message}</Notice>}
    </div>
  );
}
