import { getRouteApi } from "@tanstack/react-router";
import { primaryButton } from "./ui";

/** Banners cadastrados no painel. Sem nenhum, mostra a abertura padrão da loja. */
export function Banners() {
  const { banners } = getRouteApi("__root__").useLoaderData();
  const items = banners.length
    ? banners
    : [
        {
          id: 0,
          title: "Escolha hoje, acompanhe até a sua porta.",
          subtitle: "Compre os produtos da LHK Imports e siga cada etapa do pedido na sua conta.",
          link: "#produtos",
          image: null,
        },
      ];
  return (
    <section aria-label="Destaques" className="on-dark border-t border-border">
      <ul className="flex snap-x snap-mandatory overflow-x-auto">
        {items.map((banner, index) => {
          const Title = index === 0 ? "h1" : "h2";
          return (
            <li key={banner.id} className="relative w-full shrink-0 snap-center overflow-hidden">
              {banner.image ? (
                <>
                  <img
                    src={banner.image}
                    alt=""
                    className="absolute inset-0 h-full w-full object-cover"
                  />
                  <span className="absolute inset-0 bg-gradient-to-r from-background via-background/75 to-transparent" />
                </>
              ) : (
                <span
                  aria-hidden="true"
                  className="absolute -right-24 -bottom-40 h-96 w-96 rounded-full border border-gold/30 shadow-[0_0_0_3rem_oklch(0.79_0.115_82/5%),0_0_0_6rem_oklch(0.79_0.115_82/4%)]"
                />
              )}
              <div className="relative mx-auto flex min-h-60 max-w-7xl flex-col items-start justify-center px-4 py-10 sm:min-h-80 sm:px-8">
                <Title className="max-w-xl font-display text-4xl leading-tight sm:text-5xl">
                  {banner.title}
                </Title>
                {banner.subtitle && (
                  <p className="mt-3 max-w-md text-muted-foreground">{banner.subtitle}</p>
                )}
                <a href={banner.link} className={`${primaryButton} mt-6`}>
                  Ver produtos
                </a>
              </div>
            </li>
          );
        })}
      </ul>
    </section>
  );
}
