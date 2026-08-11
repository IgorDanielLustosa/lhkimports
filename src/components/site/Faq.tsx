import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";
import { faq } from "@/data/content";
import { Reveal } from "./Reveal";

export function Faq() {
  return (
    <section id="duvidas" className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto grid max-w-7xl gap-14 px-5 sm:px-8 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
        <Reveal>
          <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">Dúvidas</p>
          <h2 className="mt-6 font-display text-4xl leading-tight text-foreground sm:text-5xl">
            Perguntas <span className="text-gradient-gold">frequentes</span>
          </h2>
          <p className="mt-6 text-sm leading-relaxed text-muted-foreground">
            Não encontrou sua dúvida? Fale com nossa equipe pelo WhatsApp.
          </p>
        </Reveal>

        <Reveal delay={100}>
          <Accordion type="single" collapsible className="w-full">
            {faq.map((item, index) => (
              <AccordionItem key={item.q} value={`item-${index}`}>
                <AccordionTrigger className="text-left text-base text-foreground hover:text-gold">
                  {item.q}
                </AccordionTrigger>
                <AccordionContent className="text-sm leading-relaxed text-muted-foreground">
                  {item.a}
                </AccordionContent>
              </AccordionItem>
            ))}
          </Accordion>
        </Reveal>
      </div>
    </section>
  );
}
