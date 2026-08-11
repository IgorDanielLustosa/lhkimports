import { ArrowRight, MessageCircle } from "lucide-react";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { site } from "@/config/site";
import { Reveal } from "./Reveal";
import { InstagramCta } from "./InstagramLink";

export function FinalCta() {
  return (
    <section className="relative overflow-hidden border-t border-border py-28 sm:py-36">
      <div
        aria-hidden="true"
        className="pointer-events-none absolute inset-x-0 -bottom-40 mx-auto h-[34rem] w-[34rem] rounded-full bg-gold/12 blur-[130px]"
      />
      <div className="relative mx-auto max-w-3xl px-5 text-center sm:px-8">
        <Reveal variant="mask">
          <h2 className="font-display text-4xl leading-tight text-foreground sm:text-5xl lg:text-6xl">
            O produto que você procura pode estar{" "}
            <span className="text-gradient-gold">mais perto do que imagina.</span>
          </h2>
        </Reveal>
        <Reveal delay={120}>
          <p className="mx-auto mt-7 max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base">
            Envie sua solicitação. Nossa equipe verifica as possibilidades e retorna
            para você.
          </p>
        </Reveal>
        <Reveal delay={200}>
          <div className="mt-11 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <a
              href="#sob-encomenda"
              className="group inline-flex w-full items-center justify-center gap-2 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-8 py-4 text-sm font-semibold text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-0.5 sm:w-auto"
            >
              Fazer minha encomenda
              <ArrowRight
                className="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1"
                aria-hidden="true"
              />
            </a>
            <a
              href={whatsappLink(messages.general)}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex w-full items-center justify-center gap-2 rounded-full border border-border px-8 py-4 text-sm font-semibold text-foreground transition-colors hover:border-gold/60 hover:bg-accent sm:w-auto"
            >
              <MessageCircle className="h-4 w-4" aria-hidden="true" />
              Falar no WhatsApp
            </a>
          </div>
          <p className="mt-6 text-sm text-muted-foreground">{site.whatsappDisplay}</p>
          <div className="mt-8 flex justify-center">
            <InstagramCta />
          </div>
        </Reveal>
      </div>
    </section>
  );
}
