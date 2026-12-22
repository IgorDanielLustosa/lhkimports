import { requestPassword } from "./password-gate";

/** Endereço interno da API, usado só pelo servidor da loja. */
export const API_ORIGIN = (
  import.meta.env["VITE_API_URL"] ??
  (import.meta.env.DEV ? "http://localhost:8000" : "https://api.lhkimports.com.br")
).replace(/\/$/, "");

/** O navegador usa o próprio endereço da loja; src/lib/server-proxy.ts repassa à API. */
const API_URL = import.meta.env.SSR ? API_ORIGIN : "/api";

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly errors: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

const FALLBACK: Record<number, string> = {
  0: "Este serviço não está disponível agora. Tente de novo em alguns minutos.",
  401: "Entre na sua conta para continuar.",
  403: "Você não tem acesso a esta área.",
  410: "Este link não vale mais.",
  404: "Não encontrado.",
  419: "Sua sessão expirou. Atualize a página.",
  429: "Muitas tentativas. Aguarde um pouco e tente de novo.",
};

const BLOCKED =
  "A rede em que você está bloqueou este pedido antes de chegar à loja. Tente por outra internet, como a do celular.";

type Options = { method?: "GET" | "POST" | "PUT" | "DELETE"; body?: unknown };

function csrfToken(): string | undefined {
  const value = document.cookie.split("; ").find((item) => item.startsWith("XSRF-TOKEN="));
  return value && decodeURIComponent(value.slice("XSRF-TOKEN=".length));
}

/** Chama a API com a sessão por cookie. Nenhum token é guardado no navegador. */
export async function api<T>(path: string, { method = "GET", body }: Options = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" };

  try {
    if (method !== "GET") {
      if (!csrfToken()) await fetch(`${API_URL}/sanctum/csrf-cookie`, { credentials: "include" });
      headers["X-XSRF-TOKEN"] = csrfToken() ?? "";
    }
    const isForm = body instanceof FormData;
    if (body !== undefined && !isForm) headers["Content-Type"] = "application/json";

    const init: RequestInit = {
      method,
      headers,
      credentials: "include",
      signal: AbortSignal.timeout(body instanceof FormData ? 60_000 : 15_000),
    };
    if (body !== undefined) init.body = isForm ? body : JSON.stringify(body);
    const response = await fetch(`${API_URL}/v1${path}`, init);

    // Ação sensível: pede a senha e repete uma vez.
    if (response.status === 423 && (await requestPassword())) {
      return await api<T>(path, { method, body });
    }

    const data: unknown = await response.json().catch(() => null);
    if (!response.ok) {
      // A API sempre explica o 403. Sem explicação, a recusa veio de algo no caminho.
      if (response.status === 403 && data === null) throw new ApiError(BLOCKED, 403);
      const error = (data ?? {}) as { message?: string; errors?: Record<string, string[]> };
      const first = error.errors && Object.values(error.errors)[0]?.[0];
      const message =
        first ??
        (response.status >= 500 && response.status !== 503
          ? "Ocorreu um erro do nosso lado. Tente novamente."
          : response.status === 403 && error.message && !error.message.startsWith("Your email")
            ? error.message
            : [409, 410, 422, 503].includes(response.status) ||
                (response.status === 429 && !error.message?.startsWith("Too Many"))
              ? (error.message ?? FALLBACK[response.status])
              : FALLBACK[response.status]);
      throw new ApiError(message || "Não foi possível concluir.", response.status, error.errors);
    }
    return data as T;
  } catch (error) {
    if (error instanceof ApiError) throw error;
    throw new ApiError(FALLBACK[0]!, 0);
  }
}

const brl = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
export const money = (cents: number) => brl.format(cents / 100);

/** Baixa um arquivo da API usando a sessão atual. */
export async function download(path: string, filename: string): Promise<void> {
  const response = await fetch(`${API_URL}/v1${path}`, { credentials: "include" }).catch(
    () => null,
  );
  if (!response?.ok) {
    const error = (await response?.json().catch(() => null)) as { message?: string } | null;
    throw new ApiError(
      (response?.status === 422 && error?.message) ||
        FALLBACK[response?.status ?? 0] ||
        "Não foi possível gerar o arquivo.",
      response?.status ?? 0,
    );
  }
  const link = document.createElement("a");
  link.href = URL.createObjectURL(await response.blob());
  link.download = filename;
  link.click();
  URL.revokeObjectURL(link.href);
}

/** "1.234,56" → 123456. Retorna null quando o texto não é um valor. */
export function parseMoney(text: string): number | null {
  const clean = text.replace(/[R$\s]/g, "");
  if (!/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/.test(clean)) return null;
  const [reais = "0", cents = ""] = clean.replace(/\./g, "").split(",");
  return Number(reais) * 100 + Number(cents.padEnd(2, "0"));
}

export const moneyInput = (cents: number) => (cents / 100).toFixed(2).replace(".", ",");

/** Final do identificador: suficiente para conversar sobre um pedido. */
export const orderNumber = (id: string) => `#${id.slice(-8).toUpperCase()}`;

export const dateTime = (value: string) =>
  new Date(value).toLocaleString("pt-BR", { dateStyle: "short", timeStyle: "short" });
