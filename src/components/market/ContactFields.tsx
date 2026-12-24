import type { ApiError } from "@/lib/api";
import { formatCpf, formatPhone } from "@/lib/br";
import { Field, fieldError } from "./ui";

export function PhoneField({
  error,
  ...field
}: {
  error: ApiError | null;
  label: string;
  hint?: string;
  required?: boolean;
  defaultValue?: string;
  className?: string;
}) {
  return (
    <Field
      name="phone"
      type="tel"
      autoComplete="tel-national"
      maxLength={20}
      onBlur={(event) => (event.target.value = formatPhone(event.target.value))}
      error={fieldError(error, "phone")}
      {...field}
    />
  );
}

export function CpfField({
  error,
  ...field
}: {
  error: ApiError | null;
  label: string;
  hint?: string;
  required?: boolean;
}) {
  return (
    <Field
      name="cpf"
      inputMode="numeric"
      autoComplete="off"
      maxLength={14}
      onBlur={(event) => (event.target.value = formatCpf(event.target.value))}
      error={fieldError(error, "cpf")}
      {...field}
    />
  );
}
