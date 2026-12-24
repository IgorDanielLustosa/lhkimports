import { afterEach, expect, test, vi } from "vitest";
import { proxyApi } from "./server-proxy";

const send = (path: string, init: RequestInit = {}, key: string | undefined = "chave") =>
  proxyApi(new Request(`https://loja.test${path}`, init), "https://api.test", key);
const fake = (response: () => Response) => {
  const mock = vi.fn(async (_url: string, _init: RequestInit) => response());
  vi.stubGlobal("fetch", mock);
  return mock;
};
afterEach(() => vi.unstubAllGlobals());

test("páginas da loja não passam pela API", async () => {
  expect(await send("/entrar")).toBeNull();
  expect(await send("/apiario")).toBeNull();
});

test("só os caminhos previstos chegam à API", async () => {
  const mock = fake(() => new Response());
  for (const path of [
    "/api",
    "/api/up",
    "/api/v1/../.env",
    "/api/.env",
    "/api/v1/webhooks/mercadopago",
  ])
    expect((await send(path))?.status).toBe(404);
  expect((await send("/api/v1/eu", { method: "PATCH" }))?.status).toBe(405);
  expect(mock).not.toHaveBeenCalled();
});

test("repassa o pedido, os cookies e o endereço real do visitante", async () => {
  const mock = fake(() => {
    const headers = new Headers({ "content-type": "application/json", server: "x" });
    headers.append("set-cookie", "a=1; HttpOnly");
    headers.append("set-cookie", "b=2");
    return new Response("{}", { status: 422, headers });
  });
  const response = await send("/api/v1/entrar?x=1", {
    method: "POST",
    body: '{"a":1}',
    headers: {
      "x-forwarded-for": "1.1.1.1, 9.9.9.9",
      "x-lhk-client-ip": "6.6.6.6",
      "x-lhk-proxy-key": "falsa",
      "x-xsrf-token": "t",
    },
  });
  const [url, init] = mock.mock.calls[0]!;
  const sent = init.headers as Headers;
  expect(url).toBe("https://api.test/v1/entrar?x=1");
  expect([
    sent.get("x-lhk-client-ip"),
    sent.get("x-lhk-proxy-key"),
    sent.get("x-xsrf-token"),
  ]).toEqual(["9.9.9.9", "chave", "t"]);
  expect(sent.has("x-forwarded-for")).toBe(false);
  expect(response?.status).toBe(422);
  expect(response?.headers.getSetCookie()).toEqual(["a=1; HttpOnly", "b=2"]);
  expect(response?.headers.has("server")).toBe(false);
});

test("API fora do ar e arquivo grande dão erros claros", async () => {
  vi.spyOn(console, "error").mockImplementation(() => {});
  fake(() => {
    throw new TypeError("rede");
  });
  expect((await send("/api/v1/eu"))?.status).toBe(503);
  const big = { method: "POST", body: new Uint8Array(9 * 1024 * 1024) };
  expect((await send("/api/v1/admin/banners", big))?.status).toBe(413);
});

test("apaga os cookies antigos, que valiam para todos os subdomínios", async () => {
  fake(() => new Response("{}", { headers: { "set-cookie": "__Host-lhk-sessao=novo; Path=/" } }));
  const old = await send("/api/v1/eu", {
    headers: { cookie: "lhk-imports-session=velho; XSRF-TOKEN=velho" },
  });
  const cookies = old?.headers.getSetCookie() ?? [];
  expect(cookies).toHaveLength(3);
  expect(cookies[1]).toMatch(/^lhk-imports-session=; Domain=lhkimports\.com\.br; .*Max-Age=0/);
  const fresh = await send("/api/v1/eu", { headers: { cookie: "__Host-lhk-sessao=novo" } });
  expect(fresh?.headers.getSetCookie()).toHaveLength(1);
});
