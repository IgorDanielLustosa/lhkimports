import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { PhoneField } from "@/components/market/ContactFields";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
  Select,
} from "@/components/market/ui";
import { api, type ApiError, dateTime } from "@/lib/api";
import { Failure, useCommand } from "./shared";

type Channel = {
  id: string;
  label: string;
  enabled: boolean;
  provider: string | null;
  tested: boolean;
  tested_at: string | null;
  providers: {
    id: string;
    label: string;
    fields: {
      name: string;
      label: string;
      hint: string;
      secret: boolean;
      saved: boolean;
      value: string | null;
    }[];
  }[];
};
type Limit = "minutes" | "attempts" | "resends";
type Settings = {
  limits: Record<Limit, number>;
  ranges: Record<Limit, { min: number; max: number }>;
  channels: Channel[];
};

const LIMITS: [Limit, string][] = [
  ["minutes", "Validade do código (minutos)"],
  ["attempts", "Tentativas por código"],
  ["resends", "Reenvios por hora"],
];

/** Confirmação de telefone dos clientes. Começa desativada e só liga por decisão de quem administra. */
export function ContactSettings() {
  const settings = useQuery<{ data: Settings }, ApiError>({
    queryKey: ["admin", "contato"],
    queryFn: () => api("/admin/contato"),
  });
  const limits = useCommand();
  if (settings.error) return <Failure error={settings.error} />;
  if (!settings.data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const current = settings.data.data;
  const active = current.channels.filter((channel) => channel.enabled);
  return (
    <div className="max-w-3xl space-y-6">
      <Notice>
        {active.length === 0
          ? "Os clientes confirmam só o e-mail. Nenhum SMS ou WhatsApp é enviado a eles."
          : `Ativo: ${active.map((channel) => channel.label).join(" e ")}. O cliente pode confirmar o telefone em Minha conta, sem ser obrigado.`}{" "}
        O cadastro da equipe não usa esta área.
      </Notice>
      {current.channels.map((channel) => (
        <ChannelPanel key={channel.id} channel={channel} />
      ))}
      <Panel title="Limites dos códigos">
        <form
          className="space-y-5"
          onSubmit={(event) => {
            event.preventDefault();
            limits.mutate({
              path: "contato",
              method: "PUT",
              body: Object.fromEntries(new FormData(event.currentTarget)),
            });
          }}
        >
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            {LIMITS.map(([name, label]) => (
              <Field
                key={name}
                name={name}
                label={label}
                type="number"
                min={current.ranges[name].min}
                max={current.ranges[name].max}
                defaultValue={current.limits[name]}
                required
                hint={`De ${current.ranges[name].min} a ${current.ranges[name].max}.`}
                error={fieldError(limits.error, name)}
              />
            ))}
          </div>
          <Failure error={limits.error} />
          {limits.isSuccess && <Notice>Limites salvos.</Notice>}
          <button type="submit" className={primaryButton} disabled={limits.isPending}>
            Salvar limites
          </button>
        </form>
      </Panel>
    </div>
  );
}

function ChannelPanel({ channel }: { channel: Channel }) {
  const [providerId, setProviderId] = useState(channel.provider ?? channel.providers[0]?.id ?? "");
  const [codeSent, setCodeSent] = useState(false);
  const save = useCommand();
  const test = useCommand();
  const check = useCommand();
  const toggle = useCommand();
  const provider = channel.providers.find((item) => item.id === providerId);
  const path = `contato/${channel.id}`;
  const problems = Object.keys(save.error?.errors ?? {}).length > 0;
  return (
    <Panel title={`Confirmação por ${channel.label}`}>
      <div className="flex flex-wrap items-center justify-between gap-4">
        <p className="text-sm">
          <span className={channel.enabled ? "text-success" : "text-muted-foreground"}>
            {channel.enabled ? "Ativada" : "Desativada"}
          </span>
          <span className="block text-xs text-muted-foreground">
            {channel.tested && channel.tested_at
              ? `Teste aprovado em ${dateTime(channel.tested_at)}.`
              : "Para ativar, salve as chaves e faça o teste de envio."}
          </span>
        </p>
        <button
          type="button"
          className={channel.enabled ? secondaryButton : primaryButton}
          disabled={toggle.isPending || (!channel.enabled && !channel.tested)}
          onClick={() => {
            if (
              channel.enabled ||
              window.confirm(
                `Ativar ${channel.label} para os clientes? Cada código enviado pode ser cobrado pelo provedor.`,
              )
            )
              toggle.mutate({
                path: `${path}/situacao`,
                method: "PUT",
                body: { enabled: !channel.enabled },
              });
          }}
        >
          {channel.enabled ? "Desativar" : "Ativar"} {channel.label}
        </button>
      </div>
      <Failure error={toggle.error} />
      <form
        className="mt-6 space-y-4 border-t border-border pt-6"
        autoComplete="off"
        onSubmit={(event) => {
          event.preventDefault();
          const form = event.currentTarget;
          const { provider: chosen, ...credentials } = Object.fromEntries(new FormData(form));
          save.mutate(
            { path, method: "PUT", body: { provider: chosen, credentials } },
            {
              onSuccess: () => {
                setCodeSent(false);
                form
                  .querySelectorAll<HTMLInputElement>("input[type=password]")
                  .forEach((input) => (input.value = ""));
              },
            },
          );
        }}
      >
        <Select
          label="Provedor"
          name="provider"
          value={providerId}
          onChange={(event) => setProviderId(event.target.value)}
        >
          {channel.providers.map((item) => (
            <option key={item.id} value={item.id}>
              {item.label}
            </option>
          ))}
        </Select>
        {provider?.fields.map((field) => (
          <Field
            key={providerId + field.name}
            name={field.name}
            label={field.label}
            type={field.secret ? "password" : "text"}
            autoComplete={field.secret ? "new-password" : "off"}
            maxLength={500}
            defaultValue={field.value ?? ""}
            required={!field.saved}
            hint={field.secret && field.saved ? "Salvo. Deixe em branco para manter." : field.hint}
            error={fieldError(save.error, `credentials.${field.name}`)}
          />
        ))}
        {!problems && <Failure error={save.error} />}
        {save.isSuccess && (
          <Notice>Chaves salvas. Salvar não ativa o envio: faça o teste e depois ative.</Notice>
        )}
        {channel.enabled && (
          <p className="text-xs text-muted-foreground">
            Trocar o provedor ou uma chave desativa o envio até um novo teste.
          </p>
        )}
        <button type="submit" className={secondaryButton} disabled={save.isPending}>
          Salvar chaves
        </button>
      </form>
      {channel.provider && (
        <div className="mt-6 space-y-4 border-t border-border pt-6">
          <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(event) => {
              event.preventDefault();
              test.mutate(
                {
                  path: `${path}/testar`,
                  method: "POST",
                  body: { phone: new FormData(event.currentTarget).get("phone") },
                },
                { onSuccess: () => setCodeSent(true) },
              );
            }}
          >
            <PhoneField
              label="Seu celular, para o teste"
              required
              className="min-w-56 flex-1"
              error={test.error}
            />
            <button type="submit" className={secondaryButton} disabled={test.isPending}>
              {test.isPending ? "Enviando…" : "Enviar teste"}
            </button>
          </form>
          {!fieldError(test.error, "phone") && <Failure error={test.error} />}
          {codeSent && (
            <form
              className="flex flex-wrap items-end gap-3"
              onSubmit={(event) => {
                event.preventDefault();
                check.mutate(
                  {
                    path: `${path}/conferir`,
                    method: "POST",
                    body: {
                      code: String(new FormData(event.currentTarget).get("code")).replace(
                        /\D/g,
                        "",
                      ),
                    },
                  },
                  { onSuccess: () => setCodeSent(false) },
                );
              }}
            >
              <Field
                label="Código que chegou no celular"
                name="code"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={10}
                required
                className="min-w-56 flex-1"
                error={check.error?.message}
              />
              <button type="submit" className={secondaryButton} disabled={check.isPending}>
                Conferir
              </button>
            </form>
          )}
        </div>
      )}
    </Panel>
  );
}
