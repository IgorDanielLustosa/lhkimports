# Testes

| O quê                                  | Comando                                                          | Onde          |
| -------------------------------------- | ---------------------------------------------------------------- | ------------- |
| Site: unidade, tipos, padrão e geração | `npm test`, `npm run typecheck`, `npm run lint`, `npm run build` | raiz          |
| API: regras, permissões e segurança    | `php artisan test`                                               | `api/`        |
| Dependências                           | `npm audit`, `composer audit`                                    | raiz e `api/` |

O CI executa tudo a cada envio, com a API em MySQL 8.4, e também desfaz e refaz as migrations.

## Verificado manualmente em 22/12/2026, em ambiente local

- Fluxo completo no navegador: busca, compra com cupom, pagamento simulado, preparação, envio, recebimento, avaliação, devolução e reembolso.
- Painel com os perfis Master, Dono e Estoquista, em computador e celular.
- Convite completo, desligamento com sessão aberta, reativação com o mesmo autenticador e oito pedidos simultâneos no MySQL.
- Estorno parcial pedido pelo Dono, com as três etapas na auditoria, filtros, exportação, conferência e telas de 390 a 1440 px.
- Auditoria no MySQL: 1.200 registros gravados por 8 processos ao mesmo tempo sem falha na corrente; alteração e exclusão recusadas pelo banco; adulteração forçada acusada na conferência.
- 20 compras simultâneas de um produto com 3 unidades: 3 aceitas, estoque final zero, cupom dentro do limite.

## Ainda não testado

- Envio por Zenvia, Twilio e WhatsApp oficial, e consulta real ao ViaCEP
- Pagamento e estorno, reais ou de teste, no Mercado Pago
- Envio de e-mail pela Hostinger
- API instalada na Hostinger
- Carga, teste de invasão e restauração de backup
