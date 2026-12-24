# Histórico de mudanças

## 2026-12-24: cupom exige CPF e vale uma vez por CPF

- Quem usa cupom informa o CPF, no próprio fechamento da compra. Comprar sem cupom continua sem CPF.
- O mesmo CPF não usa o cupom de novo por outra conta. Pedido cancelado devolve o uso.
- Contas da equipe não usam cupom.
- O pedido guarda só um resumo do CPF, feito com a chave do servidor. Coluna nova em `orders`: `coupon_cpf_hash`.

## 2026-12-24: a tela não fica mais ampliada no iPhone

- Em telas de toque, a letra dos campos passa a ter 16px. Com menos que isso, o iPhone amplia a página ao tocar no campo e ela continua cortada nas telas seguintes.
- O carrinho com produtos cabe na tela de qualquer celular. Antes, o preço empurrava a página para o lado.

## 2026-12-24: cada cliente usa cada cupom uma única vez

- A regra vale para todos os cupons e é conferida no servidor, no carrinho e ao fechar o pedido. Pedido cancelado devolve o uso.
- O campo de limite por cliente, criado no mesmo dia, saiu do painel. A coluna `max_uses_per_customer` fica no banco sem uso, porque nada é apagado.

## 2026-12-24: correções de segurança

- Cada cliente pode ter até 3 pedidos esperando pagamento e 6 sem pagamento em 24 horas.
- O cadastro e a recuperação de senha têm limite de e-mails por pessoa e por endereço de internet.
- Antes de cancelar por falta de pagamento, a loja consulta o Mercado Pago. Se o aviso se perdeu, o pedido é confirmado. Sem resposta, espera até uma hora.
- Trocar as chaves do Mercado Pago exige senha digitada há no máximo 15 minutos e o código do aplicativo. O Administrador do sistema e o Dono recebem um e-mail.
- Quem confirma o e-mail do cadastro define a senha da conta. Um cadastro feito antes por outra pessoa não vale.
- Tentativas de estranhos não bloqueiam mais quem já entrou naquele aparelho.
- O site só roda scripts com o número sorteado para cada página.
- O cookie da sessão vale só para o endereço da loja. Todos entram de novo uma vez depois da publicação.
- Contas da equipe entram de novo a cada 12 horas.
- Cupom pode ter limite de usos por cliente. Vazio continua sem limite. Coluna nova em `coupons`: `max_uses_per_customer`.
- As ferramentas dos testes automáticos ficam presas a uma versão exata, a API não informa a versão do PHP e o HTTPS obrigatório passa de 30 dias para um ano.

## 2026-12-22: e-mails com a logo e o nome

- Todos os e-mails têm a logo no topo, nas cores da loja, e chamam a pessoa pelo primeiro nome.
- O rodapé e o aviso do botão, que saíam em inglês, estão em português.
- O nome entra só com letras, para um cadastro falso não levar links nem propaganda dentro do e-mail.

## 2026-12-22: telefone, CPF e CEP do cliente

- Cadastro e Minha conta > Meus dados aceitam telefone e CPF, os dois opcionais. O CPF passa pela conta dos dígitos verificadores e o telefone, pelo formato. A única confirmação obrigatória continua sendo a do e-mail.
- O CEP preenche o endereço pelo ViaCEP. A consulta sai do servidor. Se ele não responder, o endereço é preenchido à mão.
- Painel > SMS e WhatsApp, só para o Administrador do sistema e o Dono: provedor, chaves, validade, tentativas e reenvios. Os dois canais começam desativados e, assim, nada é enviado a clientes.
- Ativar exige um teste com código recebido no celular e uma ação separada. Trocar o provedor ou uma chave desativa o canal.
- Com um canal ativo, o cliente pode confirmar o telefone em Minha conta. Comprar não depende disso.
- O cadastro e o acesso da equipe não mudaram.
- Tabela nova: `contact_confirmations`. Colunas novas em `users`: `phone`, `phone_verified_at`, `phone_verified_via` e `cpf`.

## 2026-12-22: nova auditoria e estorno em três etapas

- Painel > Auditoria mostra nome, e-mail e perfil de quem agiu, com busca, filtros, indicadores, detalhes com antes e depois e exportação em CSV.
- O estorno só aparece como devolvido depois da confirmação do gateway. Passa a aceitar valor parcial e exige motivo. Pedido, estoque e relatório não mudam antes disso.
- A auditoria passa a registrar pagamentos recusados e expirados, falhas de comunicação, estoque, pedidos, logins negados, acessos sem permissão, consultas e exportações.
- Registros assinados e encadeados, com bloqueio de alteração no banco, conferência diária e cópia criptografada fora do banco. Detalhes e limites em [AUDITORIA.md](AUDITORIA.md).
- No relatório, a devolução parcial abate das vendas. Sem devolução parcial, os números não mudam.
- Tabelas novas: `audit_seals` e `refunds`. Colunas novas em `audit_logs` e `payments`. Nenhum registro antigo é reescrito.
- Variáveis novas: `AUDIT_KEY`, `AUDIT_PREVIOUS_KEYS` e `AUDIT_EXTERNAL_DISK`.

