# Orientações para agentes

- A `master` publica direto em produção. Nunca envie nada para ela sem aprovação do proprietário.
- Não reescreva histórico já enviado.
- Antes de concluir: `npm run lint`, `npm run typecheck`, `npm test` e `npm run build`.
- Nunca coloque segredos no código nem em variáveis `VITE_*`, que vão para o navegador.
