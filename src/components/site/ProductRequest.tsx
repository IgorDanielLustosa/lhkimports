import { useState } from "react";
import { z } from "zod";
import { ImagePlus, MessageCircle, Upload } from "lucide-react";
import { messages, sanitizeText, sanitizeUrl, whatsappLink } from "@/lib/whatsapp";
import { Reveal } from "./Reveal";

const schema = z.object({
  nome: z
    .string()
    .trim()
    .min(2, { message: "Informe seu nome." })
    .max(100, { message: "Use até 100 caracteres." }),
  whatsapp: z
    .string()
    .trim()
    .min(10, { message: "Informe um WhatsApp válido com DDD." })
    .max(20, { message: "Use até 20 caracteres." })
    .regex(/^[0-9()+\-\s]+$/, { message: "Use apenas números, espaços, ( ) + e -." }),
  produto: z
    .string()
    .trim()
    .min(2, { message: "Informe o produto desejado." })
    .max(160, { message: "Use até 160 caracteres." }),
  marca: z.string().trim().max(120, { message: "Use até 120 caracteres." }),
  link: z.string().trim().max(500, { message: "Use até 500 caracteres." }),
  quantidade: z
    .string()
    .trim()
    .max(4, { message: "Use até 4 dígitos." })
    .regex(/^[0-9]*$/, { message: "Use apenas números." }),
  observacoes: z.string().trim().max(600, { message: "Use até 600 caracteres." }),
});

type FormValues = z.infer<typeof schema>;
type FormErrors = Partial<Record<keyof FormValues, string>>;

const initial: FormValues = {
  nome: "",
  whatsapp: "",
  produto: "",
  marca: "",
  link: "",
  quantidade: "1",
  observacoes: "",
};

const fieldClass =
  "w-full rounded-xl border border-input bg-background/60 px-4 py-3.5 text-sm text-foreground placeholder:text-muted-foreground/70 transition-colors focus:border-gold focus:outline-none";

