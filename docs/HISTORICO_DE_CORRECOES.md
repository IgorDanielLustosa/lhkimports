# Histórico de Correções

> Registro cumulativo: acrescente entradas novas no topo e não apague as anteriores. Não inclua senhas, tokens nem dados pessoais.

| Campo | Valor |
|---|---|
| Projeto | LHK Imports |
| Responsável | Administrador do sistema |

## Resumo

| Data | ID | Problema | Gravidade | Versão ou commit | Reteste |
|---|---|---|---|---|---|
| 2026-12-24 | AUD-2026-001 | Uma conta prendia o estoque com pedidos sem pagar | ALTO | "Limita pedidos sem pagamento" | Aprovado em ambiente local |

## Registros

### AUD-2026-001: uma conta prendia o estoque com pedidos sem pagar

| Campo | Conteúdo |
|---|---|
| Data | 2026-12-24 |
| Origem | Auditoria de segurança |
| Gravidade | ALTO |
| Sintoma | Um cliente podia criar pedidos sem limite. Cada um reserva o estoque por 60 minutos, e bastava repetir. |
| Causa real | A criação do pedido não contava os pedidos sem pagamento da mesma conta. |
| Correção aplicada | Até 3 pedidos esperando pagamento por vez e 6 sem pagamento em 24 horas. A contagem é feita com a conta travada, então pedidos simultâneos não passam do limite. |
| Arquivos ou componentes alterados | `api/app/Services/Checkout.php` |
| Funcionalidades relacionadas verificadas | Compra, cancelamento, vencimento, clique duplo e cupom |
| Teste de regressão | `LojaTest::test_cliente_nao_prende_o_estoque_com_pedidos_sem_pagar`: falhava antes e passa depois |
| Autorizado por | Administrador do sistema |
| Ambiente e data de publicação | Não publicado |
| Como desfazer | Reverter o commit. Não há mudança no banco. |
| Resultado do reteste | Aprovado em ambiente local |
| Documentação atualizada | `CHANGELOG.md` |
| Observações | Várias contas ainda podem somar reservas, e um único pedido pode levar todo o estoque de um produto por 60 minutos. Um limite de unidades por pedido é decisão comercial. |
