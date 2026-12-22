import { useState, type ReactNode } from "react";
import { PagedList } from "@/components/market/PagedList";
import { Field, Notice, Panel, secondaryButton } from "@/components/market/ui";
import { api } from "@/lib/api";
import { useAction } from "@/lib/market";

type Command = { path: string; method: "PUT" | "POST" | "DELETE"; body?: unknown };

/** Envia uma ação do painel. A permissão é sempre conferida pela API. */
export function useCommand() {
  return useAction((input: Command) =>
    api(`/admin/${input.path}`, { method: input.method, body: input.body }),
  );
}

export function Failure({ error }: { error: { message: string } | null }) {
  return error ? (
    <div className="mb-4">
      <Notice tone="error">{error.message}</Notice>
    </div>
  ) : null;
}

const EVENTS: Record<string, string> = {
  "perfil.solicitado": "Mudança de perfil pedida",
  "perfil.convite_enviado": "Convite enviado",
  "perfil.convite_falhou": "Falha ao enviar o convite",
  "perfil.convite_reenviado": "Novo convite gerado",
  "perfil.convite_confirmado": "Convite confirmado pela pessoa",
  "perfil.email_verificado": "E-mail verificado",
  "perfil.mfa_configurado": "Autenticador configurado",
  "perfil.mfa_validado": "Autenticador validado",
  "perfil.ativado": "Novo perfil ativado",
  "perfil.alterado": "Perfil alterado na hora",
  "perfil.cancelado": "Solicitação cancelada",
  "perfil.expirado": "Convite vencido",
  "sessoes.revogadas": "Sessões encerradas",
  "usuario.alterado": "Conta suspensa ou reativada",
  "mfa.ativado": "Duas etapas ativada",
  "mfa.desativado": "Duas etapas desativada",
  "mfa.codigos_renovados": "Códigos de recuperação trocados",
};
export const eventLabel = (action: string) => EVENTS[action] ?? action;

/** Lista paginada com busca. */
export function SearchList<T extends { id: number | string }>({
  path,
  label,
  empty,
  children,
}: {
  path: string;
  label: string;
  empty: string;
  children: (item: T) => ReactNode;
}) {
  const [search, setSearch] = useState("");
  return (
    <>
      <form
        role="search"
        className="mb-5 flex max-w-xl items-end gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(String(new FormData(event.currentTarget).get("busca") ?? ""));
        }}
      >
        <Field label={label} name="busca" maxLength={80} className="flex-1" />
        <button type="submit" className={secondaryButton}>
          Buscar
        </button>
      </form>
      <PagedList<T>
        key={path + search}
        path={`${path}${path.includes("?") ? "&" : "?"}busca=${encodeURIComponent(search)}`}
        empty={empty}
      >
        {children}
      </PagedList>
    </>
  );
}

/** Lista com formulário de criação e edição no topo. */
export function EditableList<T extends { id: number }>({
  path,
  empty,
  createLabel,
  form,
  children,
}: {
  path: string;
  empty: string;
  createLabel: string;
  form: (item: T | null, close: () => void) => ReactNode;
  children: (item: T) => ReactNode;
}) {
  const [editing, setEditing] = useState<T | "novo" | null>(null);
  const close = () => setEditing(null);
  return (
    <>
      {editing ? (
        <Panel className="mb-6 max-w-3xl">{form(editing === "novo" ? null : editing, close)}</Panel>
      ) : (
        <button
          type="button"
          className={`${secondaryButton} mb-6`}
          onClick={() => setEditing("novo")}
        >
          {createLabel}
        </button>
      )}
      <PagedList<T> path={path} empty={empty}>
        {(item) => (
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div className="min-w-0 flex-1">{children(item)}</div>
            <button type="button" className={secondaryButton} onClick={() => setEditing(item)}>
              Editar
            </button>
          </div>
        )}
      </PagedList>
    </>
  );
}

/** Data do formulário (horário local) para a API, e de volta. */
export const toIso = (value: FormDataEntryValue | null) =>
  value ? new Date(String(value)).toISOString() : null;

export function toLocalInput(value: string | null): string {
  if (!value) return "";
  const date = new Date(value);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}
