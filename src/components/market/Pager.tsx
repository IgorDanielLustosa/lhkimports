import type { Page } from "@/lib/market";
import { secondaryButton } from "./ui";

export function Pager({ page, onChange }: { page: Page<unknown>; onChange: (n: number) => void }) {
  if (page.last_page <= 1) return null;
  return (
    <nav
      aria-label="Páginas"
      className="mt-6 flex items-center justify-center gap-4 text-sm text-muted-foreground"
    >
      <button
        type="button"
        className={secondaryButton}
        disabled={page.current_page <= 1}
        onClick={() => onChange(page.current_page - 1)}
      >
        Anterior
      </button>
      {page.current_page} de {page.last_page}
      <button
        type="button"
        className={secondaryButton}
        disabled={page.current_page >= page.last_page}
        onClick={() => onChange(page.current_page + 1)}
      >
        Próxima
      </button>
    </nav>
  );
}
