import { createFileRoute, Link } from "@tanstack/react-router";
import { Shell } from "@/components/market/Shell";
import { site } from "@/config/site";

const title = "Termos de Uso | LHK Imports";
const description = "Condições de uso do site da LHK Imports e das compras feitas na loja online.";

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
    <Shell>
      <div className="mx-auto max-w-3xl py-6">
        <h1 className="font-display text-4xl text-foreground sm:text-5xl">Termos de Uso</h1>
        <div className="mt-10 space-y-8 text-sm leading-relaxed text-muted-foreground">
          <section>
            <h2 className="text-lg font-semibold text-foreground">1. Sobre o serviço</h2>
            <p className="mt-3">
              Este site é a loja online da {site.name}. São vendidos somente os produtos cadastrados
              no site.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">2. Preços e disponibilidade</h2>
            <p className="mt-3">
              Preço, estoque, frete e prazo de entrega são os mostrados no fechamento da compra. A
              reserva do produto vale enquanto o pedido aguarda pagamento, dentro do prazo indicado.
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
      </div>
    </Shell>
  );
}
