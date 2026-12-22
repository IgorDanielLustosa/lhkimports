# API da LHK Imports

Laravel 13, PHP 8.3 ou superior e MySQL 8. É a única parte do sistema com acesso ao banco.

## O que existe hoje

- **Contas:** cadastro, confirmação de e-mail, login, recuperação de senha, sessões e verificação em duas etapas (obrigatória para a equipe)
- **Perfis:** cliente, atendimento, financeiro, gerente e administrador, com permissões verificadas no servidor
- **Lojas:** solicitação com CPF/CNPJ validado e criptografado, aprovação e suspensão
- **Catálogo:** categorias, produtos, variações, fotos reprocessadas, busca e moderação
- **Estoque:** reserva na compra, devolução ao vencer ou cancelar, histórico de movimentações
- **Pedidos:** um pedido com vários vendedores, envio, rastreio e confirmação de entrega
- **Pagamentos:** Mercado Pago com webhook assinado, sem repetição, com conferência de valor e moeda; reembolso total
- **Financeiro:** livro de lançamentos, comissão por loja, saldo pendente e disponível, repasses
- **Auditoria:** trilha das ações sensíveis, sem rota para alterar ou apagar

## O que ainda não existe

Cupons, avaliações, favoritos, perguntas, devolução parcial, cálculo de frete por transportadora (hoje cada loja define um valor fixo), atendimento por chamados, campanhas, fidelidade, relatórios avançados e inteligência artificial.

O repasse é um registro: a transferência ao vendedor é feita fora do sistema pelo financeiro.

## Desenvolvimento

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

Para ver dados de demonstração, com `PAYMENT_GATEWAY=simulado`:

```sh
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

As contas de demonstração estão em `database/seeders/DatabaseSeeder.php`.

No `.env` local, use `APP_ENV=local`, `APP_DEBUG=true`, `SESSION_DOMAIN=null` e `SESSION_SECURE_COOKIE=false`.

## Instalação na Hostinger

1. No hPanel, adicione `api.lhkimports.com.br` como um **site separado** (PHP/HTML vazio), com PHP 8.3 ou mais novo e SSL ativo.
2. Ative o SSH do site, conecte-se e execute, dentro da pasta `public_html` do subdomínio, que precisa estar vazia:

```sh
git clone -b api-producao --single-branch https://github.com/IgorDanielLustosa/lhkimports.git .
bash instalar.sh
```

O script pergunta os dados do banco, do e-mail e do Mercado Pago, cria o `.env` só no servidor, cria as tabelas e mostra o comando do cron.

3. No hPanel, crie a tarefa cron mostrada, a cada minuto.
4. Confira `https://api.lhkimports.com.br/v1/status` e envie um e-mail de teste: `php artisan app:diagnostico --email=voce@exemplo.com`.
5. Cadastre-se no site, confirme o e-mail e torne-se administrador: `php artisan usuario:perfil voce@exemplo.com admin`. Ative a verificação em duas etapas para abrir o painel.

Para atualizar: `git pull && bash instalar.sh`. Faça antes um backup do banco no hPanel.

Sem as credenciais do Mercado Pago, a loja funciona, mas não aceita pedidos. Depois de mudar o `.env`, execute `bash instalar.sh` de novo.

A branch `api-producao` contém somente esta pasta. Para gerá-la: `git subtree split --prefix=api -b api-producao`.

### Mercado Pago

Preencha `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` no `.env` e cadastre `https://api.lhkimports.com.br/v1/webhooks/mercadopago` para o evento de pagamentos. Teste primeiro com credenciais de teste.

Para desfazer: restaurar os arquivos anteriores e, se houve migration, o backup do banco. Depois de definida, a `APP_KEY` não pode ser trocada sem planejamento, porque dados criptografados deixam de ser lidos.
