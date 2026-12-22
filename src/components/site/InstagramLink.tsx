import { Instagram } from "lucide-react";
import { site } from "@/config/site";

/**
 * Componente preparado para receber a URL/@ do Instagram e, futuramente, o feed.
 * Enquanto a URL não for informada, nada é renderizado (nenhum link inventado).
 */
export function InstagramLink({ withLabel = false }: { withLabel?: boolean }) {
  if (!site.instagramUrl) return null;

  return (
    <a
      href={site.instagramUrl}
      target="_blank"
      rel="noopener noreferrer"
      className="inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-gold"
      aria-label={`Instagram de ${site.name}`}
    >
      <Instagram className="h-5 w-5" aria-hidden="true" />
      {withLabel && <span>{site.instagramHandle || "Veja nossas novidades no Instagram"}</span>}
    </a>
  );
}
