import { useEffect, useRef, useState } from "react";
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { api, ApiError } from "@/lib/api";
import { registerPasswordGate } from "@/lib/password-gate";
import { Field, primaryButton } from "./ui";

/** Janela que pede a senha antes de ações sensíveis. */
export function PasswordGate() {
  const resolver = useRef<((confirmed: boolean) => void) | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    registerPasswordGate((resolve) => {
      resolver.current = resolve;
      setError("");
      setOpen(true);
    });
    return () => registerPasswordGate(undefined);
  }, []);

  const finish = (confirmed: boolean) => {
    setOpen(false);
    resolver.current?.(confirmed);
    resolver.current = null;
  };

  return (
    <Dialog open={open} onOpenChange={(next) => !next && finish(false)}>
      <DialogContent className="max-w-sm">
        <DialogTitle>Confirme sua senha</DialogTitle>
        <DialogDescription>Esta ação é sensível e precisa da sua senha.</DialogDescription>
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const password = new FormData(event.currentTarget).get("password");
            setBusy(true);
            api("/conta/confirmar-senha", { method: "POST", body: { password } })
              .then(
                () => finish(true),
                (reason: unknown) =>
                  setError(reason instanceof ApiError ? reason.message : "Tente novamente."),
              )
              .finally(() => setBusy(false));
          }}
        >
          <Field
            label="Senha"
            name="password"
            type="password"
            autoComplete="current-password"
            autoFocus
            required
            error={error}
          />
          <button type="submit" disabled={busy} className={`${primaryButton} w-full`}>
            Confirmar
          </button>
        </form>
      </DialogContent>
    </Dialog>
  );
}
