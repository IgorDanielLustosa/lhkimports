import { Link } from "@tanstack/react-router";
import { useApi, type ProductCard } from "@/lib/market";
import { ProductGrid } from "./ProductGrid";
import { primaryButton, secondaryButton } from "./ui";

export type Banner = {
  id: number;
  title: string;
  subtitle: string | null;
  link: string;
  image: string | null;
  active: boolean;
};
type HomeData = Record<"featured" | "offers" | "best_sellers" | "newest", ProductCard[]> & {
  banners: Banner[];
};

const SECTIONS = [
  ["offers", "Ofertas"],
  ["featured", "Destaques"],
  ["best_sellers", "Mais vendidos"],
  ["newest", "Novidades"],
] as const;

/** Vitrine da página inicial. Sem produtos ou sem API, não ocupa espaço. */
export function Showcase() {
  const { data } = useApi<{ data: HomeData }>("/catalogo/inicio");
  const home = data?.data;
  if (!home || home.newest.length === 0) return null;
  // Cada produto aparece uma vez, na primeira seção que o inclui.
  const seen = new Set<number>();
  const sections = SECTIONS.map(([key, title]) => {
    const products = home[key].filter((product) => !seen.has(product.id)).slice(0, 4);
    if (products.length > 1 || key === "newest") products.forEach(({ id }) => seen.add(id));
    return { key, title, products };
  }).filter(({ key, products }) => products.length > (key === "newest" ? 0 : 1));
  return (
    <section id="produtos" className="mx-auto max-w-7xl space-y-16 px-5 py-20 sm:px-8">
      {home.banners.length > 0 && (
        <ul className="flex snap-x gap-5 overflow-x-auto">
          {home.banners.map((banner) => (
            <li
              key={banner.id}
              className="surface-panel relative w-full shrink-0 snap-center overflow-hidden rounded-3xl"
            >
              {banner.image && (
                <img
                  src={banner.image}
                  alt=""
                  className="absolute inset-0 h-full w-full object-cover opacity-40"
                />
              )}
              <div className="relative flex min-h-64 flex-col items-start justify-end p-7 sm:p-10">
                <h2 className="font-display text-3xl text-foreground sm:text-4xl">
                  {banner.title}
                </h2>
                {banner.subtitle && (
                  <p className="mt-2 max-w-xl text-muted-foreground">{banner.subtitle}</p>
                )}
                <a href={banner.link} className={`${primaryButton} mt-5`}>
                  Ver mais
                </a>
              </div>
            </li>
          ))}
        </ul>
      )}
      {sections.map(({ key, title, products }) => (
        <div key={key}>
          <div className="mb-6 flex items-center justify-between gap-4">
            <h2 className="font-display text-3xl text-foreground">{title}</h2>
            <Link to="/loja" className={secondaryButton}>
              Ver tudo
            </Link>
          </div>
          <ProductGrid products={products} />
        </div>
      ))}
    </section>
  );
}
