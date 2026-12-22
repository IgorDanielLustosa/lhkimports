import { useEffect, useState } from "react";
import { Menu, ShoppingCart, UserRound, X } from "lucide-react";
import { Logo } from "./Logo";
import { nav, site } from "@/config/site";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { cn } from "@/lib/utils";
import { InstagramLink } from "./InstagramLink";

export function Header() {
  const [scrolled, setScrolled] = useState(false);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 24);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  return (
    <header
      className={cn(
        "fixed inset-x-0 top-0 z-50 transition-colors duration-500",
        scrolled
          ? "border-b border-border bg-background/70 backdrop-blur-xl"
          : "border-b border-transparent",
      )}
    >
      <div className="mx-auto flex h-20 max-w-7xl items-center justify-between px-5 sm:px-8">
        <a href="/#inicio" aria-label={`${site.name} — início`}>
          <Logo />
        </a>

        <nav aria-label="Navegação principal" className="hidden lg:ml-auto lg:block">
          <ul className="flex items-center gap-5 xl:gap-9">
            {nav.map((item) => (
              <li key={item.href}>
                <a
                  href={item.href}
                  className="link-underline text-sm text-muted-foreground transition-colors hover:text-foreground"
                >
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <div className="ml-auto flex items-center gap-1 lg:mr-4">
          <a
            href="/conta"
            aria-label="Minha conta"
            className="p-2 text-muted-foreground transition-colors hover:text-foreground"
          >
            <UserRound className="h-5 w-5" aria-hidden="true" />
          </a>
          <a
            href="/carrinho"
            aria-label="Carrinho"
            className="p-2 text-muted-foreground transition-colors hover:text-foreground"
          >
            <ShoppingCart className="h-5 w-5" aria-hidden="true" />
          </a>
        </div>
        <div className="hidden items-center gap-4 lg:flex">
          <InstagramLink />
          <a
            href={whatsappLink(messages.general)}
            target="_blank"
            rel="noopener noreferrer"
            className="rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-6 py-3 text-sm font-semibold text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-0.5"
          >
            Fazer encomenda
          </a>
        </div>

        <button
          type="button"
          onClick={() => setOpen((v) => !v)}
          aria-expanded={open}
          aria-controls="menu-mobile"
          aria-label={open ? "Fechar menu" : "Abrir menu"}
          className="inline-flex h-11 w-11 items-center justify-center rounded-full border border-border text-foreground ml-2 lg:hidden"
        >
          {open ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
        </button>
      </div>

      <div
        id="menu-mobile"
        hidden={!open}
        className="border-t border-border bg-background/95 backdrop-blur-xl lg:hidden"
      >
        <nav aria-label="Navegação principal (mobile)" className="px-5 py-6">
          <ul className="flex flex-col gap-1">
            {nav.map((item) => (
              <li key={item.href}>
                <a
                  href={item.href}
                  onClick={() => setOpen(false)}
                  className="block rounded-lg px-3 py-3 text-base text-foreground transition-colors hover:bg-secondary"
                >
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
          <a
            href={whatsappLink(messages.general)}
            target="_blank"
            rel="noopener noreferrer"
            onClick={() => setOpen(false)}
            className="mt-5 block rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-6 py-4 text-center text-base font-semibold text-primary-foreground"
          >
            Fazer encomenda
          </a>
          <div className="mt-5">
            <InstagramLink withLabel />
          </div>
        </nav>
      </div>
    </header>
  );
}
