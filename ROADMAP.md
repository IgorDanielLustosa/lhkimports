# Próximas etapas

## Dependem da empresa

- Instalar a API e apontar `api.lhkimports.com.br`
- Credenciais do Mercado Pago em Painel > Pagamentos, primeiro as de teste
- Dados da empresa e revisão jurídica

## Dependem de contratação ou decisão

- Frete por CEP, etiquetas e rastreio automático (Melhor Envio, Correios ou transportadora)
- Outros provedores de pagamento: Asaas, Pagar.me ou Stripe
- Emissão de nota fiscal
- Programa de fidelidade e e-mails promocionais, que exigem consentimento
- Cloudflare na frente do site

## Desenvolvimento

1. Importação de produtos por planilha e edição em massa
2. Reembolso parcial e CPF no pedido, quando necessário para a nota
3. Combos, kits e desconto progressivo
4. Atendimento por chamados e aviso de carrinho abandonado
5. Troca de nome e e-mail e cópia dos dados pelo cliente
6. Permissões personalizadas por pessoa
7. Relatórios em Excel e PDF
8. CSP com nonce, Gitleaks e análise estática no CI
