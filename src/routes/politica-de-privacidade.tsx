import { createFileRoute, Link } from "@tanstack/react-router";
import { Shell } from "@/components/market/Shell";
import { site } from "@/config/site";

const title = "Política de Privacidade | LHK Imports";
const description =
  "Saiba quais dados a LHK Imports coleta, para que são usados e com quem são compartilhados.";

export const Route = createFileRoute("/politica-de-privacidade")({
  component: Privacidade,
  head: () => ({
    meta: [
      { title },
      { name: "description", content: description },
      { property: "og:title", content: title },
      { property: "og:description", content: description },
      { property: "og:type", content: "article" },
      { property: "og:url", content: `${site.url}/politica-de-privacidade` },
    ],
    links: [{ rel: "canonical", href: `${site.url}/politica-de-privacidade` }],
  }),
});

function Privacidade() {
  return (
    <Shell>
      <div className="mx-auto max-w-3xl py-6">
        <h1 className="font-display text-4xl text-foreground sm:text-5xl">
          Política de Privacidade
        </h1>
        <div className="mt-10 space-y-8 text-sm leading-relaxed text-muted-foreground">
          <section>
            <h2 className="text-lg font-semibold text-foreground">1. Dados coletados</h2>
            <p className="mt-3">
              Na conta: nome, e-mail e senha, guardada de forma que não pode ser lida, e, se você
              quiser informar, telefone e CPF, que fica criptografado. Na compra: endereço,
              telefone, produtos e valores. O endereço do pedido é guardado com criptografia. Para
              usar cupom, pedimos o CPF, para que cada pessoa use cada cupom uma vez; o pedido
              guarda só um código gerado a partir dele, e não o número. Por segurança, registramos o
              endereço IP e o navegador usados nos acessos.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">2. Atendimento pelo WhatsApp</h2>
            <p className="mt-3">
              O botão de atendimento apenas abre o WhatsApp. O que você enviar por lá segue as
              políticas do próprio aplicativo.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">3. Com quem compartilhamos</h2>
            <p className="mt-3">
              A transportadora recebe nome, telefone e endereço para fazer a entrega. Para completar
              o endereço, o ViaCEP recebe só o CEP. O pagamento é feito no Mercado Pago; não
              recebemos nem guardamos os dados do cartão. Não vendemos dados pessoais.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">4. Cookies</h2>
            <p className="mt-3">
              Usamos somente cookies necessários para manter você conectado e proteger os
              formulários. Não usamos cookies de publicidade.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">5. Finalidade e base legal</h2>
            <p className="mt-3">
              Os dados são tratados para criar a conta, processar e entregar pedidos, prevenir
              fraudes e cumprir obrigações legais, conforme a Lei nº 13.709/2018 (LGPD). Registros
              de compras podem ser mantidos pelo prazo exigido em lei.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">6. Seus direitos</h2>
            <p className="mt-3">
              Você pode solicitar confirmação de tratamento, acesso, correção, anonimização ou
              eliminação dos seus dados, exceto os que a lei nos obriga a manter. Para isso, entre
              em contato pelo WhatsApp {site.whatsappDisplay}.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">7. Dados do controlador</h2>
            <ul className="mt-3 space-y-1">
              <li>Razão social: {site.legalName || "a ser informado"}</li>
              <li>CNPJ: {site.cnpj || "a ser informado"}</li>
              <li>Endereço: a ser informado</li>
              <li>E-mail: {site.email || "a ser informado"}</li>
              <li>
                Responsável pelo tratamento de dados:{" "}
                {site.dataProtectionOfficer || "a ser informado"}
              </li>
            </ul>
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
