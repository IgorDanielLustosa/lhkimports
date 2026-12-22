import type {
  InputHTMLAttributes,
  ReactNode,
  SelectHTMLAttributes,
  TextareaHTMLAttributes,
} from "react";
import { useId } from "react";
import type { ApiError } from "@/lib/api";
import { cn } from "@/lib/utils";

export const inputClass =
  "w-full rounded-xl border border-input bg-background/60 px-4 py-3 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-gold focus:outline-none focus-visible:ring-2 focus-visible:ring-gold/40";

export const primaryButton =
  "inline-flex items-center justify-center gap-2 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-6 py-3 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50";

export const secondaryButton =
  "inline-flex items-center justify-center gap-2 rounded-full border border-border px-5 py-2.5 text-sm font-medium text-foreground transition-colors hover:border-gold/60 hover:bg-accent disabled:cursor-not-allowed disabled:opacity-50";

type FieldProps = Omit<InputHTMLAttributes<HTMLInputElement>, "id"> & {
  label: string;
  hint?: string;
  error?: string | undefined;
};

export function Field({ label, hint, error, className, ...input }: FieldProps) {
  const id = useId();
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-sm text-muted-foreground">
        {label}
      </label>
      <input
        id={id}
        className={inputClass}
        aria-invalid={Boolean(error)}
        aria-describedby={error || hint ? `${id}-info` : undefined}
        {...input}
      />
      {(error || hint) && (
        <p
          id={`${id}-info`}
          className={cn("mt-1.5 text-xs", error ? "text-red-400" : "text-muted-foreground")}
        >
          {error || hint}
        </p>
      )}
    </div>
  );
}

export function Select({
  label,
  className,
  children,
  ...select
}: SelectHTMLAttributes<HTMLSelectElement> & { label: string }) {
  return (
    <label className={cn("block text-sm text-muted-foreground", className)}>
      <span className="mb-1.5 block">{label}</span>
      <select className={cn(inputClass, "[&>option]:bg-card")} {...select}>
        {children}
      </select>
    </label>
  );
}

export function TextArea({
  label,
  className,
  ...area
}: TextareaHTMLAttributes<HTMLTextAreaElement> & { label: string }) {
  return (
    <label className={cn("block text-sm text-muted-foreground", className)}>
      <span className="mb-1.5 block">{label}</span>
      <textarea rows={3} className={inputClass} {...area} />
    </label>
  );
}

export function Check({
  label,
  ...input
}: InputHTMLAttributes<HTMLInputElement> & { label: string }) {
  return (
    <label className="flex items-center gap-2 py-3 text-sm text-muted-foreground">
      <input type="checkbox" className="accent-gold" {...input} />
      {label}
    </label>
  );
}

/** Erro de um campo devolvido pela API. */
export const fieldError = (error: ApiError | null, field: string) => error?.errors[field]?.[0];

export function Notice({
  children,
  tone = "info",
}: {
  children: ReactNode;
  tone?: "info" | "error";
}) {
  return (
    <p
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "rounded-xl border px-4 py-3 text-sm",
        tone === "error"
          ? "border-red-400/40 bg-red-400/10 text-red-200"
          : "border-gold/30 bg-accent/50 text-foreground",
      )}
    >
      {children}
    </p>
  );
}

export function Panel({
  title,
  children,
  className,
}: {
  title?: string;
  children: ReactNode;
  className?: string;
}) {
  return (
    <section className={cn("surface-panel rounded-2xl p-5 sm:p-6", className)}>
      {title && <h2 className="mb-4 text-lg font-semibold text-foreground">{title}</h2>}
      {children}
    </section>
  );
}

const STATUS: Record<string, [string, "ok" | "wait" | "bad"]> = {
  aguardando_pagamento: ["Aguardando pagamento", "wait"],
  pago: ["Pago", "ok"],
  enviado: ["Enviado", "ok"],
  entregue: ["Entregue", "ok"],
  cancelado: ["Cancelado", "bad"],
  reembolsado: ["Reembolsado", "bad"],
  em_preparacao: ["Em preparação", "ok"],
  pronto_para_envio: ["Pronto para envio", "ok"],
  reembolso_pendente: ["Devolver valor", "bad"],
  rascunho: ["Rascunho", "wait"],
  ativo: ["À venda", "ok"],
  arquivado: ["Arquivado", "bad"],
  solicitada: ["Em análise", "wait"],
  aprovada: ["Aprovada", "ok"],
  recusada: ["Recusada", "bad"],
  concluida: ["Concluída", "ok"],
  pendente: ["Em análise", "wait"],
  publicada: ["Publicada", "ok"],
  oculta: ["Oculta", "bad"],
};

export const statusLabel = (status: string) => STATUS[status]?.[0] ?? status;

export function Status({ value }: { value: string }) {
  const tone = STATUS[value]?.[1] ?? "wait";
  return (
    <span
      className={cn(
        "inline-block shrink-0 rounded-full border px-2.5 py-1 text-xs font-medium whitespace-nowrap",
        tone === "ok" && "border-emerald-400/40 text-emerald-300",
        tone === "wait" && "border-gold/40 text-gold",
        tone === "bad" && "border-red-400/40 text-red-300",
      )}
    >
      {statusLabel(value)}
    </span>
  );
}

export function Thumb({ src, className }: { src: string | null | undefined; className?: string }) {
  return src ? (
    <img src={src} alt="" loading="lazy" className={cn("rounded-lg object-cover", className)} />
  ) : (
    <span
      className={cn(
        "flex items-center justify-center rounded-lg bg-accent font-display text-gold",
        className,
      )}
    >
      LHK
    </span>
  );
}

export function Tabs({
  items,
  current,
  onChange,
}: {
  items: { id: string; label: string }[];
  current: string;
  onChange: (id: string) => void;
}) {
  return (
    <nav aria-label="Seções" className="mb-6 flex gap-1 overflow-x-auto border-b border-border">
      {items.map((item) => (
        <button
          key={item.id}
          type="button"
          onClick={() => onChange(item.id)}
          aria-current={current === item.id ? "page" : undefined}
          className={cn(
            "border-b-2 px-4 py-3 text-sm whitespace-nowrap transition-colors",
            current === item.id
              ? "border-gold text-foreground"
              : "border-transparent text-muted-foreground hover:text-foreground",
          )}
        >
          {item.label}
        </button>
      ))}
    </nav>
  );
}
