# Banco de dados

MySQL 8, acessado somente pela API. O esquema completo está em `api/database/migrations`.

| Grupo | Tabelas |
|---|---|
| Contas | `users`, `sessions`, `addresses`, `favorites`, `audit_logs` |
| Catálogo | `categories`, `brands`, `products`, `product_variants`, `product_images`, `inventory_movements`, `banners`, `reviews` |
| Vendas | `cart_items`, `coupons`, `shipping_methods`, `orders`, `order_items`, `order_histories`, `order_requests` |
| Pagamento | `payments`, `payment_events` |

## Convenções

- Dinheiro em centavos, em colunas `*_cents` inteiras. Datas em UTC.
- Preço, custo e estoque ficam na variação. Todo produto tem ao menos uma.
- O pedido guarda cópia do nome, do preço, do custo e do endereço no momento da compra.
- O endereço do pedido e os segredos da verificação em duas etapas são criptografados com a `APP_KEY`. Sem ela, não podem ser lidos.
- O estoque só muda por `App\Services\Inventory`, que registra cada movimentação.
- Vendas, estoque e auditoria não são apagados: as chaves estrangeiras impedem.

## Mudanças no esquema

Depois da primeira instalação, nunca edite uma migration existente: crie outra. Faça backup antes e teste a reversão. Comandos destrutivos estão bloqueados em produção.
