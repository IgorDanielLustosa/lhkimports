# API da LHK Imports

Laravel 13, PHP 8.3 ou superior e MySQL 8. É a única parte do sistema com acesso ao banco.

## O que existe hoje

- `GET /v1/status` e `GET /up` para verificar se a API responde
- Sessão por cookie com CSRF (Sanctum), aceitando somente o endereço do site
- Limite de 60 requisições por minuto, cabeçalhos de segurança e erros sem detalhes internos
- Senhas com Argon2id, sessão, cache e fila no MySQL
- `php artisan app:diagnostico` para conferir a instalação

Ainda **não há** cadastro, login, lojas, produtos, pedidos ou pagamentos.

## Desenvolvimento

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

No `.env` local, use `APP_ENV=local`, `APP_DEBUG=true`, `SESSION_DOMAIN=null` e `SESSION_SECURE_COOKIE=false`.

## Instalação na Hostinger

1. Criar o subdomínio `api.lhkimports.com.br` com PHP 8.3 ou superior.
2. Fazer backup do banco.
3. Colocar o projeto fora da pasta pública e expor somente `api/public`.
4. Criar o `.env` no servidor a partir de `.env.example`.
5. Executar:

```sh
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan app:diagnostico --email=voce@exemplo.com
```

6. Criar um cron a cada minuto: `php /caminho/para/api/artisan schedule:run`.

Para desfazer: restaurar os arquivos anteriores e, se houve migration, o backup do banco. Depois de definida, a `APP_KEY` não pode ser trocada sem planejamento, porque dados criptografados deixam de ser lidos.
