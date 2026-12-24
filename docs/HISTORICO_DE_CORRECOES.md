# Histórico de Correções

> Registro cumulativo: acrescente entradas novas no topo e não apague as anteriores. Não inclua senhas, tokens nem dados pessoais.

| Campo       | Valor                    |
| ----------- | ------------------------ |
| Projeto     | LHK Imports              |
| Responsável | Administrador do sistema |

## Resumo

| Data       | ID           | Problema                                                            | Gravidade | Versão ou commit                           | Reteste                                |
| ---------- | ------------ | ------------------------------------------------------------------- | --------- | ------------------------------------------ | -------------------------------------- |
| 2026-12-24 | AUD-2026-016 | A API informava a versão do PHP e o HTTPS obrigatório valia 30 dias | BAIXO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-015 | Ferramentas dos testes automáticos sem versão exata                 | BAIXO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-014 | Cupom sem limite por cliente                                        | BAIXO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-013 | Sessão da equipe sem duração máxima                                 | BAIXO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-012 | Cookie da sessão enviado a todos os subdomínios                     | BAIXO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-011 | A política do site não restringia scripts                           | MÉDIO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-010 | Estranhos podiam bloquear o login de alguém                         | MÉDIO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-009 | Cadastro feito antes por outra pessoa mantinha a senha dela         | MÉDIO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-008 | Troca das chaves de pagamento com pouca proteção                    | MÉDIO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-007 | Pagamento com aviso perdido terminava em pedido cancelado           | MÉDIO     | "Corrige os demais pontos da auditoria"    | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-002 | O cadastro servia para disparar e-mails em massa                    | ALTO      | "Limita e-mails de cadastro e recuperação" | Aprovado em ambiente local e publicado |
| 2026-12-24 | AUD-2026-001 | Uma conta prendia o estoque com pedidos sem pagar                   | ALTO      | "Limita pedidos sem pagamento"             | Aprovado em ambiente local e publicado |

## Registros

### AUD-2026-016: A API informava a versão do PHP e o HTTPS obrigatório valia 30 dias

| Campo                             | Conteúdo                                                                       |
| --------------------------------- | ------------------------------------------------------------------------------ |
| Data                              | 2026-12-24                                                                     |
| Origem                            | Auditoria de segurança                                                         |
| Gravidade                         | BAIXO                                                                          |
| Causa real                        | O PHP acrescentava `X-Powered-By` sozinho e a duração era a inicial, de teste. |
| Correção aplicada                 | O cabeçalho é retirado e a duração passa para um ano, no site e na API.        |
| Arquivos ou componentes alterados | `SecurityHeaders.php`, `src/lib/security-headers.ts`                           |
| Teste de regressão                | Conferido nos cabeçalhos das respostas                                         |
| Autorizado por                    | Administrador do sistema                                                       |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                           |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                    |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                         |
| Observações                       | Nenhuma.                                                                       |

### AUD-2026-015: ferramentas dos testes automáticos sem versão exata

| Campo                             | Conteúdo                                           |
| --------------------------------- | -------------------------------------------------- |
| Data                              | 2026-12-24                                         |
| Origem                            | Auditoria de segurança                             |
| Gravidade                         | BAIXO                                              |
| Causa real                        | Etiquetas como `v4` podem ser trocadas pelo autor. |
| Correção aplicada                 | Cada ferramenta aponta para o commit exato.        |
| Arquivos ou componentes alterados | `.github/workflows/ci.yml`                         |
| Teste de regressão                | Execução dos testes no GitHub                      |
| Autorizado por                    | Administrador do sistema                           |
| Ambiente e data de publicação     | Produção, 2026-12-24                               |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.        |
| Resultado do reteste              | Aprovado em ambiente local e publicado             |
| Observações                       | Atualizar passa a ser manual.                      |

### AUD-2026-014: cupom sem limite por cliente

