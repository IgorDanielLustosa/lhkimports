import { expect, test } from "vitest";
import { withSecurityHeaders } from "./security-headers";

test("adiciona proteções sem alterar status, corpo ou cabeçalhos existentes", async () => {
  const result = withSecurityHeaders(
    new Response("ok", { status: 404, headers: { "content-type": "text/plain" } }),
  );
  expect(result.status).toBe(404);
  expect(await result.text()).toBe("ok");
  expect(result.headers.get("content-type")).toBe("text/plain");
  expect(result.headers.get("x-frame-options")).toBe("DENY");
  expect(result.headers.get("content-security-policy")).toContain("frame-ancestors 'none'");
});
