import { ArrowRight } from "lucide-react";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { Reveal } from "./Reveal";

const questions = [
  "Qual distância você percorre?",
  "Qual autonomia procura?",
  "Qual seu orçamento?",
  "Prefere conforto ou desempenho?",
];

export function CustomShopping() {
  return (
    <section className="relative overflow-hidden border-t border-border py-24 sm:py-32">
      <div
        aria-hidden="true"
        className="pointer-events-none absolute top-1/2 -right-32 h-[30rem] w-[30rem] -translate-y-1/2 rounded-full bg-gold/8 blur-[130px]"
      />
      <div className="relative mx-auto grid max-w-7xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-2 lg:gap-20">
        <div>
          <Reveal>
            <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
              Compra sob medida
            </p>
            <h2 className="mt-6 font-display text-4xl leading-tight text-foreground sm:text-5xl">
              Mais do que encontrar produtos.{" "}
              <span className="text-gradient-gold">
                Encontramos o que faz sentido para você.
              </span>
            </h2>
            <p className="mt-6 max-w-lg text-sm leading-relaxed text-muted-foreground sm:text-base">
              Você não precisa saber exatamente qual produto comprar. Conte o que
              precisa, quanto pretende investir e para qual finalidade. Nossa equipe
              pode ajudar a encontrar uma opção adequada ao seu objetivo.
            </p>
          </Reveal>

          <Reveal delay={140}>
            <a
              href={whatsappLink(messages.recommendation)}
              target="_blank"
              rel="noopener noreferrer"
              className="group mt-10 inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-8 py-4 text-sm font-semibold text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-0.5"
            >
              Quero uma recomendação
              <ArrowRight
                className="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1"
                aria-hidden="true"
              />
            </a>
          </Reveal>
        </div>

        <Reveal variant="scale" delay={100}>
          <div className="surface-panel rounded-[1.75rem] p-8 sm:p-10">
            <p className="rounded-2xl bg-accent/60 px-6 py-5 font-display text-xl leading-snug text-accent-foreground">
              “Preciso de uma bicicleta elétrica para trabalhar.”
            </p>
            <ul className="mt-8 space-y-4">
              {questions.map((question, index) => (
                <Reveal
                  as="li"
                  key={question}
                  delay={index * 90}
                  className="flex items-start gap-4 border-b border-border pb-4 text-sm text-muted-foreground last:border-0 last:pb-0"
                >
                  <span
                    aria-hidden="true"
                    className="mt-0.5 font-display text-base text-gold"
                  >
                    {String(index + 1).padStart(2, "0")}
                  </span>
                  {question}
                </Reveal>
              ))}
            </ul>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
