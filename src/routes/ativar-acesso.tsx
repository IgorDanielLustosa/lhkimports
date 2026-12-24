import { useQueryClient } from "@tanstack/react-query";
import { createFileRoute, Link } from "@tanstack/react-router";
import { useEffect, useState, type FormEvent, type ReactNode } from "react";
import { LoginForm } from "@/components/account/LoginForm";
import { MfaQr, RecoveryCodes } from "@/components/account/mfa";
import { PageTitle, Shell } from "@/components/market/Shell";
import {
  Field,
  fieldError,
  Notice,
  Panel,
  primaryButton,
  secondaryButton,
} from "@/components/market/ui";
import { api, dateTime } from "@/lib/api";
import { useAction, useApi, useUser, type Activation, type User } from "@/lib/market";
import { cn } from "@/lib/utils";

export const Route = createFileRoute("/ativar-acesso")({
  head: () => ({
    meta: [
      { title: "Ativar novo perfil | LHK Imports" },
      { name: "robots", content: "noindex" },
      { name: "referrer", content: "same-origin" },
    ],
  }),
  component: AtivarAcesso,
});

const post = <T,>(path: string, body?: unknown) => api<T>(path, { method: "POST", body });
const codeFrom = (event: FormEvent<HTMLFormElement>) => {
  event.preventDefault();
  return String(new FormData(event.currentTarget).get("code")).replace(/\s/g, "");
};

function AtivarAcesso() {
  // undefined: ainda lendo o endereço. O token fica só na memória desta página.
  const [token, setToken] = useState<string | null>();
  const [done, setDone] = useState<{ to: string; codes: string[] | null }>();
  const { data: user, isPending, error } = useUser();

  useEffect(() => {
    const read = () => {
      const value = new URLSearchParams(window.location.hash.slice(1)).get("token");
      setToken((current) => value ?? current ?? null);
      // Tira o token do endereço e do histórico.
      if (value) window.history.replaceState(window.history.state, "", window.location.pathname);
    };
    read();
    window.addEventListener("hashchange", read);
    return () => window.removeEventListener("hashchange", read);
  }, []);

  return (
    <Shell>
      <div className="mx-auto max-w-lg">
        <PageTitle>Ativar novo perfil</PageTitle>
        {done ? (
          <Done {...done} />
        ) : error ? (
          <Notice tone="error">{error.message}</Notice>
        ) : token === undefined || isPending ? (
          <p className="text-sm text-muted-foreground">Carregando…</p>
        ) : token ? (
          <Invite
            key={token}
            token={token}
            user={user ?? null}
            onConfirmed={() => setToken(null)}
          />
        ) : user ? (
          <Continue user={user} onDone={setDone} />
        ) : (
          <Panel title="Entre para continuar">
            <LoginForm onDone={() => undefined} />
          </Panel>
        )}
      </div>
    </Shell>
  );
}

const STEPS = ["Convite", "E-mail", "Autenticador"];

function Steps({ current }: { current: number }) {
  return (
    <ol className="mb-6 grid grid-cols-3 gap-2" aria-label="Etapas da ativação">
      {STEPS.map((label, index) => (
        <li
          key={label}
          aria-current={index === current ? "step" : undefined}
          className={cn(
            "border-t-4 pt-2 text-xs sm:text-sm",
            index < current && "border-success text-success",
            index === current && "border-gold font-semibold text-foreground",
            index > current && "border-border text-muted-foreground",
          )}
        >
          {index + 1}. {label}
          {index < current && <span className="sr-only"> (concluída)</span>}
        </li>
      ))}
    </ol>
  );
}

function Change({ from, to }: { from: string; to: string }) {
  return (
    <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
      <div className="rounded-xl border border-border p-4">
        <dt className="text-muted-foreground">Perfil atual</dt>
        <dd className="mt-1 text-foreground">{from}</dd>
      </div>
      <div className="rounded-xl border border-gold/50 bg-accent/50 p-4">
        <dt className="text-muted-foreground">Novo perfil</dt>
        <dd className="mt-1 font-semibold text-foreground">{to}</dd>
      </div>
    </dl>
  );
}

