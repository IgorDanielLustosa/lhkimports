import { createFileRoute } from "@tanstack/react-router";
import { PageTitle, Shell } from "@/components/market/Shell";
import { Field, Notice, Panel, primaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction } from "@/lib/market";

export const Route = createFileRoute("/recuperar-senha")({
  head: () => ({
    meta: [{ title: "Recuperar senha | LHK Imports" }, { name: "robots", content: "noindex" }],
  }),
  component: Recuperar,
});

function Recuperar() {
  const send = useAction((email: unknown) =>
    api<{ message: string }>("/senha/esqueci", { method: "POST", body: { email } }),
  );
  return (
    <Shell>
      <div className="mx-auto max-w-md">
        <PageTitle>Recuperar senha</PageTitle>
        <Panel>
          {send.data ? (
            <Notice>{send.data.message}</Notice>
          ) : (
            <form
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault();
                send.mutate(new FormData(event.currentTarget).get("email"));
              }}
            >
              <Field label="E-mail da conta" name="email" type="email" required />
              {send.error && <Notice tone="error">{send.error.message}</Notice>}
              <button type="submit" disabled={send.isPending} className={`${primaryButton} w-full`}>
                Enviar link
              </button>
            </form>
          )}
        </Panel>
      </div>
    </Shell>
  );
}
