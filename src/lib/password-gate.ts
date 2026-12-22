type Resolver = (confirmed: boolean) => void;

let open: ((resolve: Resolver) => void) | undefined;

/** O componente PasswordGate se registra aqui para mostrar a janela. */
export function registerPasswordGate(handler: typeof open) {
  open = handler;
}

export function requestPassword(): Promise<boolean> {
  return new Promise((resolve) => (open ? open(resolve) : resolve(false)));
}
