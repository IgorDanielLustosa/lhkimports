# Publicação

O site e a API são publicados separadamente.

## Site

A Hostinger publica o que entra na `master`. Antes de unir: CI aprovado e revisão. Depois: abrir a página inicial, um produto e `/entrar`.

Para desfazer, reverta o commit na `master` com `git revert`; a publicação anterior volta sozinha.

## API

Instalação e atualização em [`api/README.md`](api/README.md). Antes de atualizar, faça backup do banco. O `/v1/status` responde quando a API está no ar.

Quando uma mudança afeta os dois, publique primeiro a API.

## Antes de começar a vender

- [ ] API instalada, com `/v1/status` respondendo e cron ativo
- [ ] E-mail de teste recebido
- [ ] Compra, webhook e reembolso aprovados com credenciais de teste do Mercado Pago
- [ ] Forma de entrega e produtos reais cadastrados
- [ ] Conta do proprietário com verificação em duas etapas
- [ ] Senhas do banco e do e-mail trocadas
- [ ] Repositório privado e `master` protegida
- [ ] Backup restaurado em um banco de teste
- [ ] Razão social, CNPJ, endereço e e-mail no site
- [ ] Termos, privacidade e regras de troca revisados por advogado; emissão de nota definida com o contador