| Campo                             | Conteúdo                                                                                                                                                                                    |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Data                              | 2026-12-24                                                                                                                                                                                  |
| Origem                            | Auditoria de segurança                                                                                                                                                                      |
| Gravidade                         | BAIXO                                                                                                                                                                                       |
| Causa real                        | Só havia limite total de usos.                                                                                                                                                              |
| Correção aplicada                 | Limite opcional por cliente, conferido no servidor. Pedido cancelado devolve o uso.                                                                                                         |
| Arquivos ou componentes alterados | `Coupon.php`, `Checkout.php`, `StoreController.php`, `Store.tsx`, migração 000008                                                                                                           |
| Teste de regressão                | `LojaTest::test_cupom_pode_ter_limite_por_cliente`                                                                                                                                          |
| Autorizado por                    | Administrador do sistema                                                                                                                                                                    |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                                                                                                                        |
| Como desfazer                     | Reverter o commit e a migração, que só remove a coluna nova.                                                                                                                                |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                                                                                                                      |
| Observações                       | No mesmo dia, a pedido do Administrador do sistema, o limite opcional virou regra fixa: um uso por cliente em todos os cupons. O teste atual é `test_cliente_usa_cada_cupom_uma_unica_vez`. |

### AUD-2026-013: sessão da equipe sem duração máxima

| Campo                             | Conteúdo                                                |
| --------------------------------- | ------------------------------------------------------- |
| Data                              | 2026-12-24                                              |
| Origem                            | Auditoria de segurança                                  |
| Gravidade                         | BAIXO                                                   |
| Causa real                        | O prazo de 2 horas se renovava a cada uso, sem fim.     |
| Correção aplicada                 | A equipe entra de novo a cada 12 horas.                 |
| Arquivos ou componentes alterados | `LimitStaffSession.php`                                 |
| Teste de regressão                | `AuthTest::test_equipe_entra_de_novo_a_cada_doze_horas` |
| Autorizado por                    | Administrador do sistema                                |
| Ambiente e data de publicação     | Produção, 2026-12-24                                    |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.             |
| Resultado do reteste              | Aprovado em ambiente local e publicado                  |
| Observações                       | Clientes não mudam.                                     |

### AUD-2026-012: cookie da sessão enviado a todos os subdomínios

| Campo                             | Conteúdo                                                                                       |
| --------------------------------- | ---------------------------------------------------------------------------------------------- |
| Data                              | 2026-12-24                                                                                     |
| Origem                            | Auditoria de segurança                                                                         |
| Gravidade                         | BAIXO                                                                                          |
| Causa real                        | O cookie era criado para `.lhkimports.com.br`, do tempo em que o site falava direto com a API. |
| Correção aplicada                 | Cookie com prefixo `__Host-`, sem domínio. O site apaga os antigos.                            |
| Arquivos ou componentes alterados | `.env.example`, `src/lib/server-proxy.ts`                                                      |
| Teste de regressão                | Teste "apaga os cookies antigos" no site                                                       |
| Autorizado por                    | Administrador do sistema                                                                       |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                           |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                                    |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                         |
| Observações                       | Todos entram de novo uma vez. Para desfazer, voltar também o `.env`.                           |

### AUD-2026-011: a política do site não restringia scripts

| Campo                             | Conteúdo                                                                                  |
| --------------------------------- | ----------------------------------------------------------------------------------------- |
| Data                              | 2026-12-24                                                                                |
| Origem                            | Auditoria de segurança                                                                    |
| Gravidade                         | MÉDIO                                                                                     |
| Causa real                        | A política só cobria molduras, objetos e formulários.                                     |
| Correção aplicada                 | Cada página sorteia um número, e só roda script com ele. O valor vindo de fora é trocado. |
| Arquivos ou componentes alterados | `src/server.ts`, `src/router.tsx`, `src/lib/security-headers.ts`                          |
| Teste de regressão                | `security-headers.test.ts` e navegador: script inserido na página não roda                |
| Autorizado por                    | Administrador do sistema                                                                  |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                      |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                               |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                    |
| Observações                       | Estilos embutidos continuam permitidos, porque as telas usam.                             |

### AUD-2026-010: estranhos podiam bloquear o login de alguém

