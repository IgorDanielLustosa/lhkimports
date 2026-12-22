# Arquitetura

```
Navegador ──► Site (React, TanStack Start) ── lhkimports.com.br
                   │ gera as páginas e repassa "/api/…"
                   ▼
              API (Laravel) ── api.lhkimports.com.br ──► MySQL
                   ▲
          avisos assinados do Mercado Pago
```

- O navegador só usa `lhkimports.com.br`, inclusive para login e fotos. `src/lib/server-proxy.ts` repassa os caminhos permitidos.
- O site informa à API o endereço do visitante, com a chave `API_PROXY_KEY`, igual dos dois lados. Sem ela tudo funciona, mas os visitantes dividem o mesmo limite de tentativas.
- Só a API acessa o banco. O único segredo do site é a `API_PROXY_KEY`, lida pelo servidor.
- A sessão é um cookie `HttpOnly`; nada de autenticação fica no `localStorage`.
- Valores são inteiros em centavos e sempre recalculados pela API.

## Regras principais

| Assunto                 | Regra                                                                                      | Onde                                                                            |
| ----------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------- |
| Compra                  | Trava cupom e variações, recalcula preço, desconto e entrega e reserva o estoque           | `api/app/Services/Checkout.php`                                                 |
| Prazo                   | Pedido não pago em 60 minutos é cancelado e devolve o estoque                              | `pedidos:expirar`                                                               |
| Pagamento               | Só é confirmado após consulta ao provedor, com valor e moeda iguais                        | `api/app/Services/Payments.php`                                                 |
| Situação                | A equipe só avança o pedido na ordem permitida; o cliente confirma o recebimento           | `api/app/Services/OrderFlow.php`                                                |
| Confirmação de e-mail   | Código de 6 dígitos; só o resumo fica guardado                                             | `api/app/Services/EmailCode.php`                                                |
| Confirmação de telefone | SMS e WhatsApp desligados por padrão; ligar exige teste e ação no painel; só para clientes | `api/app/Contact/ContactSettings.php`, `api/app/Services/PhoneConfirmation.php` |
| Permissão               | Toda rota do painel exige uma permissão e a verificação em duas etapas                     | `api/app/Enums/Role.php`                                                        |
| Mudança de perfil       | Mais acesso só depois de convite, código e autenticador; menos acesso na hora              | `api/app/Services/ProfileChanges.php`                                           |
| Histórico               | Auditoria, estoque e situação do pedido só recebem registros novos; ver AUDITORIA.md       | `api/app/Models/AppendOnly.php`                                                 |

## Telas

`/` (a loja, com busca e filtros), `/produto/…`, `/carrinho`, `/checkout`, `/pedido/…`, `/conta` e `/admin`. O endereço da API vem de `VITE_API_URL`, lido na geração do site; sem ele, usa `https://api.lhkimports.com.br`.

Loja de uma única empresa: não há vendedores, comissões ou repasses.

## Trocar o provedor de pagamento

Um provedor novo implementa `api/app/Payments/PaymentGateway.php` e é registrado em `AppServiceProvider`. As chaves ficam no `.env` do servidor, não no painel: assim, uma conta administrativa invadida não as revela.
