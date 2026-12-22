# Backup e recuperação

Situação: procedimento definido, **ainda não testado**. Nenhum backup deve ser considerado válido antes de uma restauração.

## O que guardar

| Item                           | Como                                           | Frequência     |
| ------------------------------ | ---------------------------------------------- | -------------- |
| Banco                          | Backup do hPanel e uma cópia fora da Hostinger | Diária         |
| Fotos (`storage/app/public`)   | Backup do hPanel                               | Semanal        |
| `.env` da API, com a `APP_KEY` | Gerenciador de senhas                          | A cada mudança |
| Código                         | GitHub                                         | Automático     |

Sem a `APP_KEY`, endereços dos pedidos, chaves do Mercado Pago e verificação em duas etapas não podem ser recuperados.

As cópias têm dados pessoais: guarde criptografadas, com acesso restrito e nunca em `public_html`.

## Restaurar

1. Crie um banco novo e importe a cópia. Não sobrescreva o banco atual.
2. Aponte o `.env` para o banco novo e execute `bash instalar.sh`.
3. Confira os últimos pedidos com o Mercado Pago: pagamentos feitos depois da cópia precisam ser lançados.
4. Só então libere a loja.

Repita a restauração em um banco de teste a cada três meses e anote aqui a data e o tempo gasto.