| Campo                             | Conteúdo                                                                       |
| --------------------------------- | ------------------------------------------------------------------------------ |
| Data                              | 2026-12-24                                                                     |
| Origem                            | Auditoria de segurança                                                         |
| Gravidade                         | MÉDIO                                                                          |
| Causa real                        | O limite por conta somava os erros de qualquer lugar.                          |
| Correção aplicada                 | Aparelho que já entrou tem contagem própria. Redefinir a senha libera a conta. |
| Arquivos ou componentes alterados | `AuthController.php`                                                           |
| Teste de regressão                | `AuthTest::test_estranho_nao_bloqueia_quem_ja_usa_a_conta`                     |
| Autorizado por                    | Administrador do sistema                                                       |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                           |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                    |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                         |
| Observações                       | Em aparelho novo, a espera de 15 minutos ainda pode acontecer.                 |

### AUD-2026-009: cadastro feito antes por outra pessoa mantinha a senha dela

| Campo                             | Conteúdo                                                                                                                          |
| --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Data                              | 2026-12-24                                                                                                                        |
| Origem                            | Auditoria de segurança                                                                                                            |
| Gravidade                         | MÉDIO                                                                                                                             |
| Causa real                        | A confirmação só conferia o código, sem ligar a senha a quem confirmou.                                                           |
| Correção aplicada                 | A confirmação exige a senha ou a sessão de quem se cadastrou. Vale a senha de quem tem o código, e os dados de outra pessoa saem. |
| Arquivos ou componentes alterados | `AuthController.php`, `VerifyEmail.tsx`, `cadastro.tsx`                                                                           |
| Teste de regressão                | `AuthTest::test_cadastro_feito_por_outra_pessoa_nao_deixa_a_senha_dela`                                                           |
| Autorizado por                    | Administrador do sistema                                                                                                          |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                                                              |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                                                                       |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                                                            |
| Observações                       | Nenhuma.                                                                                                                          |

### AUD-2026-008: troca das chaves de pagamento com pouca proteção

| Campo                             | Conteúdo                                                                                                     |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Data                              | 2026-12-24                                                                                                   |
| Origem                            | Auditoria de segurança                                                                                       |
| Gravidade                         | MÉDIO                                                                                                        |
| Causa real                        | Bastava senha confirmada nas últimas 3 horas, e ninguém era avisado.                                         |
| Correção aplicada                 | Senha dos últimos 15 minutos, código do aplicativo e aviso por e-mail ao Administrador do sistema e ao Dono. |
| Arquivos ou componentes alterados | `PaymentSettingsController.php`, `routes/api.php`, `PaymentSettings.tsx`                                     |
| Teste de regressão                | `MercadoPagoTest::test_so_o_proprietario_cadastra_as_chaves_e_elas_nao_voltam_para_a_tela`                   |
| Autorizado por                    | Administrador do sistema                                                                                     |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                                         |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                                                  |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                                       |
| Observações                       | Nenhuma.                                                                                                     |

### AUD-2026-007: pagamento com aviso perdido terminava em pedido cancelado

| Campo                             | Conteúdo                                                                                                                                    |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Data                              | 2026-12-24                                                                                                                                  |
| Origem                            | Auditoria de segurança                                                                                                                      |
| Gravidade                         | MÉDIO                                                                                                                                       |
| Causa real                        | A loja dependia só do aviso do Mercado Pago.                                                                                                |
| Correção aplicada                 | Antes de cancelar, consulta os pagamentos do pedido. Sem resposta, espera até uma hora. A auditoria registra que foi consulta, e não aviso. |
| Arquivos ou componentes alterados | `Payments.php`, `ExpirarPedidos.php`, `MercadoPagoGateway.php`                                                                              |
| Teste de regressão                | `MercadoPagoTest::test_pagamento_sem_aviso_e_encontrado_antes_de_cancelar` e `test_sem_resposta_do_provedor_o_cancelamento_espera_uma_hora` |
| Autorizado por                    | Administrador do sistema                                                                                                                    |
| Ambiente e data de publicação     | Produção, 2026-12-24                                                                                                                        |
| Como desfazer                     | Reverter o commit. Não há mudança no banco.                                                                                                 |
| Resultado do reteste              | Aprovado em ambiente local e publicado                                                                                                      |
| Observações                       | Falta conferir com uma compra real, quando as chaves estiverem cadastradas.                                                                 |

