import { expect, test } from "vitest";
import { sanitizeText, sanitizeUrl, whatsappLink } from "./whatsapp";

const textOf = (link: string) => new URL(link).searchParams.get("text");

test("a mensagem mantém as quebras de linha", () => {
  expect(textOf(whatsappLink("Olá!\n\nNome: Ana\nProduto: Fone"))).toBe(
    "Olá!\n\nNome: Ana\nProduto: Fone",
  );
});

test("a mensagem perde caracteres de controle e respeita o limite", () => {
  expect(textOf(whatsappLink("a\u0000b\tc"))).toBe("a b c");
  expect(textOf(whatsappLink("x".repeat(3000)))).toHaveLength(1500);
});

test("um campo não consegue criar linhas novas", () => {
  expect(sanitizeText("Ana\nProduto: falso")).toBe("Ana Produto: falso");
});

test("só aceita links http e https", () => {
  expect(sanitizeUrl("loja.com/item")).toBe("https://loja.com/item");
  expect(sanitizeUrl("javascript:alert(1)")).toBe("");
});
