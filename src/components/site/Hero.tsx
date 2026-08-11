import { ArrowRight, MessageCircle, ShieldCheck } from "lucide-react";
import heroImage from "@/assets/hero-products.jpg";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { Reveal } from "./Reveal";

export function Hero() {
  return (
    <section
      id="inicio"
      className="relative overflow-hidden pt-32 pb-20 sm:pt-40 sm:pb-28"
    >
      <div
        aria-hidden="true"
        className="pointer-events-none absolute -top-40 left-1/2 h-[38rem] w-[38rem] -translate-x-1/2 rounded-full bg-gold/10 blur-[120px]"
      />
      <div className="relative mx-auto grid max-w-7xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-[1.05fr_1fr] lg:gap-20">
        <div>
          <Reveal>
            <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
              Compra assistida · Brasília e Distrito Federal
            </p>
          </Reveal>

          <Reveal variant="mask" delay={80}>
            <h1 className="mt-7 font-display text-5xl leading-[1.03] text-foreground sm:text-6xl lg:text-7xl">
              Você procura.
              <span className="block text-gradient-gold">Nós encontramos.</span>
            </h1>
          </Reveal>

          <Reveal delay={160}>
            <p className="mt-7 max-w-xl text-base leading-relaxed text-muted-foreground sm:text-lg">
              Produtos selecionados sob encomenda, com atendimento personalizado,
              praticidade e acompanhamento do início ao fim.
            </p>
          </Reveal>

          <Reveal delay={240}>
            <div className="mt-10 flex flex-col gap-3 sm:flex-row sm:items-center">
              <a
                href="#sob-encomenda"
                className="group inline-flex items-center justify-center gap-2 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-8 py-4 text-sm font-semibold text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-0.5"
              >
                Fazer uma encomenda
                <ArrowRight
                  className="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1"
                  aria-hidden="true"
                />
              </a>
              <a
                href={whatsappLink(messages.specialist)}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center justify-center gap-2 rounded-full border border-border px-8 py-4 text-sm font-semibold text-foreground transition-colors duration-300 hover:border-gold/60 hover:bg-accent"
              >
                <MessageCircle className="h-4 w-4" aria-hidden="true" />
                Falar com um especialista
              </a>
            </div>
          </Reveal>

          <Reveal delay={320}>
            <p className="mt-9 inline-flex items-center gap-3 rounded-full border border-border px-5 py-3 text-sm text-muted-foreground">
              <ShieldCheck className="h-4 w-4 text-gold" aria-hidden="true" />
              Envie o produto que você procura. Nós cuidamos do resto.
            </p>
          </Reveal>
        </div>

        <Reveal variant="scale" delay={120}>
          <div className="relative">
            <div
              aria-hidden="true"
              className="absolute -inset-3 rounded-[2rem] bg-gradient-to-tr from-gold/25 to-transparent blur-2xl"
            />
            <div className="surface-panel relative overflow-hidden rounded-[1.75rem]">
              <img
                src={heroImage}
                alt="Notebook, smartphone, relógio e fone de ouvido premium sobre superfície escura com iluminação dourada"
                width={1600}
                height={1200}
                fetchPriority="high"
                decoding="async"
                className="h-full w-full object-cover transition-transform duration-[1200ms] ease-out hover:scale-[1.03] motion-reduce:transition-none"
              />
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
