import { createFileRoute, Link } from "@tanstack/react-router";
import type { ReactNode } from "react";
import { Audit } from "@/components/admin/Audit";
import { Orders, Requests } from "@/components/admin/Orders";
import { Pending, Reports } from "@/components/admin/Overview";
import { ContactSettings } from "@/components/admin/ContactSettings";
import { PaymentSettings } from "@/components/admin/PaymentSettings";
import { Customers } from "@/components/admin/People";
import { Groups, Products, Stock } from "@/components/admin/Products";
import { Banners, Coupons, Reviews, Shipping } from "@/components/admin/Store";
import { Team, Users } from "@/components/admin/Users";
import { RequireUser, Shell } from "@/components/market/Shell";
import { Notice, Select } from "@/components/market/ui";
import type { User } from "@/lib/market";
import { cn } from "@/lib/utils";

export const Route = createFileRoute("/admin")({
  validateSearch: (raw: Record<string, unknown>): { aba?: string } =>
    typeof raw["aba"] === "string" ? { aba: raw["aba"] } : {},
  head: () => ({
    meta: [{ title: "Painel | LHK Imports" }, { name: "robots", content: "noindex, nofollow" }],
  }),
  component: () => (
    <Shell footer={false}>
      <RequireUser>
        {(user) =>
          user.permissions.length === 0 ? (
            <Notice tone="error">Você não tem acesso a esta área.</Notice>
          ) : !user.mfa ? (
            <Notice>
              Para abrir o painel, ative a{" "}
              <Link to="/conta" search={{ aba: "seguranca" }} className="underline">
                verificação em duas etapas
              </Link>
              .
            </Notice>
          ) : (
            <AdminPanel user={user} />
          )
        }
      </RequireUser>
    </Shell>
  ),
});

function AdminPanel({ user }: { user: User }) {
  const { aba } = Route.useSearch();
  const navigate = Route.useNavigate();
  const open = (id: string) => void navigate({ search: { aba: id } });
  const can = (permission: string) => user.permissions.includes(permission);

  // Esconder a aba é só conforto: a API confere a permissão em cada chamada.
  const tabs: { id: string; label: string; permission: string; view: () => ReactNode }[] = [
    {
      id: "inicio",
      label: "Início",
      permission: "pedidos.ver",
      view: () => <Pending onOpen={open} />,
    },
    {
      id: "pedidos",
      label: "Pedidos",
      permission: "pedidos.ver",
      view: () => (
        <Orders canOperate={can("pedidos.operar")} canRefund={can("pagamentos.reembolsar")} />
      ),
    },
    {
      id: "solicitacoes",
      label: "Solicitações",
      permission: "solicitacoes.gerir",
      view: () => <Requests />,
    },
    {
      id: "produtos",
      label: "Produtos",
      permission: "produtos.gerir",
      view: () => <Products canCost={can("custos.ver")} canStock={can("estoque.gerir")} />,
    },
    {
      id: "categorias",
      label: "Categorias e marcas",
      permission: "produtos.gerir",
      view: () => <Groups />,
    },
    { id: "estoque", label: "Estoque", permission: "estoque.gerir", view: () => <Stock /> },
    { id: "cupons", label: "Cupons", permission: "promocoes.gerir", view: () => <Coupons /> },
    { id: "entregas", label: "Entregas", permission: "entregas.gerir", view: () => <Shipping /> },
    { id: "banners", label: "Banners", permission: "vitrine.gerir", view: () => <Banners /> },
    { id: "avaliacoes", label: "Avaliações", permission: "vitrine.gerir", view: () => <Reviews /> },
    { id: "clientes", label: "Clientes", permission: "clientes.ver", view: () => <Customers /> },
    {
      id: "relatorios",
      label: "Relatórios",
      permission: "relatorios.ver",
      view: () => <Reports />,
    },
    {
      id: "pagamentos",
      label: "Pagamentos",
      permission: "pagamentos.configurar",
      view: () => <PaymentSettings />,
    },
    {
      id: "contato",
      label: "SMS e WhatsApp",
      permission: "contato.configurar",
      view: () => <ContactSettings />,
    },
    {
      id: "usuarios",
      label: "Usuários",
      permission: "usuarios.gerir",
      view: () => <Users me={user} />,
    },
    {
      id: "equipe",
      label: "Equipe",
      permission: "usuarios.gerir",
      view: () => <Team me={user} />,
    },
    {
      id: "auditoria",
      label: "Auditoria",
      permission: "auditoria.ver",
      view: () => <Audit canExport={can("auditoria.exportar")} />,
    },
  ];
  const allowed = tabs.filter((tab) => can(tab.permission));
  const current = allowed.find((tab) => tab.id === aba) ?? allowed[0];
  if (!current) return null;
  return (
    <>
      <Select
        label="Área"
        value={current.id}
        onChange={(event) => open(event.target.value)}
        className="mb-6 lg:hidden"
      >
        {allowed.map((tab) => (
          <option key={tab.id} value={tab.id}>
            {tab.label}
          </option>
        ))}
      </Select>
      <div className="grid grid-cols-1 items-start gap-10 lg:grid-cols-[190px_1fr]">
        <nav aria-label="Áreas do painel" className="sticky top-24 hidden lg:block">
          <ul className="space-y-1">
            {allowed.map((tab) => (
              <li key={tab.id}>
                <button
                  type="button"
                  onClick={() => open(tab.id)}
                  aria-current={current.id === tab.id ? "page" : undefined}
                  className={cn(
                    "w-full rounded-lg px-3 py-2.5 text-left text-sm transition-colors",
                    current.id === tab.id
                      ? "bg-accent text-gold"
                      : "text-muted-foreground hover:text-foreground",
                  )}
                >
                  {tab.label}
                </button>
              </li>
            ))}
          </ul>
        </nav>
        <section key={current.id} aria-labelledby="area" className="min-w-0">
          <h1 id="area" className="mb-6 font-display text-3xl text-foreground sm:text-4xl">
            {current.id === "inicio" ? "Painel" : current.label}
          </h1>
          {current.view()}
        </section>
      </div>
    </>
  );
}
