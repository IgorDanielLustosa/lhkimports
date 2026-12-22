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
| Compra    | Trava as variações, confere preço e reserva o estoque               | `api/app/Services/Checkout.php`  |
| Prazo     | Pedido não pago em 60 minutos é cancelado e devolve o estoque       | `pedidos:expirar`                |
| Pagamento | Só é confirmado após consulta ao provedor, com valor e moeda iguais | `api/app/Services/Payments.php`  |
| Entrega   | Confirmada pelo cliente ou pela equipe, nunca pelo vendedor         | `api/app/Services/OrderFlow.php` |
| Repasse   | Liberado 7 dias após a entrega                                      | `api/app/Services/Wallet.php`    |
| Histórico | Lançamentos, auditoria e estoque só recebem registros novos         | `api/app/Models/AppendOnly.php`  |

## Telas

`/loja`, `/produto/…`, `/carrinho`, `/checkout`, `/pedido/…`, `/conta`, `/vender` e `/admin`. O endereço da API vem de `VITE_API_URL`, lido na geração do site; sem ele, usa `https://api.lhkimports.com.br`.
