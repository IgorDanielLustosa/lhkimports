export const ORDERS = {
  destaques: "Destaques",
  "mais-vendidos": "Mais vendidos",
  recentes: "Mais recentes",
  "menor-preco": "Menor preço",
  "maior-preco": "Maior preço",
} as const;
export type Order = keyof typeof ORDERS;

export type ShopSearch = {
  busca?: string;
  categoria?: string;
  marca?: string;
  min?: number;
  max?: number;
  nota?: 4;
  disponivel?: 1;
  ofertas?: 1;
  ordem?: Order;
  page?: number;
};

/** Lê os filtros do endereço da página e descarta o que não for válido. */
export function parseShopSearch(raw: Record<string, unknown>): ShopSearch {
  const text = (key: string, limit = 80) => {
    const value = raw[key];
    return typeof value === "string" || typeof value === "number"
      ? String(value).slice(0, limit)
      : "";
  };
  const whole = (key: string) => Math.max(0, Math.trunc(Number(raw[key])) || 0);
  const ordem = text("ordem");
  return {
    ...(text("busca") && { busca: text("busca") }),
    ...(text("categoria") && { categoria: text("categoria") }),
    ...(text("marca", 500) && { marca: text("marca", 500) }),
    ...(whole("min") && { min: whole("min") }),
    ...(whole("max") && { max: whole("max") }),
    ...(whole("nota") === 4 && { nota: 4 as const }),
    ...(raw["disponivel"] ? { disponivel: 1 as const } : {}),
    ...(raw["ofertas"] ? { ofertas: 1 as const } : {}),
    ...(Object.hasOwn(ORDERS, ordem) && ordem !== "destaques" && { ordem: ordem as Order }),
    ...(whole("page") > 1 && { page: whole("page") }),
  };
}