### AUD-2026-002: o cadastro servia para disparar e-mails em massa

| Campo                                    | Conteúdo                                                                                                                                                                                                  |
| ---------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Data                                     | 2026-12-24                                                                                                                                                                                                |
| Origem                                   | Auditoria de segurança                                                                                                                                                                                    |
| Gravidade                                | ALTO                                                                                                                                                                                                      |
| Sintoma                                  | De um só endereço, 60 cadastros em 7 minutos enviaram 60 avisos para a mesma pessoa, e outros 60 criaram contas novas.                                                                                    |
| Causa real                               | Só havia o limite geral de 10 pedidos por minuto, sem limite por hora nem por destinatário.                                                                                                               |
| Correção aplicada                        | 20 cadastros por hora por endereço de internet, 3 avisos de "você já tem uma conta" por dia e 5 links de nova senha por hora para cada conta. A resposta continua igual, para não revelar quem tem conta. |
| Arquivos ou componentes alterados        | `api/app/Http/Controllers/AuthController.php`                                                                                                                                                             |
| Funcionalidades relacionadas verificadas | Cadastro, código por e-mail, recuperação de senha e login                                                                                                                                                 |
| Teste de regressão                       | `AuthTest::test_cadastro_nao_serve_para_disparar_emails` e `test_recuperacao_de_senha_tem_limite_por_conta`: falhavam antes e passam depois                                                               |
| Autorizado por                           | Administrador do sistema                                                                                                                                                                                  |
| Ambiente e data de publicação            | Produção, 2026-12-24                                                                                                                                                                                      |
| Como desfazer                            | Reverter o commit. Não há mudança no banco.                                                                                                                                                               |
| Resultado do reteste                     | Aprovado em ambiente local e publicado                                                                                                                                                                    |
| Documentação atualizada                  | `CHANGELOG.md`                                                                                                                                                                                            |
| Observações                              | Um ataque com muitos endereços de internet ainda consegue enviar e-mails. Um desafio contra robôs no cadastro reduziria esse resto.                                                                       |

### AUD-2026-001: uma conta prendia o estoque com pedidos sem pagar

| Campo                                    | Conteúdo                                                                                                                                                                  |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Data                                     | 2026-12-24                                                                                                                                                                |
| Origem                                   | Auditoria de segurança                                                                                                                                                    |
| Gravidade                                | ALTO                                                                                                                                                                      |
| Sintoma                                  | Um cliente podia criar pedidos sem limite. Cada um reserva o estoque por 60 minutos, e bastava repetir.                                                                   |
| Causa real                               | A criação do pedido não contava os pedidos sem pagamento da mesma conta.                                                                                                  |
| Correção aplicada                        | Até 3 pedidos esperando pagamento por vez e 6 sem pagamento em 24 horas. A contagem é feita com a conta travada, então pedidos simultâneos não passam do limite.          |
| Arquivos ou componentes alterados        | `api/app/Services/Checkout.php`                                                                                                                                           |
| Funcionalidades relacionadas verificadas | Compra, cancelamento, vencimento, clique duplo e cupom                                                                                                                    |
| Teste de regressão                       | `LojaTest::test_cliente_nao_prende_o_estoque_com_pedidos_sem_pagar`: falhava antes e passa depois                                                                         |
| Autorizado por                           | Administrador do sistema                                                                                                                                                  |
| Ambiente e data de publicação            | Produção, 2026-12-24                                                                                                                                                      |
| Como desfazer                            | Reverter o commit. Não há mudança no banco.                                                                                                                               |
| Resultado do reteste                     | Aprovado em ambiente local e publicado                                                                                                                                    |
| Documentação atualizada                  | `CHANGELOG.md`                                                                                                                                                            |
| Observações                              | Várias contas ainda podem somar reservas, e um único pedido pode levar todo o estoque de um produto por 60 minutos. Um limite de unidades por pedido é decisão comercial. |
