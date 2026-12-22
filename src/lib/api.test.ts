import { expect, test } from "vitest";
import { moneyInput, parseMoney } from "./api";

test("converte valores em reais para centavos", () => {
  expect(parseMoney("199,90")).toBe(19990);
  expect(parseMoney("R$ 1.234,5")).toBe(123450);
  expect(parseMoney("50")).toBe(5000);
  expect(moneyInput(19990)).toBe("199,90");
});

test("recusa valores ambíguos ou inválidos", () => {
  for (const value of ["", "abc", "-5", "1.23", "19.90", "1,234"])
    expect(parseMoney(value)).toBeNull();
});
