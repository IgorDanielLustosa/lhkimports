# API da LHK Imports

Laravel 13, PHP 8.3 ou superior e MySQL 8. É a única parte do sistema com acesso ao banco.

## O que existe hoje

- **Contas:** cadastro, confirmação de e-mail, login, recuperação de senha, sessões e verificação em duas etapas (obrigatória para a equipe)
- **Perfis:** cliente, atendimento, estoquista, financeiro, gerente, administrador e proprietário. Só o proprietário muda perfis
- **Catálogo:** categorias e subcategorias, marcas, variações, SKU, código de barras, preço promocional com período, custo restrito, medidas, fotos reprocessadas, filtros
- **Estoque:** reserva na compra, devolução ao vencer ou cancelar, estoque mínimo, histórico
- **Compra:** carrinho, cupons, formas de entrega por estado, pagamento pelo Mercado Pago com webhook assinado e estorno total ou parcial
- **Pedidos:** preparação, envio com rastreio, entrega, solicitações de cancelamento, troca e devolução
- **Loja:** banners, favoritos e avaliações moderadas de quem recebeu o produto
- **Gestão:** pendências, relatórios, exportação em CSV, clientes, equipe e auditoria

O que falta está em [`ROADMAP.md`](../ROADMAP.md).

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
5. Cadastre-se no site, confirme o e-mail e torne-se proprietário: `php artisan usuario:perfil voce@exemplo.com proprietario`. Ative a verificação em duas etapas para abrir o painel.
6. No painel, cadastre a primeira forma de entrega: sem ela, ninguém consegue comprar.

Para atualizar: `git pull && bash instalar.sh`. Faça antes um backup do banco no hPanel.

Sem as credenciais do Mercado Pago, a loja funciona, mas não aceita pedidos. Depois de mudar o `.env`, execute `bash instalar.sh` de novo.

A branch `api-producao` contém somente esta pasta. Para gerá-la: `git subtree split --prefix=api -b api-producao`.

### Mercado Pago

Preencha `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` no `.env` e cadastre `https://api.lhkimports.com.br/v1/webhooks/mercadopago` para o evento de pagamentos. Teste primeiro com credenciais de teste.

Para desfazer: restaurar os arquivos anteriores e, se houve migration, o backup do banco. Depois de definida, a `APP_KEY` não pode ser trocada sem planejamento, porque dados criptografados deixam de ser lidos.
