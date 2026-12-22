import { money } from "@/lib/api";
import { statusLabel } from "@/components/market/ui";

/** Texto e cor de cada resultado. */
export const RESULTS: Record<string, [string, string]> = {
  sucesso: ["Sucesso", "text-success"],
  erro: ["Erro", "text-destructive"],
  pendente: ["Pendente", "text-gold"],
  negado: ["Negado", "text-destructive"],
};
export const METHODS: Record<string, string> = {
  pix: "PIX",
  credito: "Cartão de crédito",
  debito: "Cartão de débito",
  boleto: "Boleto",
  outros: "Outros",
};
export const PAYMENT_STATUS: Record<string, string> = {
  iniciado: "Iniciado",
  pendente: "Pendente",
  em_processamento: "Em processamento",
  aprovado: "Aprovado",
  recusado: "Recusado",
  cancelado: "Cancelado",
  expirado: "Expirado",
  falha_comunicacao: "Falha de comunicação",
};
const ROLES: Record<string, string> = {
  cliente: "Cliente",
  atendimento: "Funcionário (Atendimento)",
  estoquista: "Funcionário (Estoquista)",
  financeiro: "Funcionário (Financeiro)",
  gerente: "Funcionário (Gerente)",
  admin: "Funcionário (Administrador da loja)",
  proprietario: "Dono",
  master: "Administrador do sistema",
};
const PROFILE_STATUS: Record<string, string> = {
  pending_invitation: "Aguardando a pessoa abrir o convite",
  pending_email_verification: "Aguardando o código do e-mail",
  pending_mfa_setup: "Aguardando configurar o autenticador",
  active: "Ativo",
  cancelled: "Cancelado",
  expired: "Vencido",
};

const LABELS: Record<string, string> = {
  name: "Nome",
  nome: "Nome",
  email: "E-mail",
  id: "Número",
  title: "Título",
  subtitle: "Subtítulo",
  summary: "Resumo",
  description: "Descrição",
  status: "Situação",
  featured: "Destaque",
  category_id: "Categoria (número)",
  brand_id: "Marca (número)",
  parent_id: "Categoria mãe (número)",
  slug: "Endereço na loja",
  sku: "SKU",
  barcode: "Código de barras",
  price_cents: "Preço",
  promo_price_cents: "Preço promocional",
  promo_starts_at: "Início da promoção",
  promo_ends_at: "Fim da promoção",
  cost_cents: "Custo",
  min_stock: "Estoque mínimo",
  active: "Ativo",
  announced: "Divulgado na loja",
  weight_g: "Peso (g)",
  height_cm: "Altura (cm)",
  width_cm: "Largura (cm)",
  length_cm: "Comprimento (cm)",
  code: "Código",
  type: "Tipo",
  value: "Valor",
  days: "Prazo (dias)",
  states: "Estados",
  link: "Link",
  image_path: "Imagem",
  free_above_cents: "Entrega grátis acima de",
  min_items_cents: "Compra mínima",
  max_uses: "Limite de usos",
  starts_at: "Início",
  ends_at: "Fim",
  opcao: "Opção",
  variacao: "Número da opção",
  situacao: "Situação",
  pagamento: "Pagamento",
  solicitacao: "Número da solicitação",
  usuario: "Usuário",
  codigo: "Código",
  endereco: "Endereço",
  metodo: "Método",
  transacao_interna: "Transação interna",
  transportadora: "Transportadora",
  devolvido_centavos: "Devolvido",
  ja_devolvido_centavos: "Já devolvido",
  impressao_digital: "Impressão digital",
  gateway: "Gateway",
  nova_tentativa_automatica: "Nova tentativa automática",
  webhook_evento: "Número do aviso (webhook)",
  webhook_assinatura: "Assinatura do aviso",
};

export const auditDateTime = (value: string) =>
  new Date(value).toLocaleString("pt-BR", { dateStyle: "short", timeStyle: "medium" });

/** "valor_original_centavos" → "Valor original". */
export function fieldLabel(key: string): string {
  const text = LABELS[key] ?? key.replace(/_(centavos|cents)$/, "").replaceAll("_", " ");
  return text.charAt(0).toUpperCase() + text.slice(1);
}

export function fieldValue(key: string, value: unknown): string {
  if (value === null || value === undefined || value === "") return "Sem valor";
  if (Array.isArray(value)) return value.map((item) => fieldValue("", item)).join(" ") || "Nenhum";
  if (typeof value === "object")
    return Object.entries(value)
      .map(([inner, item]) => `${fieldLabel(inner)}: ${fieldValue(inner, item)}`)
      .join(", ");
  if (/_(centavos|cents)$/.test(key) && Number.isFinite(Number(value))) return money(Number(value));
  if (typeof value === "boolean") return value ? "Sim" : "Não";
  if (["active", "featured", "announced"].includes(key)) return Number(value) ? "Sim" : "Não";
  const text = String(value);
  if (["perfil", "anterior", "solicitado", "final"].includes(key)) return ROLES[text] ?? text;
  if (["status", "situacao", "pedido", "pagamento"].includes(key))
    return PROFILE_STATUS[text] ?? PAYMENT_STATUS[text] ?? statusLabel(text);
  return text;
}
