import { useQuery } from "@tanstack/react-query";
import { Field, fieldError, Notice, Panel, primaryButton } from "@/components/market/ui";
import { api, type ApiError, dateTime } from "@/lib/api";
import { Failure, useCommand } from "./shared";

type Settings = {
  configured: boolean;
  token_end: string | null;
  has_secret: boolean;
  test: boolean | null;
  updated_at: string | null;
  webhook_url: string;
};

/** Conta do Mercado Pago que recebe as vendas. As chaves são enviadas e nunca voltam para a tela. */
export function PaymentSettings() {
  const settings = useQuery<{ data: Settings }, ApiError>({
    queryKey: ["admin", "pagamentos"],
    queryFn: () => api("/admin/pagamentos"),
  });
  const command = useCommand();
  if (settings.error) return <Failure error={settings.error} />;
  if (!settings.data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const current = settings.data.data;
  const keep = "Deixe em branco para manter a atual.";
  const problems = Object.keys(command.error?.errors ?? {}).length > 0;
  return (
    <div className="max-w-3xl space-y-6">
      <Notice>
        {!current.configured
          ? "O Mercado Pago ainda não foi configurado. A loja não aceita pedidos até as duas chaves serem salvas."
          : current.test
            ? "Modo de teste: a loja aceita pedidos, mas nenhum dinheiro de verdade é cobrado."
            : "Mercado Pago configurado. As vendas caem na conta dona destas chaves."}
      </Notice>
      <Panel title="Conta do Mercado Pago">
        <form
          className="space-y-5"
          autoComplete="off"
          onSubmit={(event) => {
            event.preventDefault();
            const form = event.currentTarget;
            const data = new FormData(form);
            command.mutate(
              {
                path: "pagamentos",
                method: "PUT",
                body: {
                  token: String(data.get("token")).trim(),
                  webhook_secret: String(data.get("webhook_secret")).trim(),
                  code: String(data.get("code")).trim(),
                },
              },
              { onSuccess: () => form.reset() },
            );
          }}
        >
          <Field
            label="Access Token"
            name="token"
            type="password"
            autoComplete="new-password"
            maxLength={300}
            required={!current.token_end}
            hint={
              current.token_end
                ? `Salvo, termina em ${current.token_end}. ${keep}`
                : "Começa com APP_USR- ou TEST-."
            }
            error={fieldError(command.error, "token")}
          />
          <Field
            label="Assinatura secreta do webhook"
            name="webhook_secret"
            type="password"
            autoComplete="new-password"
            maxLength={200}
            required={!current.has_secret}
            hint={current.has_secret ? `Salva. ${keep}` : "Aparece ao cadastrar o webhook."}
            error={fieldError(command.error, "webhook_secret")}
          />
          <Field
            label="Código do aplicativo autenticador"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={20}
            required
            hint="Protege a conta que recebe as vendas. O Dono e o Administrador do sistema recebem um aviso por e-mail."
            error={fieldError(command.error, "code")}
          />
          {!problems && <Failure error={command.error} />}
          {command.isSuccess && (
            <Notice>Chaves salvas. O Mercado Pago reconheceu o Access Token.</Notice>
          )}
          <button type="submit" className={primaryButton} disabled={command.isPending}>
            {command.isPending ? "Testando…" : "Salvar e testar"}
          </button>
          {current.updated_at && (
            <p className="text-xs text-muted-foreground">
              Última alteração em {dateTime(current.updated_at)}.
            </p>
          )}
        </form>
      </Panel>
      <Panel title="Onde encontrar as chaves">
        <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
          <li>
            Entre em mercadopago.com.br/developers com a conta que vai receber as vendas e abra Suas
            integrações.
          </li>
          <li>Crie uma aplicação do tipo Checkout Pro e copie o Access Token das credenciais.</li>
          <li>
            Em Webhooks, cadastre o endereço abaixo, marque o evento Pagamentos e copie a assinatura
            secreta.
          </li>
        </ol>
        <Field
          label="Endereço do webhook"
          className="mt-5"
          readOnly
          value={current.webhook_url}
          onFocus={(event) => event.target.select()}
        />
        <p className="mt-4 text-xs text-muted-foreground">
          Comece com as credenciais de teste e faça uma compra e um reembolso. Antes de trocar de
          conta, conclua os pedidos aguardando pagamento ou reembolso: a conta nova não enxerga os
          pagamentos da antiga.
        </p>
      </Panel>
    </div>
  );
}
