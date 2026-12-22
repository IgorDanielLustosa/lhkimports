#!/usr/bin/env bash
# Instala ou atualiza a API na hospedagem. Pode ser executado de novo sem perder dados.
set -euo pipefail
cd "$(dirname "$0")"
umask 022

PHP=/opt/alt/php83/usr/bin/php
[ -x "$PHP" ] || PHP=$(command -v php)
"$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || { echo "É preciso PHP 8.3 ou mais novo."; exit 1; }
COMPOSER=$(command -v composer2 || command -v composer) || { echo "Composer não encontrado."; exit 1; }

perguntar() { # texto, padrão
    local valor
    read -rp "$1${2:+ [$2]}: " valor
    printf '%s' "${valor:-${2:-}}"
}
segredo() { # texto; a senha não aparece na tela
    local valor
    read -rsp "$1: " valor
    echo >&2
    printf '%s' "$valor"
}
gravar() { # nome, valor
    case "$2" in *\'*) echo "O valor de $1 não pode ter aspas simples."; exit 1 ;; esac
    NOME="$1" VALOR="$2" "$PHP" -r '
        $nome = getenv("NOME");
        $linha = $nome."=\x27".getenv("VALOR")."\x27";
        $texto = file_get_contents(".env.novo");
        file_put_contents(".env.novo", preg_replace_callback("/^".$nome."=.*$/m", fn () => $linha, $texto));'
}

if [ ! -f .env ]; then
    echo "Configuração inicial. As senhas não aparecem enquanto você digita."
    trap 'rm -f .env.novo' EXIT
    (umask 077 && cp .env.example .env.novo)
    chmod 600 .env.novo
    gravar DB_DATABASE "$(perguntar 'Nome do banco MySQL')"
    gravar DB_USERNAME "$(perguntar 'Usuário do banco')"
    gravar DB_PASSWORD "$(segredo 'Senha do banco')"
    EMAIL=$(perguntar 'E-mail que envia os avisos' 'nao-responda@lhkimports.com.br')
    gravar MAIL_USERNAME "$EMAIL"
    gravar MAIL_FROM_ADDRESS "$EMAIL"
    gravar MAIL_PASSWORD "$(segredo 'Senha desse e-mail')"
    gravar MERCADOPAGO_ACCESS_TOKEN "$(segredo 'Access Token do Mercado Pago (Enter para deixar para depois)')"
    gravar MERCADOPAGO_WEBHOOK_SECRET "$(segredo 'Assinatura secreta do webhook (Enter para deixar para depois)')"
    gravar APP_KEY "base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
    mv .env.novo .env
fi

rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
if ! "$PHP" artisan app:diagnostico; then
    echo "Algo não está certo. Corrija o arquivo .env (ou apague-o para responder de novo) e execute este script outra vez."
    exit 1
fi
# A versão antiga (marketplace) criava a tabela "stores". Nada é apagado: é preciso decidir antes.
ESQUEMA=$("$PHP" artisan tinker --execute='echo Schema::hasTable("stores") ? "antigo" : "ok";' | tail -n 1)
if [ "$ESQUEMA" = "antigo" ]; then
    echo "Este banco tem as tabelas da versão antiga. Nada foi alterado."
    echo "Crie um banco MySQL novo e vazio, apague o arquivo .env e execute este script outra vez."
    exit 1
elif [ "$ESQUEMA" != "ok" ]; then
    echo "Não foi possível conferir o banco. Nada foi alterado."
    exit 1
fi
"$PHP" artisan migrate --force
# A hospedagem bloqueia symlink() e exec() no PHP, por isso o link das fotos é criado aqui.
[ -e public/storage ] || ln -s ../storage/app/public public/storage
"$PHP" artisan config:cache
"$PHP" artisan route:cache

echo
echo "Instalação concluída. Cadastre no hPanel uma tarefa cron para cada minuto com este comando:"
echo "$PHP $(pwd)/artisan schedule:run"
