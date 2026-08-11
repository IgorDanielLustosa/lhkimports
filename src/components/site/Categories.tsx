import { ArrowUpRight } from "lucide-react";
import { categories } from "@/data/content";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { Reveal } from "./Reveal";

export function Categories() {
  return (
    <section id="categorias" className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto max-w-7xl px-5 sm:px-8">
        <Reveal>
          <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
            Categorias
          </p>
          <h2 className="mt-6 max-w-2xl font-display text-4xl leading-tight text-foreground sm:text-5xl">
            O que você está <span className="text-gradient-gold">procurando?</span>
          </h2>
          <p className="mt-5 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base">
            Atendemos solicitações de eletrônicos, informática, mobilidade e outros
            produtos sob encomenda em Brasília, no Distrito Federal e no Entorno Sul.
          </p>
        </Reveal>

        <ul className="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {categories.map((category, index) => (
            <Reveal
              as="li"
              key={category.title}
              delay={(index % 4) * 80}
              variant="scale"
            >
              <a
                href={
                  category.highlight
                    ? "#sob-encomenda"
                    : whatsappLink(messages.category(category.title))
                }
                {...(category.highlight
                  ? {}
                  : { target: "_blank", rel: "noopener noreferrer" })}
                className="group surface-panel flex h-full flex-col overflow-hidden rounded-2xl transition-transform duration-500 hover:-translate-y-1 hover:border-gold/40"
              >
                {category.image ? (
                  <span className="block aspect-[4/3] overflow-hidden">
                    <img
                      src={category.image}
                      alt={category.alt ?? category.title}
                      width={900}
                      height={1100}
                      loading="lazy"
                      decoding="async"
                      className="h-full w-full object-cover transition-transform duration-700 ease-out group-hover:scale-105 motion-reduce:transition-none"
                    />
                  </span>
                ) : (
                  <span className="flex aspect-[4/3] items-center justify-center bg-gradient-to-br from-accent to-card">
                    <span className="font-display text-4xl text-gradient-gold">
                      LHK
                    </span>
                  </span>
                )}
                <span className="flex flex-1 flex-col p-6">
                  <span className="flex items-center justify-between gap-3">
                    <h3 className="text-base font-semibold text-foreground">
                      {category.title}
                    </h3>
                    <ArrowUpRight
                      className="h-4 w-4 text-gold opacity-0 transition-all duration-300 group-hover:opacity-100"
                      aria-hidden="true"
                    />
                  </span>
                  <span className="mt-3 text-sm leading-relaxed text-muted-foreground">
                    {category.description}
                  </span>
                </span>
              </a>
            </Reveal>
          ))}
        </ul>
      </div>
    </section>
  );
}
