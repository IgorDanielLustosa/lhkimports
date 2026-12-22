# LHK Imports

Site da LHK Imports (https://lhkimports.com.br), feito com React, TypeScript, TanStack Start e Tailwind CSS.

## Desenvolvimento

Requer Node.js 22 ou superior.

```sh
npm ci
npm run dev
```

| Comando             | Função                                  |
| ------------------- | --------------------------------------- |
| `npm run build`     | Gera a versão de produção em `.output/` |
| `npm start`         | Executa a versão gerada                 |
| `npm test`          | Testes automatizados                    |
| `npm run typecheck` | Verificação de tipos                    |
| `npm run lint`      | Padrão de código                        |

Textos ficam em `src/data/content.ts` e dados da empresa em `src/config/site.ts`.

A API em Laravel fica em [`api/`](api/README.md).

## Publicação

A Hostinger publica automaticamente o que entra na `master`. Trabalhe em outra branch e só una à `master` com aprovação.

Senhas e chaves ficam somente no painel da hospedagem ou em `.env` local, nunca no Git.

## Documentos

[Arquitetura](ARCHITECTURE.md) · [Banco de dados](DATABASE.md) · [Segurança](SECURITY_REQUIREMENTS.md) · [Testes](TESTING.md) · [Publicação](DEPLOYMENT.md) · [Backup](BACKUP_AND_RECOVERY.md) · [Incidentes](INCIDENT_RESPONSE.md) · [Próximas etapas](ROADMAP.md) · [Mudanças](CHANGELOG.md)
