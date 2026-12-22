# Resposta a incidentes

## Primeiros passos

1. Anote a hora e o que foi visto. Não apague registros.
2. Se houver risco a clientes ou dinheiro, coloque a API em manutenção: `php artisan down`. Para voltar: `php artisan up`.
3. Preserve: cópia do banco, `storage/logs` `storage/app/private/auditoria` e a exportação em Painel, Auditoria.

## O que fazer em cada caso

| Caso                                | Ação                                                                                                                                                                                     |
| ----------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Conta da equipe invadida            | O dono ou o Master suspende a conta, o que encerra as sessões. Revise a auditoria.                                                                                                       |
| Conta de dono ou Master invadida    | No servidor, `php artisan usuario:perfil email cliente --forcar`, que encerra as sessões. O `--forcar` é necessário para o Master ou o último Dono. Troque a senha do e-mail e da conta. |
| Senha do banco ou do e-mail exposta | Troque no hPanel, atualize o `.env` e execute `bash instalar.sh`.                                                                                                                        |
| Chave do Mercado Pago exposta       | Gere outra no Mercado Pago, salve em Painel > Pagamentos e confira as vendas do período.                                                                                                 |
| Alerta de integridade da auditoria  | Não corrija nada. Siga "Suspeita de mudança" em [AUDITORIA.md](AUDITORIA.md).                                                                                                            |
| Pagamento divergente ou duplicado   | Procure `pagamento.` na auditoria e confira no Mercado Pago antes de reembolsar.                                                                                                         |
| Site com erro após publicar         | Reverta o commit na `master`.                                                                                                                                                            |

## Dados pessoais

Se houver vazamento com risco relevante aos titulares, a LGPD exige comunicar a ANPD e as pessoas afetadas. A regra atual da ANPD prevê 3 dias úteis: confirme o prazo com o advogado no mesmo dia.

## Depois

Registre causa, impacto, correção e o teste que impede a repetição.
