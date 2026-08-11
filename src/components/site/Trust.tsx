import { UserRound, PackageSearch, Sparkles, MessageCircle } from "lucide-react";
import { Reveal } from "./Reveal";
import { site } from "@/config/site";

const items = [
  {
    icon: UserRound,
    title: "Atendimento personalizado",
    text: "Cada solicitação é analisada individualmente pela nossa equipe.",
  },
  {
    icon: PackageSearch,
    title: "Solicitação sob encomenda",
    text: "Você pode pedir produtos que não estão listados no site.",
  },
  {
    icon: Sparkles,
    title: "Produtos selecionados",
    text: "Verificamos as informações do produto antes de apresentar a proposta.",
  },
  {
    icon: MessageCircle,
    title: "Suporte direto pelo WhatsApp",
    text: `Contato direto com a equipe no ${site.whatsappDisplay}.`,
  },
];

export function Trust() {
  return (
    <section className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto max-w-7xl px-5 sm:px-8">
        <Reveal>
          <h2 className="max-w-2xl font-display text-4xl leading-tight text-foreground sm:text-5xl">
            Encontrou. Enviou.{" "}
            <span className="text-gradient-gold">Deixou com a gente.</span>
          </h2>
        </Reveal>

        <ul className="mt-14 grid gap-px overflow-hidden rounded-2xl border border-border sm:grid-cols-2 lg:grid-cols-4">
          {items.map((item, index) => (
            <Reveal
              as="li"
              key={item.title}
              delay={index * 80}
              className="bg-card/60 p-8 transition-colors duration-500 hover:bg-card"
            >
              <item.icon className="h-6 w-6 text-gold" aria-hidden="true" />
              <h3 className="mt-6 text-base font-semibold text-foreground">
                {item.title}
              </h3>
              <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                {item.text}
              </p>
            </Reveal>
          ))}
        </ul>
      </div>
    </section>
  );
}
