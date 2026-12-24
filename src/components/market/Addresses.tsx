import { useRef, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { formatPhone } from "@/lib/br";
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
  const [zipMessage, setZipMessage] = useState("");
  const lastZip = useRef("");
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

  /** Preenche rua, bairro, cidade e estado pelo CEP. Se não der, a pessoa preenche à mão. */
  async function findZip(input: HTMLInputElement) {
    const zip = input.value.replace(/\D/g, "");
    if (zip === lastZip.current) return;
    lastZip.current = zip;
    setZipMessage("");
    if (zip.length !== 8) return;
    const form = input.form;
    setZipMessage("Buscando o endereço…");
    try {
      const found = await api<{ data: Record<"street" | "district" | "city" | "state", string> }>(
        `/cep/${zip}`,
      );
      if (lastZip.current !== zip || !form) return;
      for (const [name, value] of Object.entries(found.data)) {
        const field = form.elements.namedItem(name);
        if (value && (field instanceof HTMLInputElement || field instanceof HTMLSelectElement))
          field.value = value;
      }
      setZipMessage("Endereço preenchido. Confira e informe o número.");
    } catch (failure) {
      if (lastZip.current !== zip) return;
      setZipMessage(
        failure instanceof ApiError && failure.status === 404
          ? "CEP não encontrado. Confira ou preencha à mão."
          : "Não deu para buscar o CEP. Preencha o endereço à mão.",
      );
    }
  }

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
          className="grid grid-cols-1 gap-4 sm:grid-cols-6"
          onSubmit={(event) => {
            event.preventDefault();
            create.mutate(Object.fromEntries(new FormData(event.currentTarget)));
          }}
        >
          {(
            [
              ["recipient", "Quem recebe", "name", "sm:col-span-3"],
              ["phone", "Telefone com DDD", "tel-national", "sm:col-span-3"],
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
              {...(name === "zip" && {
                inputMode: "numeric" as const,
                maxLength: 9,
                hint: zipMessage,
                onChange: (event) => void findZip(event.target),
              })}
              {...(name === "phone" && {
                type: "tel",
                maxLength: 20,
                onBlur: (event) => (event.target.value = formatPhone(event.target.value)),
              })}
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
