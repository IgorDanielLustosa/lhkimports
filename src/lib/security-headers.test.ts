import { expect, test } from "vitest";
import { withSecurityHeaders } from "./security-headers";

test("adiciona proteções sem alterar status, corpo ou cabeçalhos existentes", async () => {
  const result = withSecurityHeaders(
    new Response("ok", { status: 404, headers: { "content-type": "text/plain" } }),
    "abc123",
    true,
  );
  expect(result.status).toBe(404);
  expect(await result.text()).toBe("ok");
  expect(result.headers.get("content-type")).toBe("text/plain");
  expect(result.headers.get("x-frame-options")).toBe("DENY");
  const policy = result.headers.get("content-security-policy") ?? "";
  expect(policy).toContain("frame-ancestors 'none'");
  expect(policy).toContain("script-src 'self' 'nonce-abc123';");
  expect(policy.match(/script-src[^;]*/)?.[0]).not.toContain("unsafe-inline");
});