export function ProductRequest() {
  const [values, setValues] = useState<FormValues>(initial);
  const [errors, setErrors] = useState<FormErrors>({});
  const [fileName, setFileName] = useState<string>("");

  const update = (key: keyof FormValues) => (value: string) => {
    setValues((prev) => ({ ...prev, [key]: value }));
    setErrors((prev) => ({ ...prev, [key]: undefined }));
  };

  const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const result = schema.safeParse(values);

    if (!result.success) {
      const next: FormErrors = {};
      for (const issue of result.error.issues) {
        const key = issue.path[0] as keyof FormValues;
        if (!next[key]) next[key] = issue.message;
      }
      setErrors(next);
      return;
    }

    const data = result.data;
    const link = data.link ? sanitizeUrl(data.link) : "";

    const message = [
      "Olá! Gostaria de solicitar um produto sob encomenda.",
      "",
      `Nome: ${sanitizeText(data.nome, 100)}`,
      `WhatsApp: ${sanitizeText(data.whatsapp, 20)}`,
      `Produto: ${sanitizeText(data.produto, 160)}`,
      data.marca ? `Marca/modelo: ${sanitizeText(data.marca, 120)}` : null,
      `Quantidade: ${data.quantidade || "1"}`,
      link ? `Link: ${link}` : null,
      data.observacoes
        ? `Observações: ${sanitizeText(data.observacoes, 600)}`
        : null,
      fileName ? "Vou enviar a foto do produto pelo WhatsApp." : null,
      "",
      "Gostaria de receber informações e orçamento.",
    ]
      .filter((line) => line !== null)
      .join("\n");

    // Nenhum dado é armazenado ou enviado a terceiros: a mensagem é montada
    // localmente e aberta no WhatsApp escolhido pelo usuário.
    window.open(whatsappLink(message), "_blank", "noopener,noreferrer");
  };

  return (
    <section id="sob-encomenda" className="border-t border-border py-24 sm:py-32">
      <div className="mx-auto grid max-w-7xl gap-14 px-5 sm:px-8 lg:grid-cols-[0.9fr_1.1fr] lg:gap-20">
        <div>
          <Reveal>
            <p className="text-xs tracking-[0.36em] text-gold/90 uppercase">
              Solicitação
            </p>
            <h2 className="mt-6 font-display text-4xl leading-tight text-foreground sm:text-5xl">
              Encontrou o produto que procura?{" "}
              <span className="text-gradient-gold">Mande para nós.</span>
            </h2>
            <p className="mt-6 max-w-lg text-sm leading-relaxed text-muted-foreground sm:text-base">
              Encontrou. Enviou. Deixou com a gente. Mande o nome, foto ou link do
              produto que você procura. Nossa equipe verifica as possibilidades e
              apresenta uma proposta para você.
            </p>
          </Reveal>

          <Reveal delay={120} className="mt-10">
            <div className="surface-panel rounded-2xl p-8">
              <h3 className="font-display text-2xl text-foreground">
                Não encontrou o que procura?
              </h3>
              <p className="mt-4 text-sm leading-relaxed text-muted-foreground">
                Não importa onde você encontrou. Envie uma foto, nome ou link do
                produto e nossa equipe verifica a possibilidade de aquisição para
                você.
              </p>

              <label
                htmlFor="foto-produto"
                className="mt-7 flex cursor-pointer flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-gold/40 px-6 py-10 text-center transition-colors hover:border-gold hover:bg-accent/50"
              >
                <ImagePlus className="h-7 w-7 text-gold" aria-hidden="true" />
                <span className="text-sm font-medium text-foreground">
                  Selecionar uma foto do produto
                </span>
                <span className="text-xs text-muted-foreground">
                  {fileName
                    ? `Selecionado: ${fileName}. Lembre-se de anexar a foto na conversa do WhatsApp.`
                    : "A imagem é anexada por você diretamente na conversa do WhatsApp."}
                </span>
              </label>
              <input
                id="foto-produto"
                type="file"
                accept="image/*"
                className="sr-only"
                onChange={(event) => {
                  const file = event.target.files?.[0];
                  setFileName(file ? sanitizeText(file.name, 60) : "");
                }}
              />

              <a
                href={whatsappLink(messages.quote)}
                target="_blank"
                rel="noopener noreferrer"
                className="mt-7 inline-flex items-center gap-2 rounded-full border border-border px-6 py-3.5 text-sm font-semibold text-foreground transition-colors hover:border-gold/60 hover:bg-accent"
              >
                <Upload className="h-4 w-4 text-gold" aria-hidden="true" />
                Enviar meu produto
              </a>
            </div>
          </Reveal>
        </div>

        <Reveal delay={80} variant="scale">
          <form
            onSubmit={handleSubmit}
            noValidate
            className="surface-panel rounded-[1.75rem] p-7 sm:p-10"
          >
            <div className="grid gap-5 sm:grid-cols-2">
              <Field
                id="nome"
                label="Nome"
                value={values.nome}
                onChange={update("nome")}
                error={errors.nome}
                autoComplete="name"
                required
              />
              <Field
                id="whatsapp"
                label="WhatsApp"
                value={values.whatsapp}
                onChange={update("whatsapp")}
                error={errors.whatsapp}
                inputMode="tel"
                autoComplete="tel"
                placeholder="(61) 90000-0000"
                required
              />
              <Field
                id="produto"
                label="Produto desejado"
                value={values.produto}
                onChange={update("produto")}
                error={errors.produto}
                className="sm:col-span-2"
                required
              />
              <Field
                id="marca"
                label="Marca / modelo"
                value={values.marca}
                onChange={update("marca")}
                error={errors.marca}
              />
              <Field
                id="quantidade"
                label="Quantidade"
                value={values.quantidade}
                onChange={update("quantidade")}
                error={errors.quantidade}
                inputMode="numeric"
              />
              <Field
                id="link"
                label="Link do produto"
                value={values.link}
                onChange={update("link")}
                error={errors.link}
                placeholder="https://"
                className="sm:col-span-2"
              />

              <div className="sm:col-span-2">
                <label
                  htmlFor="observacoes"
                  className="mb-2 block text-xs tracking-[0.14em] text-muted-foreground uppercase"
                >
                  Observações
                </label>
                <textarea
                  id="observacoes"
                  rows={4}
                  value={values.observacoes}
                  maxLength={600}
                  onChange={(event) => update("observacoes")(event.target.value)}
                  aria-invalid={Boolean(errors.observacoes)}
                  aria-describedby={
                    errors.observacoes ? "observacoes-erro" : undefined
                  }
                  className={fieldClass}
                />
                {errors.observacoes && (
                  <p
                    id="observacoes-erro"
                    role="alert"
                    className="mt-2 text-xs text-destructive"
                  >
                    {errors.observacoes}
                  </p>
                )}
              </div>
            </div>

            <button
              type="submit"
              className="mt-8 inline-flex w-full items-center justify-center gap-2 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-8 py-4 text-sm font-semibold text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-0.5 active:scale-[0.99]"
            >
              <MessageCircle className="h-4 w-4" aria-hidden="true" />
              Solicitar orçamento pelo WhatsApp
            </button>
            <p className="mt-4 text-center text-xs leading-relaxed text-muted-foreground">
              Ao enviar, seus dados são usados apenas para montar a mensagem do
              atendimento no WhatsApp.
            </p>
          </form>
        </Reveal>
      </div>
    </section>
  );
}

type FieldProps = {
  id: keyof FormValues;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string | undefined;
  className?: string | undefined;
  placeholder?: string | undefined;
  required?: boolean | undefined;
  inputMode?: "text" | "tel" | "numeric" | "url" | undefined;
  autoComplete?: string | undefined;
};

function Field({
  id,
  label,
  value,
  onChange,
  error,
  className,
  placeholder,
  required,
  inputMode,
  autoComplete,
}: FieldProps) {
  return (
    <div className={className}>
      <label
        htmlFor={id}
        className="mb-2 block text-xs tracking-[0.14em] text-muted-foreground uppercase"
      >
        {label}
        {required && <span className="text-gold"> *</span>}
      </label>
      <input
        id={id}
        name={id}
        type="text"
        value={value}
        placeholder={placeholder}
        inputMode={inputMode}
        autoComplete={autoComplete}
        onChange={(event) => onChange(event.target.value)}
        aria-invalid={Boolean(error)}
        aria-describedby={error ? `${id}-erro` : undefined}
        className={fieldClass}
      />
      {error && (
        <p id={`${id}-erro`} role="alert" className="mt-2 text-xs text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
