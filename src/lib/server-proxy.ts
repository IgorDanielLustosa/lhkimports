/**
 * O navegador fala só com o endereço da loja: "/api/…" é repassado à API por aqui.
 * Só os caminhos e cabeçalhos listados passam.
 */
const PATHS = /^\/api(\/v1\/(?!webhooks\/).+|\/sanctum\/csrf-cookie|\/storage\/.+)$/;
const METHODS = ["GET", "HEAD", "POST", "PUT", "DELETE"];
const REQUEST_HEADERS = [
  "accept",
  "content-type",
  "cookie",
  "origin",
  "referer",
  "user-agent",
  "x-xsrf-token",
];
const RESPONSE_HEADERS = [
  "cache-control",
  "content-disposition",
  "content-type",
  "etag",
  "last-modified",
  "location",
  "retry-after",
];
/** Cookies que valiam para todos os subdomínios. São apagados para não confundir com os novos. */
const OLD_SESSION = "lhk-imports-session";
const OLD_COOKIES = [OLD_SESSION, "XSRF-TOKEN"].map(
  (name) => `${name}=; Domain=lhkimports.com.br; Path=/; Max-Age=0; Secure; SameSite=Lax`,
);

/** As fotos têm até 5 MB; o resto são formulários pequenos. */
const MAX_BODY = 8 * 1024 * 1024;

const json = (status: number, message: string) =>
  Response.json({ message }, { status, headers: { "cache-control": "no-store" } });

/** A hospedagem acrescenta o visitante no fim da lista; o começo pode ser inventado por ele. */
export const visitorIp = (headers: Headers) =>
  headers.get("x-real-ip")?.trim() || headers.get("x-forwarded-for")?.split(",").pop()?.trim();

/** Devolve null quando o pedido não é para a API. */
export async function proxyApi(
  request: Request,
  upstream: string,
  key: string | undefined,
): Promise<Response | null> {
  const url = new URL(request.url);
  if (url.pathname !== "/api" && !url.pathname.startsWith("/api/")) return null;
  const path = PATHS.exec(url.pathname)?.[1];
  if (!path) return json(404, "Não encontrado.");
  if (!METHODS.includes(request.method)) return json(405, "Operação não permitida.");
  if (Number(request.headers.get("content-length") ?? 0) > MAX_BODY)
    return json(413, "Arquivo grande demais.");

  const headers = new Headers();
  for (const name of REQUEST_HEADERS) {
    const value = request.headers.get(name);
    if (value !== null) headers.set(name, value);
  }
  const ip = visitorIp(request.headers);
  if (key && ip) {
    headers.set("x-lhk-proxy-key", key);
    headers.set("x-lhk-client-ip", ip);
  }

  try {
    const init: RequestInit = {
      method: request.method,
      headers,
      redirect: "manual",
      signal: AbortSignal.timeout(60_000),
    };
    if (request.method !== "GET" && request.method !== "HEAD") {
      const body = await request.arrayBuffer();
      if (body.byteLength > MAX_BODY) return json(413, "Arquivo grande demais.");
      if (body.byteLength > 0) init.body = body;
    }
    const response = await fetch(`${upstream}${path}${url.search}`, init);
    const result = new Headers({
      "content-security-policy": "default-src 'none'; frame-ancestors 'none'",
      "x-content-type-options": "nosniff",
    });
    for (const name of RESPONSE_HEADERS) {
      const value = response.headers.get(name);
      if (value !== null) result.set(name, value);
    }
    for (const cookie of response.headers.getSetCookie()) result.append("set-cookie", cookie);
    if (request.headers.get("cookie")?.includes(`${OLD_SESSION}=`))
      for (const cookie of OLD_COOKIES) result.append("set-cookie", cookie);
    // O nome da foto é único: uma foto nova sempre tem outro endereço.
    if (path.startsWith("/storage/") && response.ok)
      result.set("cache-control", "public, max-age=604800");
    return new Response(response.body, { status: response.status, headers: result });
  } catch (error) {
    // Sem o endereço nem os dados do pedido.
    console.error("API indisponível:", error instanceof Error ? error.name : "erro");
    return json(503, "Este serviço não está disponível agora. Tente de novo em alguns minutos.");
  }
}
