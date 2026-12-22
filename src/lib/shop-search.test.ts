import { expect, test } from "vitest";
import { parseShopSearch } from "./shop-search";

test("mantém os filtros válidos", () => {
  const search = { busca: "fone", marca: "a,b", min: 100, nota: 4, ofertas: 1, page: 2 };
  expect(parseShopSearch(search)).toEqual(search);
  expect(parseShopSearch({ ordem: "menor-preco" })).toEqual({ ordem: "menor-preco" });
});

test("descarta valores inválidos e padrões", () => {
  expect(
    parseShopSearch({ min: "abc", max: -5, nota: 9, ordem: "toString", page: 1, busca: {} }),
  ).toEqual({});
  expect(parseShopSearch({ ordem: "destaques" })).toEqual({});
});
