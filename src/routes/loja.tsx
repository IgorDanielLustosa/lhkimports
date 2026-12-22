import { createFileRoute, redirect } from "@tanstack/react-router";
import { parseShopSearch } from "@/lib/shop-search";

/** A loja virou a página inicial; links antigos continuam funcionando. */
export const Route = createFileRoute("/loja")({
  validateSearch: parseShopSearch,
  beforeLoad: ({ search }) => {
    throw redirect({ to: "/", search, replace: true, statusCode: 301 });
  },
});
