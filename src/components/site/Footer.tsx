import { Link } from "@tanstack/react-router";
import { MessageCircle } from "lucide-react";
import { Logo } from "./Logo";
import { InstagramLink } from "./InstagramLink";
import { site } from "@/config/site";
import { messages, whatsappLink } from "@/lib/whatsapp";

const links = [
  { label: "Início", href: "/#inicio" },
  { label: "Loja", href: "/loja" },
  { label: "Vender", href: "/vender" },
  { label: "Minha conta", href: "/conta" },
  { label: "Como funciona", href: "/#como-funciona" },
  { label: "Categorias", href: "/#categorias" },
  { label: "Solicitar produto", href: "/#sob-encomenda" },
  { label: "FAQ", href: "/#duvidas" },
];

export function Footer() {
  return (
    <footer className="border-t border-border bg-card/40">
      <div className="mx-auto grid max-w-7xl gap-12 px-5 py-16 sm:px-8 lg:grid-cols-4">
        <div className="lg:col-span-2">
          <Logo />
          <p className="mt-6 max-w-sm text-sm leading-relaxed text-muted-foreground">
            {site.shortDescription}
          </p>
          <div className="mt-6">
            <InstagramLink withLabel />
          </div>
        </div>

        <nav aria-label="Links do site">
          <h2 className="text-xs tracking-[0.28em] text-gold/90 uppercase">Site</h2>
          <ul className="mt-5 space-y-3 text-sm">
            {links.map((item) => (
              <li key={item.href}>
                <a
                  href={item.href}
                  className="link-underline text-muted-foreground transition-colors hover:text-foreground"
                >
                  {item.label}
                </a>
              </li>
            ))}
            <li>
              <Link
                to="/politica-de-privacidade"
                className="link-underline text-muted-foreground transition-colors hover:text-foreground"
              >
                Política de Privacidade
              </Link>
            </li>
            <li>
              <Link
                to="/termos-de-uso"
                className="link-underline text-muted-foreground transition-colors hover:text-foreground"
              >
                Termos de Uso
              </Link>
            </li>
          </ul>
        </nav>

        <div>
          <h2 className="text-xs tracking-[0.28em] text-gold/90 uppercase">Contato</h2>
          <a
            href={whatsappLink(messages.general)}
            target="_blank"
            rel="noopener noreferrer"
            className="mt-5 inline-flex items-center gap-2 text-sm text-foreground transition-colors hover:text-gold"
          >
            <MessageCircle className="h-4 w-4 text-gold" aria-hidden="true" />
            {site.whatsappDisplay}
          </a>
          <h3 className="mt-8 text-xs tracking-[0.28em] text-gold/90 uppercase">
            Região de atendimento
          </h3>
          <p className="mt-4 text-sm leading-relaxed text-muted-foreground">
            Brasília e regiões do Distrito Federal e Entorno, incluindo Plano Piloto, Águas Claras,
            Taguatinga, Ceilândia, Gama, Santa Maria, Lago Sul, Lago Norte, Valparaíso de Goiás,
            Cidade Ocidental, Novo Gama e Luziânia.
          </p>
        </div>
      </div>

      <div className="border-t border-border">
        <div className="mx-auto max-w-7xl px-5 py-6 text-xs text-muted-foreground sm:px-8">
          © {new Date().getFullYear()} {site.name}. Compras sob encomenda com atendimento
          personalizado.
        </div>
      </div>
    </footer>
  );
}
