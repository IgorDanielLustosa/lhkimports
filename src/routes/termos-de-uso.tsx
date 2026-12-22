import { createFileRoute, Link } from "@tanstack/react-router";
import { Footer } from "@/components/site/Footer";
import { Header } from "@/components/site/Header";
import { WhatsAppButton } from "@/components/site/WhatsAppButton";
import { site } from "@/config/site";

const title = "Termos de Uso | LHK Imports";
const description =
  "Condições de uso do site da LHK Imports e informações sobre solicitações de produtos sob encomenda atendidas pelo WhatsApp.";

export const Route = createFileRoute("/termos-de-uso")({
  component: Termos,
  head: () => ({
    meta: [
      { title },
      { name: "description", content: description },
      { property: "og:title", content: title },
      { property: "og:description", content: description },
      { property: "og:type", content: "article" },
      { property: "og:url", content: `${site.url}/termos-de-uso` },
    ],
    links: [{ rel: "canonical", href: `${site.url}/termos-de-uso` }],
  }),
});

function Termos() {
  return (
    <>
      <Header />
      <main className="mx-auto max-w-3xl px-5 pt-36 pb-24 sm:px-8">
        <h1 className="font-display text-4xl text-foreground sm:text-5xl">Termos de Uso</h1>
        <div className="mt-10 space-y-8 text-sm leading-relaxed text-muted-foreground">
          <section>
            <h2 className="text-lg font-semibold text-foreground">1. Sobre o serviço</h2>
            <p className="mt-3">
              Este site apresenta o serviço de compras sob encomenda da {site.name}: o cliente
              informa o produto desejado e nossa equipe verifica disponibilidade, condições e
              valores antes de apresentar uma proposta.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">2. Encomendas pelo WhatsApp</h2>
            <p className="mt-3">
              O envio de uma solicitação não constitui compra, reserva ou garantia de
              disponibilidade. Preços, prazos, formas de pagamento e condições de entrega são
              informados pela equipe durante o atendimento e podem variar conforme o produto.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">3. Compras na loja</h2>
            <p className="mt-3">
              Os produtos da loja são vendidos pela {site.name}. O pedido é confirmado depois da
              aprovação do pagamento e é cancelado se não for pago no prazo. Compras pela internet
              podem ser canceladas em até 7 dias após o recebimento, conforme o Código de Defesa do
              Consumidor. O pedido de cancelamento, troca ou devolução é feito na página do pedido,
              em Minha conta.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">4. Informações do site</h2>
            <p className="mt-3">
              As imagens e categorias exibidas são ilustrativas e servem como referência das linhas
              de produtos atendidas. As informações podem ser atualizadas a qualquer momento.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">5. Uso adequado</h2>
            <p className="mt-3">
              É vedado utilizar o site para fins ilícitos, enviar conteúdo indevido ou solicitar
              produtos cuja aquisição seja proibida pela legislação brasileira.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">6. Contato</h2>
            <p className="mt-3">
              Dúvidas sobre estes termos podem ser encaminhadas pelo WhatsApp {site.whatsappDisplay}
              . Dados da empresa (razão social, CNPJ e endereço) serão informados nesta página
              quando disponibilizados.
            </p>
          </section>
          <p>
            <Link to="/" className="link-underline text-gold">
              Voltar para o início
            </Link>
          </p>
        </div>
      </main>
      <Footer />
      <WhatsAppButton />
    </>
  );
}
