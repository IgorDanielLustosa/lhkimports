import { steps } from "@/data/content";
import { Reveal } from "./Reveal";

export function HowItWorks() {
  return (
    <section id="como-funciona" className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto max-w-7xl px-5 sm:px-8">
        <Reveal>
          <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
            Como funciona
          </p>
          <h2 className="mt-6 max-w-2xl font-display text-4xl leading-tight text-foreground sm:text-5xl">
            Você escolhe. <span className="text-gradient-gold">Nós cuidamos do resto.</span>
          </h2>
        </Reveal>

        <ol className="mt-16 grid gap-px overflow-hidden rounded-2xl border border-border sm:grid-cols-2 lg:grid-cols-5">
          {steps.map((step, index) => (
            <Reveal
              as="li"
              key={step.number}
              delay={index * 90}
              className="relative bg-card/60 p-8 transition-colors duration-500 hover:bg-card"
            >
              <span
                aria-hidden="true"
                className="font-display text-3xl text-gold/70"
              >
                {step.number}
              </span>
              <span
                aria-hidden="true"
                className="hairline-gold mt-5 block h-px w-12 opacity-70"
              />
              <h3 className="mt-5 text-lg font-semibold text-foreground">
                {step.title}
              </h3>
              <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                {step.text}
              </p>
            </Reveal>
          ))}
        </ol>
      </div>
    </section>
  );
}
