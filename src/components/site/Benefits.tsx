import { benefits } from "@/data/content";
import { Headphones, Clock3, Sparkles, Route } from "lucide-react";
import { Reveal } from "./Reveal";

const icons = [Headphones, Clock3, Sparkles, Route];

export function Benefits() {
  return (
    <section className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto max-w-7xl px-5 sm:px-8">
        <Reveal>
          <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
            Por que escolher
          </p>
          <h2 className="mt-6 max-w-2xl font-display text-4xl leading-tight text-foreground sm:text-5xl">
            Seu pedido começa com{" "}
            <span className="text-gradient-gold">uma simples mensagem.</span>
          </h2>
          <p className="mt-5 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base">
            Sem complicação. Sem perder horas procurando. Você nos conta o que precisa
            e nossa equipe cuida do processo.
          </p>
        </Reveal>

        <ul className="mt-14 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {benefits.map((benefit, index) => {
            const Icon = icons[index] ?? Sparkles;
            return (
              <Reveal
                as="li"
                key={benefit.title}
                delay={index * 80}
                className="surface-panel rounded-2xl p-8 transition-transform duration-500 hover:-translate-y-1"
              >
                <Icon className="h-6 w-6 text-gold" aria-hidden="true" />
                <h3 className="mt-6 text-base font-semibold text-foreground">
                  {benefit.title}
                </h3>
                <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                  {benefit.text}
                </p>
              </Reveal>
            );
          })}
        </ul>
      </div>
    </section>
  );
}
