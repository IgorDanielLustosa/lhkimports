# Banco de dados

MySQL 8, acessado somente pela API. O esquema completo está em `api/database/migrations`.

| Grupo     | Tabelas                                                                                                               |
| --------- | --------------------------------------------------------------------------------------------------------------------- |
| Contas    | `users`, `sessions`, `addresses`, `favorites`, `contact_confirmations`, `audit_logs`, `audit_seals`                   |
| Equipe    | `team_members` (um vínculo por pessoa, reativado na volta), `profile_change_requests` (convites e mudanças de perfil) |
| Catálogo  | `categories`, `brands`, `products`, `product_variants`, `product_images`, `inventory_movements`, `banners`, `reviews` |
| Vendas    | `cart_items`, `coupons`, `shipping_methods`, `orders`, `order_items`, `order_histories`, `order_requests`             |
| Pagamento | `payments`, `payment_events`, `refunds`                                                                               |

## Convenções

- Dinheiro em centavos, em colunas `*_cents` inteiras. Datas em UTC.
- Preço, custo e estoque ficam na variação. Todo produto tem ao menos uma.
- O pedido guarda cópia do nome, do preço, do custo e do endereço no momento da compra.
- O endereço do pedido, o CPF do cliente e os segredos da verificação em duas etapas são criptografados com a `APP_KEY`. Sem ela, não podem ser lidos.
- `orders.coupon_cpf_hash` é um resumo do CPF que usou o cupom, feito com a `APP_KEY`. Trocar a chave faz os usos anteriores deixarem de ser reconhecidos por CPF.
- `users.role` é o perfil que vale. O perfil pedido fica em `profile_change_requests` até a ativação. Só `App\Services\ProfileChanges` muda os dois.
- `profile_change_requests.open_key` é único: o banco impede dois convites abertos para a mesma conta.
- `contact_confirmations` registra cada código de telefone enviado, sem o código e só com o final do número.
- O estoque só muda por `App\Services\Inventory`, que registra cada movimentação.
- Vendas e estoque não são apagados: as chaves estrangeiras impedem.
- `audit_logs` e `audit_seals` só recebem registros novos: gatilhos no banco recusam alterar e apagar. `audit_logs.user_id` não é chave estrangeira, para o histórico não depender do cadastro.
- `payments.refunded_cents` só cresce quando o gateway confirma um estorno. Só `App\Services\Refunds` escreve em `refunds`.

## Mudanças no esquema

Depois da primeira instalação, nunca edite uma migration existente: crie outra. Faça backup antes e teste a reversão. Comandos destrutivos estão bloqueados em produção.
