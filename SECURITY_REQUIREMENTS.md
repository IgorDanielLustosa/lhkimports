# Requisitos de segurança

Referência obrigatória para todo módulo. Base: OWASP ASVS 5.0 nível 2, OWASP API Security Top 10, LGPD e, quando houver cartão, PCI DSS 4.0.1. Este documento não declara conformidade com nenhum deles.

## Regras permanentes

1. O backend decide permissões, preços, frete, comissões, saldos e confirmação de pagamento. O navegador só envia identificadores e quantidades.
2. Todo recurso é buscado a partir do dono (cliente ou loja) ou exige permissão da equipe. Acesso a item de outra pessoa responde 404, sem confirmar que ele existe.
3. Entradas passam por Form Request; consultas são parametrizadas; atribuição em massa é restrita.
4. Segredos ficam no servidor. Nada em Git, logs ou variáveis `VITE_*`.
5. Logs não recebem senha, token, CPF, endereço, telefone ou cartão.
6. Operações de estoque e dinheiro usam transação, bloqueio de linha e idempotência.
7. Valores monetários são inteiros em centavos. Lançamentos financeiros não são editados; correções geram novo lançamento.
8. Pagamento só é confirmado por webhook com assinatura, valor, moeda e pedido validados. CVV e número de cartão nunca são armazenados.
9. Uploads são reprocessados, recebem nome aleatório e ficam fora da pasta pública.
10. Contas privilegiadas exigem MFA e reautenticação em ações críticas.

## Situação dos controles

| Controle | Situação | Evidência |
|---|---|---|
| Sessão por cookie e CSRF | Implementado | `AuthTest`, `api/bootstrap/app.php` |
| CORS restrito ao site | Implementado | `ApiBaseTest` |
| Limite de requisições | Implementado, geral | `ApiBaseTest` |
| Erros sem detalhes internos | Implementado | `ApiBaseTest` |
| Cabeçalhos de segurança | Implementados; CSP do site ainda não restringe scripts | testes do site e da API |
| Comandos destrutivos bloqueados em produção | Implementado, sem teste | `AppServiceProvider` |
| Auditoria de dependências e testes no CI | Implementado | `.github/workflows/ci.yml` |
| Login, confirmação de e-mail, recuperação, MFA | Implementado | `AuthTest` |
| Perfis, permissões e trilha de auditoria | Implementado; a trilha é protegida na aplicação, não no banco | `AuthTest` |
| Isolamento entre clientes e entre vendedores | Implementado | `MarketplaceTest` |
| Uploads de fotos | Implementado, sem antivírus | `MarketplaceTest` |
| Estoque sob concorrência | Implementado; 20 compras simultâneas em MySQL verificadas manualmente | `App\Services\Checkout` |
| Webhook assinado, idempotência, valor e moeda | Implementado com respostas simuladas; falta homologar com o Mercado Pago | `MercadoPagoTest` |
| Análise de segredos (Gitleaks) e estática | Pendente | |
| Backup externo com restauração testada | Pendente | |
| WAF (Cloudflare) | Pendente | |

## Critério de aceite de um módulo

- Testes positivos e negativos, incluindo cliente contra cliente e vendedor contra vendedor.
- CI aprovado e nenhuma vulnerabilidade alta ou crítica sem tratamento.
- Migrations com reversão testada.
- Esta tabela atualizada com evidência.
