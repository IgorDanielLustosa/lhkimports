import { useState } from "react";
import { api } from "@/lib/api";
import { useAction, useApi, type Address } from "@/lib/market";
import { Field, fieldError, inputClass, Notice, primaryButton, secondaryButton } from "./ui";

const STATES =
  "AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO".split(" ");

export function AddressText({ address }: { address: Address }) {
  return (
    <span className="text-sm leading-relaxed text-muted-foreground">
      <span className="text-foreground">{address.recipient}</span>
      <br />
      {address.street}, {address.number}
      {address.complement ? `, ${address.complement}` : ""}, {address.district}
      <br />
      {address.city} – {address.state}, CEP {address.zip.replace(/(\d{5})(\d{3})/, "$1-$2")}
    </span>
  );
}

/** Lista e cadastra endereços; com onSelect, também permite escolher um. */
export function Addresses({
  selected,
  onSelect,
}: {
  selected?: number | undefined;
  onSelect?: (id: number) => void;
}) {
  const { data, error } = useApi<{ data: Address[] }>("/conta/enderecos");
  const [adding, setAdding] = useState(false);
  const create = useAction(
    (body: unknown) => api<{ data: Address }>("/conta/enderecos", { method: "POST", body }),
    (result) => {
      setAdding(false);
      onSelect?.(result.data.id);
    },
  );
  const remove = useAction((id: number) => api(`/conta/enderecos/${id}`, { method: "DELETE" }));
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const showForm = adding || data.data.length === 0;

  return (
    <div className="space-y-4">
      {data.data.map((address) => (
        <div
          key={address.id}
          className="flex items-start justify-between gap-4 rounded-xl border border-border p-4"
        >
          {onSelect ? (
            <label className="flex cursor-pointer items-start gap-3">
              <input
                type="radio"
                name="address"
                className="mt-1 accent-gold"
                checked={selected === address.id}
                onChange={() => onSelect(address.id)}
              />
              <AddressText address={address} />
            </label>
          ) : (
            <>
              <AddressText address={address} />
              <button
                type="button"
                className="text-sm text-muted-foreground hover:text-destructive"
                onClick={() => remove.mutate(address.id)}
              >
                Remover
              </button>
            </>
          )}
        </div>
      ))}
      {!showForm && (
        <button type="button" className={secondaryButton} onClick={() => setAdding(true)}>
          Novo endereço
        </button>
      )}
      {showForm && (
        <form
          className="grid gap-4 sm:grid-cols-6"
          onSubmit={(event) => {
            event.preventDefault();
            create.mutate(Object.fromEntries(new FormData(event.currentTarget)));
          }}
        >
          {(
            [
              ["recipient", "Quem recebe", "name", "sm:col-span-3"],
              ["phone", "Telefone com DDD", "tel", "sm:col-span-3"],
              ["zip", "CEP", "postal-code", "sm:col-span-2"],
              ["street", "Rua ou quadra", "address-line1", "sm:col-span-4"],
              ["number", "Número", "off", "sm:col-span-2"],
              ["complement", "Complemento (opcional)", "address-line2", "sm:col-span-4"],
              ["district", "Bairro", "address-level3", "sm:col-span-2"],
              ["city", "Cidade", "address-level2", "sm:col-span-2"],
            ] as const
          ).map(([name, label, autoComplete, className]) => (
            <Field
              key={name}
              name={name}
              label={label}
              autoComplete={autoComplete}
              className={className}
              required={name !== "complement"}
              error={fieldError(create.error, name)}
            />
          ))}
          <label className="text-sm text-muted-foreground sm:col-span-2">
            <span className="mb-1.5 block">Estado</span>
            <select
              name="state"
              defaultValue="DF"
              className={inputClass}
              autoComplete="address-level1"
            >
              {STATES.map((state) => (
                <option key={state} className="bg-card">
                  {state}
                </option>
              ))}
            </select>
          </label>
          <div className="flex gap-3 sm:col-span-6">
            <button type="submit" className={primaryButton} disabled={create.isPending}>
              Salvar endereço
            </button>
            {data.data.length > 0 && (
              <button type="button" className={secondaryButton} onClick={() => setAdding(false)}>
                Cancelar
              </button>
            )}
          </div>
        </form>
      )}
    </div>
  );
}
