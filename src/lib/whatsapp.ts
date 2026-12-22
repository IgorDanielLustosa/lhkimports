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
  general: "Olá! Vim pelo site da LHK Imports e preciso de ajuda.",
};
