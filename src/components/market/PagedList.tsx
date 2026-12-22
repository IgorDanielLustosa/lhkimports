import { useState, type ReactNode } from "react";
import { useApi, type Page } from "@/lib/market";
import { Pager } from "./Pager";
import { Notice } from "./ui";

/** Busca uma lista paginada na API e cuida de carregamento, erro, vazio e páginas. */
export function PagedList<T extends { id: number | string }>({
  path,
  empty,
  children,
}: {
  path: string;
  empty: string;
  children: (item: T) => ReactNode;
}) {
  const [page, setPage] = useState(1);
  const { data, error } = useApi<Page<T>>(`${path}${path.includes("?") ? "&" : "?"}page=${page}`);
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  if (data.data.length === 0)
    return <p className="py-8 text-center text-sm text-muted-foreground">{empty}</p>;
  return (
    <>
      <ul className="space-y-3">
        {data.data.map((item) => (
          <li key={item.id} className="surface-panel rounded-2xl p-4 sm:p-5">
            {children(item)}
          </li>
        ))}
      </ul>
      <Pager page={data} onChange={setPage} />
    </>
  );
}
