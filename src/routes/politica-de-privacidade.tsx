import { createFileRoute, Link } from "@tanstack/react-router";
import { Footer } from "@/components/site/Footer";
import { Header } from "@/components/site/Header";
import { WhatsAppButton } from "@/components/site/WhatsAppButton";
import { site } from "@/config/site";

const title = "Política de Privacidade | LHK Imports";
const description =
  "Saiba como a LHK Imports trata os dados informados no site e como o atendimento é conduzido pelo WhatsApp, em conformidade com a LGPD.";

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
    <>
      <Header />
      <main className="mx-auto max-w-3xl px-5 pt-36 pb-24 sm:px-8">
        <h1 className="font-display text-4xl text-foreground sm:text-5xl">
          Política de Privacidade
        </h1>
        <div className="mt-10 space-y-8 text-sm leading-relaxed text-muted-foreground">
          <section>
            <h2 className="text-lg font-semibold text-foreground">
              1. Dados coletados
            </h2>
            <p className="mt-3">
              O formulário do site coleta apenas nome, WhatsApp e informações do
              produto desejado (produto, marca/modelo, link, quantidade e
              observações). Esses dados são utilizados exclusivamente no seu
              navegador para montar a mensagem enviada ao nosso atendimento no
              WhatsApp. O site não armazena esses dados em banco de dados nem os
              envia a serviços de terceiros.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">
              2. Atendimento pelo WhatsApp
            </h2>
            <p className="mt-3">
              Ao clicar em enviar, você é direcionado ao WhatsApp com a mensagem já
              preenchida. O envio depende da sua confirmação no aplicativo. A partir
              desse momento, a conversa é regida também pelas políticas do WhatsApp.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">
              3. Finalidade e base legal
            </h2>
            <p className="mt-3">
              Os dados são tratados para atender à sua solicitação de orçamento e
              viabilizar o contato, conforme a Lei nº 13.709/2018 (LGPD). Não
              coletamos dados desnecessários e não utilizamos os dados para
              finalidades diversas das informadas.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">
              4. Seus direitos
            </h2>
            <p className="mt-3">
              Você pode solicitar confirmação de tratamento, acesso, correção,
              anonimização ou eliminação dos dados enviados durante o atendimento.
              Para isso, entre em contato pelo WhatsApp {site.whatsappDisplay}.
            </p>
          </section>
          <section>
            <h2 className="text-lg font-semibold text-foreground">
              5. Dados do controlador
            </h2>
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
      </main>
      <Footer />
      <WhatsAppButton />
    </>
  );
}
