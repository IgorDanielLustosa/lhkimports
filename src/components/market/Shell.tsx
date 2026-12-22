import { Link, useNavigate } from "@tanstack/react-router";
import { Search, ShoppingCart, UserRound } from "lucide-react";
import type { ReactNode } from "react";
import { Footer } from "@/components/site/Footer";
import { Logo } from "@/components/site/Logo";
import { useCart, useUser, type User } from "@/lib/market";
import { cn } from "@/lib/utils";
import { PasswordGate } from "./PasswordGate";
import { Notice, primaryButton } from "./ui";

export function Shell({
  children,
  search = "",
  footer = true,
}: {
  children: ReactNode;
  search?: string;
  footer?: boolean;
}) {
  const { data: user } = useUser();
  const { data: cart } = useCart();
  const navigate = useNavigate();
  const count = cart?.items.reduce((sum, i) => sum + i.quantity, 0) ?? 0;

  return (
    <div className="flex min-h-screen flex-col">
      <header className="sticky top-0 z-40 border-b border-border bg-background/90 backdrop-blur-xl">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-3 px-5 py-3 sm:px-8">
          <Link to="/" aria-label="LHK Imports, início">
            <Logo />
          </Link>
          <form
            role="search"
            className="order-last flex w-full items-center gap-2 rounded-full border border-input px-4 focus-within:border-gold md:order-none md:w-auto md:flex-1"
            onSubmit={(event) => {
              event.preventDefault();
              const busca = String(new FormData(event.currentTarget).get("busca") ?? "").trim();
              void navigate({ to: "/loja", search: busca ? { busca } : {} });
            }}
          >
            <Search className="h-4 w-4 shrink-0 text-gold" aria-hidden="true" />
            <input
              key={search}
              name="busca"
              type="search"
              defaultValue={search}
              maxLength={80}
              aria-label="Buscar produtos"
              placeholder="Buscar produtos e marcas"
              className="w-full bg-transparent py-2.5 text-sm outline-none placeholder:text-muted-foreground"
            />
          </form>
          <nav
            aria-label="Principal"
            className="ml-auto flex items-center gap-4 text-sm text-muted-foreground sm:gap-5"
          >
            <Link to="/loja" className="hidden hover:text-foreground sm:block">
              Loja
            </Link>
            {user && user.permissions.length > 0 && (
              <Link to="/admin" className="hover:text-foreground">
                Painel
              </Link>
            )}
            <Link
              to={user ? "/conta" : "/entrar"}
              className="flex items-center gap-2 py-2 hover:text-foreground"
            >
              <UserRound className="h-5 w-5" aria-hidden="true" />
              <span className={cn("max-w-24 truncate", user && "sr-only sm:not-sr-only")}>
                {user ? user.name.split(" ")[0] : "Entrar"}
              </span>
            </Link>
            <Link
              to="/carrinho"
              aria-label={`Carrinho, ${count} ${count === 1 ? "item" : "itens"}`}
              className="relative p-2 hover:text-foreground"
            >
              <ShoppingCart className="h-5 w-5" aria-hidden="true" />
              {count > 0 && (
                <span className="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-gold px-1 text-center text-xs font-semibold text-primary-foreground">
                  {count}
                </span>
              )}
            </Link>
          </nav>
        </div>
      </header>
      <main className="mx-auto w-full max-w-7xl flex-1 px-5 py-8 sm:px-8 sm:py-10">{children}</main>
      {footer && <Footer />}
      <PasswordGate />
    </div>
  );
}

export function PageTitle({ children }: { children: ReactNode }) {
  return <h1 className="mb-6 font-display text-3xl text-foreground sm:text-4xl">{children}</h1>;
}

/** Mostra o conteúdo só para quem entrou. A proteção real é feita pela API. */
export function RequireUser({ children }: { children: (user: User) => ReactNode }) {
  const { data: user, isPending, error } = useUser();
  if (isPending) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!user)
    return (
      <div className="mx-auto max-w-md py-12 text-center">
        <p className="mb-6 text-muted-foreground">Entre na sua conta para continuar.</p>
        <Link to="/entrar" className={primaryButton}>
          Entrar
        </Link>
      </div>
    );
  return <>{children(user)}</>;
}
