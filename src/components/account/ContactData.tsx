import { useState } from "react";
import { CpfField, PhoneField } from "@/components/market/ContactFields";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
} from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction, useApi } from "@/lib/market";

type Contact = {
  phone: string | null;
  phone_verified: boolean;
  mobile: boolean;
  cpf: string | null;
  /** Vazio enquanto SMS e WhatsApp estiverem desativados no painel. */
  channels: { id: string; label: string }[];
};

/** Telefone e CPF do cliente. */
export function ContactData() {
  const { data, error } = useApi<{ data: Contact }>("/conta/dados");
  const save = useAction((body: unknown) => api("/conta/dados", { method: "PUT", body }));
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const contact = data.data;
  return (
    <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
      <Panel title="Meus dados">
        <form
          key={`${contact.phone}${contact.cpf}`}
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const cpf = String(form.get("cpf")).trim();
            // CPF em branco mantém o que está salvo; para apagar existe o botão.
            save.mutate({ phone: form.get("phone"), ...(cpf && { cpf }) });
          }}
        >
          <PhoneField
            label="Telefone com DDD (opcional)"
            defaultValue={contact.phone ?? ""}
            error={save.error}
          />
          <CpfField
            label="CPF (opcional)"
            hint={
              contact.cpf
                ? `Salvo: ${contact.cpf}. Deixe em branco para manter.`
                : "Só é preciso para usar cupom. Guardado com criptografia."
            }
            error={save.error}
          />
          {save.error && Object.keys(save.error.errors).length === 0 && (
            <Notice tone="error">{save.error.message}</Notice>
          )}
          {save.isSuccess && <Notice>Dados salvos.</Notice>}
          <div className="flex flex-wrap gap-3">
            <button type="submit" className={primaryButton} disabled={save.isPending}>
              Salvar
            </button>
            {contact.cpf && (
              <button
                type="button"
                className={secondaryButton}
                disabled={save.isPending}
                onClick={() => save.mutate({ cpf: null })}
              >
                Apagar CPF
              </button>
            )}
          </div>
        </form>
      </Panel>
      {contact.channels.length > 0 && contact.mobile && (
        <ConfirmPhone key={contact.phone} contact={contact} />
      )}
    </div>
  );
}

function ConfirmPhone({ contact }: { contact: Contact }) {
  const [sent, setSent] = useState(false);
  const send = useAction(
    (channel: string) => api("/conta/telefone/codigo", { method: "POST", body: { channel } }),
    () => setSent(true),
  );
  const confirm = useAction((code: string) =>
    api("/conta/telefone/confirmar", { method: "POST", body: { code } }),
  );
  if (contact.phone_verified)
    return (
      <Panel title="Telefone confirmado">
        <p className="text-sm text-muted-foreground">{contact.phone}</p>
      </Panel>
    );
  const codeError = fieldError(confirm.error, "code");
  return (
    <Panel title="Confirmar telefone">
      <div className="space-y-4">
        <p className="text-sm text-muted-foreground">
          Podemos enviar um código para {contact.phone}. É opcional: você pode comprar sem
          confirmar.
        </p>
        <div className="flex flex-wrap gap-3">
          {contact.channels.map((channel) => (
            <button
              key={channel.id}
              type="button"
              className={secondaryButton}
              disabled={send.isPending}
              onClick={() => send.mutate(channel.id)}
            >
              Receber por {channel.label}
            </button>
          ))}
        </div>
        {send.error && <Notice tone="error">{send.error.message}</Notice>}
        {sent && (
          <form
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              confirm.mutate(
                String(new FormData(event.currentTarget).get("code")).replace(/\D/g, ""),
              );
            }}
          >
            <Field
              label="Código recebido"
              name="code"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={10}
              required
              error={codeError}
            />
            {confirm.error && !codeError && <Notice tone="error">{confirm.error.message}</Notice>}
            <button type="submit" className={primaryButton} disabled={confirm.isPending}>
              Confirmar telefone
            </button>
          </form>
        )}
      </div>
    </Panel>
  );
}
