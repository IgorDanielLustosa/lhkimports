import { createFileRoute } from "@tanstack/react-router";
import { Header } from "@/components/site/Header";
import { Hero } from "@/components/site/Hero";
import { HowItWorks } from "@/components/site/HowItWorks";
import { ProductRequest } from "@/components/site/ProductRequest";
import { Categories } from "@/components/site/Categories";
import { CustomShopping } from "@/components/site/CustomShopping";
import { Benefits } from "@/components/site/Benefits";
import { Trust } from "@/components/site/Trust";
import { Faq } from "@/components/site/Faq";
import { FinalCta } from "@/components/site/FinalCta";
import { Footer } from "@/components/site/Footer";
import { WhatsAppButton } from "@/components/site/WhatsAppButton";
import { Showcase } from "@/components/market/Showcase";
import { site } from "@/config/site";
import { faq } from "@/data/content";

const title = "Produtos Sob Encomenda em Brasília | LHK Imports";
const description =
  "Encontre produtos sob encomenda em Brasília e região. Envie o produto que procura e fale com nossa equipe pelo WhatsApp para consultar disponibilidade e condições.";

export const Route = createFileRoute("/")({
  component: Home,
  head: () => ({
    meta: [
      { title },
      { name: "description", content: description },
      { property: "og:title", content: title },
      { property: "og:description", content: description },
      { property: "og:type", content: "website" },
      { property: "og:url", content: `${site.url}/` },
      { name: "twitter:card", content: "summary_large_image" },
    ],
    links: [{ rel: "canonical", href: `${site.url}/` }],
    scripts: [
      {
        type: "application/ld+json",
        children: JSON.stringify({
          "@context": "https://schema.org",
          "@graph": [
            {
              "@type": "Organization",
              name: site.name,
              description: site.shortDescription,
              areaServed: [
                "Brasília",
                "Distrito Federal",
                "Valparaíso de Goiás",
                "Cidade Ocidental",
                "Novo Gama",
                "Luziânia",
              ],
              contactPoint: [
                {
                  "@type": "ContactPoint",
                  contactType: "customer service",
                  telephone: "+556194063091",
                  availableLanguage: "pt-BR",
                },
              ],
            },
            {
              "@type": "WebSite",
              name: site.name,
              inLanguage: "pt-BR",
            },
            {
              "@type": "FAQPage",
              mainEntity: faq.map((item) => ({
                "@type": "Question",
                name: item.q,
                acceptedAnswer: { "@type": "Answer", text: item.a },
              })),
            },
          ],
        }),
      },
    ],
  }),
});

function Home() {
  return (
    <>
      <Header />
      <main>
        <h2 className="sr-only">
          Compra assistida e produtos sob encomenda em Brasília e no Distrito Federal
        </h2>
        <Hero />
        <Showcase />
        <HowItWorks />
        <ProductRequest />
        <Categories />
        <CustomShopping />
        <Benefits />
        <Trust />
        <Faq />
        <FinalCta />
      </main>
      <Footer />
      <WhatsAppButton />
    </>
  );
}