function Invite({
  token,
  user,
  onConfirmed,
}: {
  token: string;
  user: User | null;
  onConfirmed: () => void;
}) {
  const client = useQueryClient();
  const [invite, setInvite] = useState<Activation & { name: string; email: string }>();
  const [failure, setFailure] = useState("");
  useEffect(() => {
    let active = true;
    post<{ data: Activation & { name: string; email: string } }>("/perfil/convite", { token }).then(
      (result) => active && setInvite(result.data),
      (reason: Error) => active && setFailure(reason.message),
    );
    return () => {
      active = false;
    };
  }, [token]);
  const confirm = useAction(() => post("/perfil/confirmar", { token }), onConfirmed);
  const leave = useAction(
    () => post("/sair"),
    () => client.clear(),
  );

  if (failure)
    return (
      <Panel>
        <div className="space-y-5">
          <Notice tone="error">{failure}</Notice>
          <button type="button" className={secondaryButton} onClick={onConfirmed}>
            Já confirmei, quero continuar
          </button>
        </div>
      </Panel>
    );
  if (!invite) return <p className="text-sm text-muted-foreground">Conferindo o convite…</p>;
  return (
    <>
      <Steps current={0} />
      <Panel title={`Olá, ${invite.name}`}>
        <div className="space-y-5">
          <p className="text-sm text-muted-foreground">
            Foi pedida uma mudança no perfil da conta{" "}
            <span className="break-all">{invite.email}</span>. O convite vale até{" "}
            {dateTime(invite.expires_at)}.
          </p>
          <Change from={invite.from} to={invite.to} />
          {user ? (
            <>
              <p className="text-sm text-muted-foreground">
                Você entrou como <span className="break-all text-foreground">{user.email}</span>.
                Depois de confirmar, enviaremos um código para o seu e-mail. O novo acesso só vale
                no fim das três etapas.
              </p>
              {confirm.error && <Notice tone="error">{confirm.error.message}</Notice>}
              <div className="flex flex-wrap gap-3">
                <button
                  type="button"
                  className={primaryButton}
                  disabled={confirm.isPending}
                  onClick={() => confirm.mutate(undefined)}
                >
                  {confirm.isPending ? "Confirmando…" : "Confirmar alteração"}
                </button>
                <button
                  type="button"
                  className={secondaryButton}
                  onClick={() => leave.mutate(undefined)}
                >
                  Usar outra conta
                </button>
              </div>
            </>
          ) : (
            <>
              <p className="text-sm text-foreground">Entre na sua conta para confirmar.</p>
              <LoginForm onDone={() => undefined} />
            </>
          )}
        </div>
      </Panel>
    </>
  );
}

function Continue({
  user,
  onDone,
}: {
  user: User;
  onDone: (result: { to: string; codes: string[] | null }) => void;
}) {
  const { data, error } = useApi<{ data: Activation | null }>("/perfil/pendente");
  if (error) return <Notice tone="error">{error.message}</Notice>;
  if (!data) return <p className="text-sm text-muted-foreground">Carregando…</p>;
  const change = data.data;
  if (!change || change.status === "pending_invitation")
    return (
      <Panel>
        <div className="space-y-5">
          <Notice>
            {change
              ? "Você tem um convite para confirmar. Abra o link que enviamos para o seu e-mail."
              : "Não há nenhuma mudança de perfil para ativar nesta conta."}
          </Notice>
          <Link to="/conta" className={secondaryButton}>
            Ir para minha conta
          </Link>
        </div>
      </Panel>
    );
  return change.status === "pending_email_verification" ? (
    <EmailStep email={user.email} />
  ) : (
    <MfaStep hasMfa={user.mfa} onDone={(codes) => onDone({ to: change.to, codes })} />
  );
}

function CodeForm({
  label,
  hint,
  numeric,
  error,
  busy,
  button,
  onSubmit,
  extra,
}: {
  label: string;
  hint: string;
  numeric: boolean;
  error: Parameters<typeof fieldError>[0];
  busy: boolean;
  button: string;
  onSubmit: (code: string) => void;
  extra?: ReactNode;
}) {
  const codeError = fieldError(error, "code");
  return (
    <form className="space-y-4" onSubmit={(event) => onSubmit(codeFrom(event))}>
      <Field
        label={label}
        name="code"
        inputMode={numeric ? "numeric" : "text"}
        autoComplete="one-time-code"
        maxLength={20}
        required
        hint={hint}
        error={codeError}
      />
      {error && !codeError && <Notice tone="error">{error.message}</Notice>}
      <div className="flex flex-wrap gap-3">
        <button type="submit" className={primaryButton} disabled={busy}>
          {busy ? "Conferindo…" : button}
        </button>
        {extra}
      </div>
    </form>
  );
}

