/** Formata o que dá para reconhecer; o resto fica como a pessoa digitou. A API é quem confere. */
export function formatPhone(value: string): string {
  const digits = value.replace(/\D/g, "").replace(/^55(?=\d{10,11}$)/, "");
  return /^\d{10,11}$/.test(digits)
    ? `(${digits.slice(0, 2)}) ${digits.slice(2, -4)}-${digits.slice(-4)}`
    : value;
}

export function formatCpf(value: string): string {
  const digits = value.replace(/\D/g, "");
  return digits.length === 11
    ? digits.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, "$1.$2.$3-$4")
    : value;
}
