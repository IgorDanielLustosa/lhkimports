import { site } from "@/config/site";

/** Remove caracteres de controle e limita o tamanho de um valor enviado pelo usuário. */
export function sanitizeText(value: string, maxLength = 500): string {
  return (
    value
      // eslint-disable-next-line no-control-regex -- remover controles é o objetivo
      .replace(/[\u0000-\u001F\u007F]/g, " ")
      .replace(/\s{2,}/g, " ")
      .trim()
      .slice(0, maxLength)
  );
}

/** Aceita apenas http/https para evitar esquemas perigosos (javascript:, data:). */
export function sanitizeUrl(value: string, maxLength = 500): string {
  const clean = sanitizeText(value, maxLength);
  if (!clean) return "";
  try {
    const url = new URL(clean.startsWith("http") ? clean : `https://${clean}`);
    if (url.protocol !== "http:" && url.protocol !== "https:") return "";
    return url.toString();
  } catch {
    return "";
  }
}

/** Limpa cada linha, mas preserva as quebras de linha da mensagem. */
function sanitizeMessage(value: string, maxLength: number): string {
  return value
    .split("\n")
    .map((line) => sanitizeText(line, maxLength))
    .join("\n")
    .trim()
    .slice(0, maxLength);
}

export function whatsappLink(message: string): string {
  return `https://wa.me/${site.whatsappNumber}?text=${encodeURIComponent(sanitizeMessage(message, 1500))}`;
}

export const messages = {
  general: "Olá! Vim pelo site e gostaria de fazer uma encomenda.",
  specialist: "Olá! Vim pelo site e gostaria de falar com um especialista sobre uma encomenda.",
  quote: "Olá! Gostaria de solicitar um orçamento para um produto sob encomenda.",
  recommendation: "Olá! Preciso de ajuda para encontrar um produto.",
  product: (produto: string) =>
    `Olá! Vim pelo site e gostaria de solicitar um produto. Produto: ${sanitizeText(produto, 120)}.`,
  category: (categoria: string) =>
    `Olá! Vim pelo site e gostaria de solicitar um produto da categoria ${sanitizeText(categoria, 60)}.`,
};
