# Arquitetura

```
Navegador ──► Site (React, TanStack Start) ── lhkimports.com.br
    │              │ consulta o catálogo ao gerar a página
    └──────────────┴──► API (Laravel) ── api.lhkimports.com.br ──► MySQL
                              ▲
                     avisos assinados do Mercado Pago
```

- Só a API acessa o banco. O site não tem segredos.
- A sessão é um cookie `HttpOnly`; nada de autenticação fica no `localStorage`.
- Valores são inteiros em centavos e sempre recalculados pela API.

## Regras principais

| Assunto   | Regra                                                               | Onde                             |
| --------- | ------------------------------------------------------------------- | -------------------------------- |
| Compra | Trava cupom e variações, recalcula preço, desconto e entrega e reserva o estoque | `api/app/Services/Checkout.php` |
| Prazo     | Pedido não pago em 60 minutos é cancelado e devolve o estoque       | `pedidos:expirar`                |
| Pagamento | Só é confirmado após consulta ao provedor, com valor e moeda iguais | `api/app/Services/Payments.php`  |
| Situação | A equipe só avança o pedido na ordem permitida; o cliente confirma o recebimento | `api/app/Services/OrderFlow.php` |
| Confirmação de e-mail | Código de 6 dígitos; só o resumo fica guardado | `api/app/Services/EmailCode.php` |
| Permissão | Toda rota do painel exige uma permissão e a verificação em duas etapas | `api/app/Enums/Role.php` |
| Histórico | Auditoria, estoque e situação do pedido só recebem registros novos         | `api/app/Models/AppendOnly.php`  |

## Telas

`/` (a loja, com busca e filtros), `/produto/…`, `/carrinho`, `/checkout`, `/pedido/…`, `/conta` e `/admin`. O endereço da API vem de `VITE_API_URL`, lido na geração do site; sem ele, usa `https://api.lhkimports.com.br`.

Loja de uma única empresa: não há vendedores, comissões ou repasses.

## Trocar o provedor de pagamento

Um provedor novo implementa `api/app/Payments/PaymentGateway.php` e é registrado em `AppServiceProvider`. As chaves ficam no `.env` do servidor, não no painel: assim, uma conta administrativa invadida não as revela.