## 2026-12-22: Administrador do sistema

- O perfil Master aparece como Administrador do sistema, sempre em primeiro nas listas, acima do Dono. No código e no servidor o nome continua `master`.
- A função Administrador da equipe passa a se chamar Administrador da loja, para não confundir.

## 2026-12-22: usuários, equipe e convites

- Painel > Usuários ganhou Editar Perfil, histórico, reenvio e cancelamento de convite. Painel > Equipe mostra quem está ativo e quem já saiu.
- Dar mais acesso cria um convite. O perfil só muda depois do link (48 horas, uso único), do código por e-mail e do autenticador. Quem já tem autenticador usa o mesmo.
- Tirar alguém da equipe ou reduzir a função vale na hora e encerra as sessões. A troca entre Dono e Funcionário sempre passa pelo convite.
- A última conta ativa de Dono não pode ser rebaixada pelo painel. Suspender continua possível, para emergências.
- Códigos de recuperação podem ser trocados em Minha conta > Segurança.
- Correção: o login logo depois de redefinir a senha podia não ser reconhecido.
- Quando uma rede bloqueia o pedido, a tela diz isso em vez de "Você não tem acesso".
- Tabelas novas: `profile_change_requests` e `team_members`.

## 2026-12-22: um endereço só

- O navegador passa a usar só `lhkimports.com.br`. O login, os dados e as fotos saem por `/api/…`, que o servidor da loja repassa à API.
- `api.lhkimports.com.br` continua existindo para esse repasse e para os avisos do Mercado Pago.
- Variável nova, igual no site e na API: `API_PROXY_KEY`.

## 2026-12-22: perfil Master

- Master escolhe donos e funcionários no Painel > Equipe. Dono escolhe só funcionários e não altera outro dono nem o Master.
- Só pode existir um Master, e ele só é definido no servidor: `php artisan usuario:perfil email master`.
- A tela Equipe explica o que cada perfil pode fazer.

## 2026-12-22: código por e-mail

- A conta é confirmada com um código de 6 dígitos, no lugar do link. Vale 15 minutos, uma vez, com até 5 tentativas por código e 5 envios por hora.
- Cliente usa só o código do e-mail. Dono, administrador e funcionários usam também a verificação em duas etapas.

## 2026-12-22: Mercado Pago pelo painel

- Tela Pagamentos, só para o proprietário, com senha confirmada. O token é testado no Mercado Pago antes de ser salvo.
- As chaves ficam criptografadas no banco com a `APP_KEY` e não voltam para a tela. As do `.env` valem só enquanto nada for salvo no painel.
- Tabela nova: `settings`.

## 2026-12-22: compatibilidade com a Hostinger

- Instalação e agendador da API não dependem mais de `proc_open`, que a hospedagem desativa.

## 2026-12-22: loja na página inicial

- A página inicial agora é a loja, com busca, categorias no topo, banner, filtros ao lado e todos os produtos. `/loja` redireciona para ela.
- Removidos a página de apresentação e o formulário de encomenda. Só se compra o que está cadastrado.
- Filtros novos: várias marcas, avaliação e ofertas. Ordenação por destaques e mais vendidos.
- Produto com uma única opção pode ir para o carrinho direto da lista.
- Um cupom pode ser anunciado no topo do site.
- Visual claro com topo em grafite. Saíram as fotos que mostravam produtos de outras marcas.

## 2026-12-22: loja própria

O marketplace deu lugar a uma loja de uma única empresa.

- Removidos: vendedores, aprovação de lojas, comissões, saldos, repasses e a página Vender.
- Catálogo: subcategorias, marcas, SKU, código de barras, preço promocional, custo, estoque mínimo, medidas, destaques e filtros.
- Compra: cupons e formas de entrega por estado, com entrega grátis a partir de um valor.
- Pedidos: preparação, pronto para envio, solicitações de cancelamento, troca e devolução.
- Clientes: favoritos, avaliações e exclusão da conta.
- Painel: menu lateral, pendências, relatórios, exportação em CSV, banners, clientes e equipe.
- Perfis Proprietário e Estoquista. Só o proprietário muda perfis.

As tabelas foram redesenhadas. O instalador para, sem alterar nada, se encontrar o banco da versão antiga.

## 2026-12-22: site do marketplace

A loja fica "em preparação" até a API ser instalada.

- Marketplace: contas, verificação em duas etapas, lojas de vendedores, catálogo, estoque, carrinho, pedidos, pagamentos pelo Mercado Pago, comissões, repasses e painel administrativo.
- Política de Privacidade e Termos de Uso atualizados para contas e compras.

## 2026-12-22: limpeza

- Removidas as dependências do Lovable e os arquivos sem uso.
- Atualizadas dependências com falhas conhecidas.
