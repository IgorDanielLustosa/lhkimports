/** Cabeçalhos das páginas geradas pelo servidor. */
const securityHeaders: Record<string, string> = {
  "Strict-Transport-Security": "max-age=31536000",
  "X-Content-Type-Options": "nosniff",
  "X-Frame-Options": "DENY",
  "Referrer-Policy": "strict-origin-when-cross-origin",
  "Permissions-Policy": "camera=(), microphone=(), geolocation=(), payment=()",
};

/** Cabeçalho interno que leva o número da página até o roteador. O valor vindo de fora é sempre trocado. */
export const NONCE_HEADER = "x-csp-nonce";

/** Só roda o script com o número sorteado para esta página. No desenvolvimento, o Vite precisa de scripts livres. */
function contentSecurityPolicy(nonce: string, strict: boolean): string {
  const base =
    "base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'none'; upgrade-insecure-requests";
  if (!strict) return base;
  return [
    "default-src 'self'",
    `script-src 'self' 'nonce-${nonce}'`,
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com",
    "img-src 'self' data: blob:",
    "connect-src 'self'",
    "frame-src 'none'",
    base,
  ].join("; ");
}

export function withSecurityHeaders(
  response: Response,
  nonce: string,
  strict: boolean = import.meta.env.PROD,
): Response {
  const headers = new Headers(response.headers);
  for (const [name, value] of Object.entries(securityHeaders)) headers.set(name, value);
  headers.set("Content-Security-Policy", contentSecurityPolicy(nonce, strict));
  return new Response(response.body, {
    status: response.status,
    statusText: response.statusText,
    headers,
  });
}
