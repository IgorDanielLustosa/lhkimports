# Auditoria

## Como funciona

Todo registro passa por `api/app/Services/Audit.php`. As ações, com módulo e nome em português, ficam em `AuditCatalog.php`; um teste falha se o código gravar uma ação fora dele.

- **Responsável:** nome, e-mail, perfil e número da pessoa são copiados no momento da ação. Mudar, suspender ou excluir o cadastro não altera o histórico.
- **Ação automática:** aparece como Webhook de pagamento, Processamento automático, Rotina automática ou Manutenção no servidor, nunca como uma pessoa. Quem pediu continua nos detalhes.
- **Login malsucedido:** o dono da conta aparece como afetado, não como responsável, porque não há prova de que foi ele.
- **Não guarda:** senhas, códigos, chaves, endereço de entrega nem dados de cartão. Campos com esses nomes e números no formato de cartão são retirados antes de gravar.
- **Registros anteriores a dezembro de 2026:** guardaram só o número da pessoa. A tela mostra o cadastro atual e avisa.

## Estorno

| Situação                 | O que significa                                                          |
| ------------------------ | ------------------------------------------------------------------------ |
| `solicitado`             | Alguém da loja pediu. Nada foi devolvido                                 |
| `em_processamento`       | O pedido está sendo enviado ao gateway                                   |
| `aguardando_confirmacao` | O gateway aceitou, mas ainda não confirmou                               |
| `falha`                  | Sem resposta. É repetido com a mesma chave, então não devolve duas vezes |
| `recusado`               | O gateway disse não                                                      |
| `confirmado`             | O gateway informou que devolveu                                          |

Só `confirmado` muda pagamento, pedido, estoque e relatório, e só ele avisa o cliente. A confirmação vem de uma consulta feita pelo servidor ao gateway, depois de um webhook com assinatura válida ou pela rotina que confere a cada 10 minutos (a cada hora depois do primeiro dia).

Há um estorno por vez em cada pedido, total ou parcial, e a soma nunca passa do valor pago. A devolução parcial não muda a situação do pedido nem volta o estoque. Devolução feita direto no Mercado Pago e contestação no cartão entram como "feito fora do sistema".

## Permissões

| Perfil                             | Consultar | Exportar e conferir | Alterar ou apagar |
| ---------------------------------- | --------- | ------------------- | ----------------- |
| Administrador do sistema e Dono    | Sim       | Sim                 | Ninguém           |
| Funcionário, administrador da loja | Sim       | Não                 | Ninguém           |
| Outros funcionários e clientes     | Não       | Não                 | Ninguém           |

Consultas, exportações e tentativas negadas também ficam registradas.

## Proteções

1. **Aplicação:** o modelo recusa alterar e apagar. A API não tem essa operação; quem tenta recebe 405 e fica registrado.
2. **Banco:** gatilhos recusam `UPDATE` e `DELETE` em `audit_logs` e `audit_seals`.
3. **Assinatura:** cada registro recebe um HMAC com `AUDIT_KEY`, que fica no `.env`, fora do banco.
4. **Corrente:** em `audit_seals`, cada selo depende do anterior. Tirar ou trocar um registro no meio quebra a corrente.
5. **Âncora:** o último selo fica também em arquivo, fora do banco, e acusa a retirada dos registros mais recentes.
6. **Impressão digital por e-mail:** toda segunda-feira o Master recebe o último selo.
7. **Cópia:** todo dia os registros novos vão, criptografados, para `storage/app/private/auditoria/copias`.
8. **Conferência:** diária, pela tela em "Conferir agora" ou com `php artisan auditoria:conferir`. Se algo não bater, o Master recebe um e-mail.

## O que isso não resolve

O sistema não é inviolável. As proteções dificultam a mudança e fazem com que ela deixe sinal.

- Quem tem acesso ao servidor inteiro alcança o banco, a chave, a âncora e a cópia local. Sobram o e-mail semanal e uma cópia externa.
- Quem administra o banco pode remover os gatilhos ou esvaziar a tabela. A conferência acusa, mas não traz os registros de volta: isso depende da cópia.
- A cópia externa imutável ainda não está ligada. Precisa de um armazenamento de outro fornecedor, com trava contra exclusão e credencial que só grava. O disco é indicado em `AUDIT_EXTERNAL_DISK` e configurado em `config/filesystems.php`. Discos S3 pedem o pacote `league/flysystem-aws-s3-v3`.
- O fim de uma sessão por inatividade não gera registro.

## Conferir, recuperar e investigar

**Suspeita de mudança**

1. Não apague nem corrija nada. Copie o banco, a pasta `storage/app/private/auditoria` e `storage/logs`.
2. Rode `php artisan auditoria:conferir` e anote os números acusados.
3. Compare com a cópia: `php artisan auditoria:copiar --ler=ARQUIVO` mostra os registros como eram.
4. Compare o último selo com o e-mail de segunda-feira.
5. Troque as senhas do banco e da hospedagem e siga o [guia de incidentes](INCIDENT_RESPONSE.md).

**Backup do banco restaurado:** a âncora é mais nova que o banco, então a conferência acusa. É esperado. Renomeie `ancora.json` para guardar a antiga e anote o motivo e a data; a próxima selagem cria outra.

**Troca da `AUDIT_KEY`:** mova a antiga para `AUDIT_PREVIOUS_KEYS`. Sem ela, os registros anteriores não podem ser conferidos. Guarde uma cópia da chave fora do servidor.

## Guarda e exclusão

Nada é apagado pelo painel nem por rotina. O prazo de guarda ainda precisa ser definido pela empresa com apoio jurídico, por envolver LGPD, defesa do consumidor e obrigações fiscais. Um descarte futuro deve ter autorização escrita, exportação prévia, execução no servidor e registro do período, da quantidade e de quem autorizou. Quando um cliente exclui a conta, o cadastro fica anônimo, mas os registros de auditoria são mantidos.