function EmailStep({ email }: { email: string }) {
  const verify = useAction((code: string) => post("/perfil/codigo/confirmar", { code }));
  const resend = useAction(() => post<{ message: string }>("/perfil/codigo"));
  return (
    <>
      <Steps current={1} />
      <Panel title="Confirme seu e-mail">
        <div className="space-y-4">
          <p className="text-sm text-muted-foreground">
            Enviamos um código de 6 dígitos para{" "}
            <span className="break-all text-foreground">{email}</span>.
          </p>
          <CodeForm
            label="Código do e-mail"
            hint="Vale por 15 minutos. Confira também a caixa de spam."
            numeric
            error={verify.error}
            busy={verify.isPending}
            button="Confirmar código"
            onSubmit={(code) => verify.mutate(code)}
            extra={
              <button
                type="button"
                className={secondaryButton}
                disabled={resend.isPending}
                onClick={() => resend.mutate(undefined)}
              >
                Enviar outro código
              </button>
            }
          />
          {resend.data && <p className="text-sm text-muted-foreground">{resend.data.message}</p>}
          {resend.error && <Notice tone="error">{resend.error.message}</Notice>}
        </div>
      </Panel>
    </>
  );
}

function MfaStep({
  hasMfa,
  onDone,
}: {
  hasMfa: boolean;
  onDone: (codes: string[] | null) => void;
}) {
  const start = useAction(() => post<{ secret: string; uri: string }>("/conta/mfa"));
  const activate = useAction(
    (code: string) => post<{ recovery_codes: string[] | null }>("/perfil/ativar", { code }),
    (result) => onDone(result.recovery_codes),
  );
  return (
    <>
      <Steps current={2} />
      <Panel title={hasMfa ? "Use seu autenticador" : "Configure sua autenticação de dois fatores"}>
        <div className="space-y-4">
          {hasMfa ? (
            <p className="text-sm text-muted-foreground">
              Sua conta já tem um autenticador. Não é preciso cadastrar outro: abra o aplicativo e
              digite o código atual.
            </p>
          ) : start.data ? (
            <MfaQr {...start.data} />
          ) : (
            <>
              <p className="text-sm text-muted-foreground">
                Além da senha, quem trabalha na loja usa um código gerado no celular. Instale um
                aplicativo autenticador e continue.
              </p>
              {start.error && <Notice tone="error">{start.error.message}</Notice>}
              <button
                type="button"
                className={primaryButton}
                disabled={start.isPending}
                onClick={() => start.mutate(undefined)}
              >
                Mostrar QR Code
              </button>
            </>
          )}
          {(hasMfa || start.data) && (
            <CodeForm
              label={hasMfa ? "Código do autenticador" : "Código de 6 dígitos"}
              hint={
                hasMfa
                  ? "Código do aplicativo ou um código de recuperação."
                  : "Aparece no aplicativo e muda a cada 30 segundos."
              }
              numeric={!hasMfa}
              error={activate.error}
              busy={activate.isPending}
              button="Ativar novo perfil"
              onSubmit={(code) => activate.mutate(code)}
            />
          )}
        </div>
      </Panel>
    </>
  );
}

function Done({ to, codes }: { to: string; codes: string[] | null }) {
  return (
    <>
      <Steps current={3} />
      <Panel title="Novo perfil ativado">
        <div className="space-y-5">
          <p className="text-sm text-muted-foreground">
            Seu perfil agora é <strong className="text-foreground">{to}</strong>. As outras sessões
            da sua conta foram encerradas.
          </p>
          {codes && <RecoveryCodes codes={codes} />}
          <Link to="/admin" className={primaryButton}>
            {codes ? "Já guardei, abrir o painel" : "Abrir o painel"}
          </Link>
        </div>
      </Panel>
    </>
  );
}
