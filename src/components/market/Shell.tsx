import { getRouteApi, Link, useNavigate, useSearch } from "@tanstack/react-router";
import { Heart, Search, ShoppingCart, UserRound, X } from "lucide-react";
import { useState, type ReactNode } from "react";
import { Footer } from "@/components/site/Footer";
import { Logo } from "@/components/site/Logo";
import { money } from "@/lib/api";
import { useCart, useUser, type AnnouncedCoupon, type User } from "@/lib/market";
import { cn } from "@/lib/utils";
import { PasswordGate } from "./PasswordGate";
import { Notice, primaryButton } from "./ui";

const root = getRouteApi("__root__");

export function Shell({
  children,
  banner,
  footer = true,
}: {
  children: ReactNode;
  /** Faixa de largura total, logo abaixo do topo. */
  banner?: ReactNode;
  /** O painel usa a página sem categorias, cupom e rodapé. */
  footer?: boolean;
}) {
  const { data: user } = useUser();
  const { data: cart } = useCart();
  const navigate = useNavigate();
  const { coupon } = root.useLoaderData();
  const { busca = "" }: { busca?: string } = useSearch({ strict: false });
  const count = cart?.items.reduce((sum, i) => sum + i.quantity, 0) ?? 0;

  return (
    <div className="flex min-h-screen flex-col">
      {footer && coupon && <CouponStrip coupon={coupon} />}
      <header className="on-dark sticky top-0 z-40">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-8 gap-y-3 px-4 py-3 sm:px-8">
          <Link to="/" aria-label="LHK Imports, início">
            <Logo />
          </Link>
          <form
            role="search"
            className="order-last flex w-full overflow-hidden rounded-lg bg-white focus-within:ring-2 focus-within:ring-primary md:order-none md:w-auto md:flex-1"
            onSubmit={(event) => {
              event.preventDefault();
              const text = String(new FormData(event.currentTarget).get("busca") ?? "").trim();
              void navigate({ to: "/", search: text ? { busca: text } : {} });
            }}
          >
            <input
              key={busca}
              name="busca"
              type="search"
              defaultValue={busca}
              maxLength={80}
              aria-label="Buscar produtos"
              placeholder="Busque por produto ou marca"
              className="w-full bg-transparent px-4 py-2.5 text-sm text-neutral-900 outline-none placeholder:text-neutral-500"
            />
            <button
              type="submit"
              aria-label="Buscar"
              className="bg-primary px-4 text-primary-foreground hover:opacity-90"
            >
              <Search className="h-5 w-5" aria-hidden="true" />
            </button>
          </form>
          <nav aria-label="Principal" className="ml-auto flex items-center gap-3 text-sm sm:gap-5">
            {user && user.permissions.length > 0 && (
              <Link to="/admin" className="hover:text-gold">
                Painel
              </Link>
            )}
            <Link
              to={user ? "/conta" : "/entrar"}
              className="flex items-center gap-2 py-2 hover:text-gold"
            >
              <UserRound className="h-5 w-5" aria-hidden="true" />
              <span className={cn("max-w-24 truncate", user && "sr-only sm:not-sr-only")}>
                {user ? user.name.split(" ")[0] : "Entrar"}
              </span>
            </Link>
            {user && (
              <Link
                to="/conta"
                search={{ aba: "favoritos" }}
                aria-label="Favoritos"
                className="hidden p-2 hover:text-gold sm:block"
              >
                <Heart className="h-5 w-5" aria-hidden="true" />
              </Link>
            )}
            <Link
              to="/carrinho"
              aria-label={`Carrinho, ${count} ${count === 1 ? "item" : "itens"}`}
              className="relative p-2 hover:text-gold"
            >
              <ShoppingCart className="h-5 w-5" aria-hidden="true" />
              {count > 0 && (
                <span className="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-primary px-1 text-center text-xs font-semibold text-primary-foreground">
                  {count}
                </span>
              )}
            </Link>
          </nav>
        </div>
        {footer && <CategoryNav />}
      </header>
      {banner}
      <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-8">{children}</main>
      {footer && <Footer />}
      <PasswordGate />
    </div>
  );
}

/** Categorias principais em todas as páginas da loja. */
function CategoryNav() {
  const { categories } = root.useLoaderData();
  const { categoria, ofertas }: { categoria?: string; ofertas?: 1 } = useSearch({ strict: false });
  if (categories.length === 0) return null;
  const current = categories.find((category) => category.slug === categoria);
  const item = (active: boolean) =>
    cn(
      "block border-b-2 px-3 py-2.5 text-sm whitespace-nowrap transition-colors",
      active ? "border-gold text-gold" : "border-transparent hover:text-gold",
    );
  return (
    <nav aria-label="Categorias" className="border-t border-border">
      <ul className="mx-auto flex max-w-7xl overflow-x-auto px-1 sm:px-5">
        <li>
          <Link to="/" search={{ ofertas: 1 }} className={item(Boolean(ofertas))}>
            Ofertas
          </Link>
        </li>
        {categories
          .filter((category) => category.parent_id === null)
          .map((category) => (
            <li key={category.id}>
              <Link
                to="/"
                search={{ categoria: category.slug }}
                className={item(category.id === (current?.parent_id ?? current?.id))}
              >
                {category.name}
              </Link>
            </li>
          ))}
      </ul>
    </nav>
  );
}

function CouponStrip({ coupon }: { coupon: AnnouncedCoupon }) {
  const [open, setOpen] = useState(true);
  if (!open) return null;
  const benefit =
    coupon.type === "percentual"
      ? `${coupon.value}% de desconto`
      : coupon.type === "valor"
        ? `${money(coupon.value)} de desconto`
        : "entrega grátis";
  return (
    <aside
      aria-label="Cupom"
      className="flex items-center justify-center gap-3 bg-primary px-4 py-1.5 text-sm text-primary-foreground"
    >
      <p>
        Cupom <strong className="font-mono">{coupon.code}</strong>: {benefit}
        {coupon.min_items_cents > 0 && ` em compras a partir de ${money(coupon.min_items_cents)}`}
      </p>
      <button
        type="button"
        aria-label="Fechar aviso"
        onClick={() => setOpen(false)}
        className="p-1"
      >
        <X className="h-4 w-4" aria-hidden="true" />
      </button>
    </aside>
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
