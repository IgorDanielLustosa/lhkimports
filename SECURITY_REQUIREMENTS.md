# Requisitos de segurança

Referência obrigatória para todo módulo. Base: OWASP ASVS 5.0 nível 2, OWASP API Security Top 10, LGPD e, quando houver cartão, PCI DSS 4.0.1. Este documento não declara conformidade com nenhum deles.

## Regras permanentes

1. O backend decide permissões, preços, descontos, frete e confirmação de pagamento. O navegador só envia identificadores e quantidades.
2. Todo recurso é buscado a partir do cliente dono ou exige permissão da equipe. Acesso a item de outra pessoa responde 404, sem confirmar que ele existe.
3. Entradas são validadas no controlador, com lista fechada de campos; consultas são parametrizadas; atribuição em massa é restrita.
4. Segredos ficam no servidor. Nada em Git, logs ou variáveis `VITE_*`.
5. Logs não recebem senha, token, CPF, endereço, telefone ou cartão.
6. Operações de estoque e dinheiro usam transação, bloqueio de linha e idempotência.
7. Valores monetários são inteiros em centavos. Movimentações não são editadas; correções geram nova movimentação.
8. Pagamento só é confirmado depois de consultado no Mercado Pago, com valor, moeda e pedido validados. O aviso recebido precisa ter assinatura válida. CVV e número de cartão nunca são armazenados.
9. Uploads são reprocessados, convertidos para WebP e recebem nome aleatório. O arquivo original não é guardado; a foto convertida é pública.
10. Contas privilegiadas exigem MFA e reautenticação em ações críticas.

## Situação dos controles

| Controle                                                                          | Situação                                                                                   | Evidência                           |
| --------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ----------------------------------- |
| Sessão por cookie e CSRF                                                          | Implementado                                                                               | `AuthTest`, `api/bootstrap/app.php` |
| CORS restrito ao site                                                             | Implementado                                                                               | `ApiBaseTest`                       |
| Limite de requisições                                                             | Implementado, geral                                                                        | `ApiBaseTest`                       |
| Erros sem detalhes internos                                                       | Implementado                                                                               | `ApiBaseTest`                       |
| Cabeçalhos de segurança                                                           | Implementados; no site só roda script com o número sorteado para a página                  | testes do site e da API             |
| Sessão presa ao endereço da loja                                                  | Implementado: cookie `__Host-`; a equipe entra de novo a cada 12 horas                     | `AuthTest`, testes do site          |
| Troca das chaves de pagamento                                                     | Implementado: senha recente, código do aplicativo e aviso por e-mail                       | `MercadoPagoTest`                   |
| Pagamento com aviso perdido                                                       | Implementado: consulta o Mercado Pago antes de cancelar                                    | `MercadoPagoTest`                   |
| Comandos destrutivos bloqueados em produção                                       | Implementado, sem teste                                                                    | `AppServiceProvider`                |
| Auditoria de dependências e testes no CI                                          | Implementado                                                                               | `.github/workflows/ci.yml`          |
| Login, confirmação de e-mail, recuperação, MFA                                    | Implementado                                                                               | `AuthTest`                          |
| Perfis e permissões                                                               | Implementado                                                                               | `AuthTest`, `LojaTest`              |
| Auditoria protegida na aplicação e no banco, assinada e conferida todo dia        | Implementado; cópia externa imutável pendente, ver [AUDITORIA.md](AUDITORIA.md)            | `AuditoriaTest`                     |
| Confirmação de telefone desligada por padrão, com limites e chaves criptografadas | Implementado; provedores ainda não testados com contas reais                               | `ContatoTest`                       |
| Estorno só confirmado pelo gateway                                                | Implementado; falta testar com credenciais do Mercado Pago                                 | `EstornoTest`                       |
| Convite, ativação e desligamento da equipe                                        | Implementado                                                                               | `PerfilTest`                        |
| Isolamento entre clientes                                                         | Implementado                                                                               | `LojaTest`                          |
| Permissão em toda rota do painel                                                  | Implementado                                                                               | `LojaTest`                          |
| Exportação sem dados pessoais e sem fórmulas executáveis                          | Implementado                                                                               | `LojaTest`                          |
| Exclusão da conta pelo cliente                                                    | Implementado                                                                               | `LojaTest`                          |
| Uploads de fotos                                                                  | Implementado, sem antivírus                                                                | `LojaTest`                          |
| Estoque sob concorrência                                                          | Implementado; 20 compras simultâneas em MySQL, com cupom limitado, verificadas manualmente | `App\Services\Checkout`             |
| Webhook assinado, idempotência, valor e moeda                                     | Implementado com respostas simuladas; falta homologar com o Mercado Pago                   | `MercadoPagoTest`                   |
| Análise de segredos (Gitleaks) e estática                                         | Pendente                                                                                   |                                     |
| Backup externo com restauração testada                                            | Pendente                                                                                   |                                     |
| WAF (Cloudflare)                                                                  | Pendente                                                                                   |                                     |

## Critério de aceite de um módulo

- Testes positivos e negativos, incluindo cliente contra cliente e perfil sem permissão.
- CI aprovado e nenhuma vulnerabilidade alta ou crítica sem tratamento.
- Migrations com reversão testada.
- Esta tabela atualizada com evidência.
