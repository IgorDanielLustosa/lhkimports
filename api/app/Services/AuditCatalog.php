<?php

namespace App\Services;

/** Tudo o que a auditoria registra: ação => [módulo, descrição]. */
class AuditCatalog
{
    public const MODULES = [
        'pagamentos' => 'Pagamentos', 'estornos' => 'Estornos', 'usuarios' => 'Usuários e equipe', 'seguranca' => 'Segurança e acesso',
        'produtos' => 'Produtos', 'estoque' => 'Estoque', 'pedidos' => 'Pedidos', 'loja' => 'Loja', 'configuracoes' => 'Configurações',
        'auditoria' => 'Auditoria', 'relatorios' => 'Relatórios', 'outros' => 'Outros',
    ];

    public const ACTIONS = [
        'pagamento.iniciado' => ['pagamentos', 'Pagamento iniciado'],
        'pagamento.pendente' => ['pagamentos', 'Pagamento pendente'],
        'pagamento.em_processamento' => ['pagamentos', 'Pagamento em processamento'],
        'pagamento.aprovado' => ['pagamentos', 'Pagamento aprovado'],
        'pagamento.recusado' => ['pagamentos', 'Pagamento recusado'],
        'pagamento.cancelado' => ['pagamentos', 'Pagamento cancelado'],
        'pagamento.expirado' => ['pagamentos', 'Pagamento expirado'],
        'pagamento.falha_comunicacao' => ['pagamentos', 'Falha na comunicação com o gateway'],
        'pagamento.erro' => ['pagamentos', 'Erro no processamento do pagamento'],
        'pagamento.duplicado' => ['pagamentos', 'Pagamento em duplicidade'],
        'pagamento.divergente' => ['pagamentos', 'Pagamento com valor ou moeda diferente'],
        'pagamento.apos_cancelamento' => ['pagamentos', 'Pagamento recebido depois do cancelamento'],
        'webhook.recusado' => ['pagamentos', 'Aviso de pagamento com assinatura inválida'],
        'estorno.solicitado' => ['estornos', 'Estorno solicitado'],
        'estorno.repetido' => ['estornos', 'Nova tentativa de estorno pedida'],
        'estorno.enviado' => ['estornos', 'Estorno enviado ao gateway'],
        'estorno.aceito' => ['estornos', 'Estorno aceito pelo gateway, aguardando confirmação'],
        'estorno.falha_comunicacao' => ['estornos', 'Falha na comunicação ao estornar'],
        'estorno.recusado' => ['estornos', 'Estorno recusado pelo gateway'],
        'estorno.confirmado' => ['estornos', 'Estorno confirmado: valor devolvido'],
        'pedido.reembolso' => ['estornos', 'Reembolso (registro antigo)'],
        'conta.criada' => ['usuarios', 'Conta criada'],
        'conta.excluida' => ['usuarios', 'Conta excluída pela própria pessoa'],
        'email.confirmado' => ['usuarios', 'E-mail confirmado'],
        'conta.dados' => ['usuarios', 'Dados da conta alterados'],
        'telefone.codigo_enviado' => ['usuarios', 'Código de telefone enviado'],
        'telefone.codigo_falhou' => ['usuarios', 'Falha ao enviar o código de telefone'],
        'telefone.codigo_incorreto' => ['usuarios', 'Código de telefone incorreto'],
        'telefone.confirmado' => ['usuarios', 'Telefone confirmado'],
        'usuario.suspenso' => ['usuarios', 'Conta suspensa'],
        'usuario.reativado' => ['usuarios', 'Conta reativada'],
        'usuario.alterado' => ['usuarios', 'Conta suspensa ou reativada'],
        'perfil.solicitado' => ['usuarios', 'Mudança de perfil pedida'],
        'perfil.convite_enviado' => ['usuarios', 'Convite enviado'],
        'perfil.convite_falhou' => ['usuarios', 'Falha ao enviar o convite'],
        'perfil.convite_reenviado' => ['usuarios', 'Novo convite gerado'],
        'perfil.convite_confirmado' => ['usuarios', 'Convite aceito pela pessoa'],
        'perfil.email_verificado' => ['usuarios', 'E-mail verificado na ativação'],
        'perfil.mfa_configurado' => ['usuarios', 'Autenticador configurado na ativação'],
        'perfil.mfa_validado' => ['usuarios', 'Autenticador validado na ativação'],
        'perfil.ativado' => ['usuarios', 'Novo perfil ativado'],
        'perfil.alterado' => ['usuarios', 'Perfil alterado na hora'],
        'perfil.cancelado' => ['usuarios', 'Solicitação de perfil cancelada'],
        'perfil.expirado' => ['usuarios', 'Convite vencido'],
        'login.sucesso' => ['seguranca', 'Login realizado'],
        'login.falha' => ['seguranca', 'Login malsucedido'],
        'login.bloqueado' => ['seguranca', 'Login bloqueado por excesso de tentativas'],
        'login.suspenso' => ['seguranca', 'Login negado: conta suspensa'],
        'logout' => ['seguranca', 'Saída da conta'],
        'mfa.falha' => ['seguranca', 'Código de duas etapas incorreto'],
        'mfa.ativado' => ['seguranca', 'Duas etapas ativada'],
        'mfa.desativado' => ['seguranca', 'Duas etapas desativada'],
        'mfa.codigos_renovados' => ['seguranca', 'Códigos de recuperação trocados'],
        'senha.alterada' => ['seguranca', 'Senha alterada'],
        'senha.recuperacao' => ['seguranca', 'Recuperação de senha pedida'],
        'senha.redefinida' => ['seguranca', 'Senha redefinida por link'],
        'sessoes.revogadas' => ['seguranca', 'Sessões encerradas'],
        'acesso.negado' => ['seguranca', 'Acesso negado por falta de permissão'],
        'acesso.sem_login' => ['seguranca', 'Tentativa de abrir o painel sem login'],
        'produto.criado' => ['produtos', 'Produto cadastrado'],
        'produto.alterado' => ['produtos', 'Produto alterado'],
        'produto.arquivado' => ['produtos', 'Produto arquivado'],
        'produto.variacao' => ['produtos', 'Opção do produto alterada'],
        'produto.variacao_criada' => ['produtos', 'Opção do produto criada'],
        'produto.preco' => ['produtos', 'Preço alterado'],
        'produto.foto_adicionada' => ['produtos', 'Foto adicionada'],
        'produto.foto_removida' => ['produtos', 'Foto removida'],
        'category.criada' => ['produtos', 'Categoria criada'],
        'categoria.excluida' => ['produtos', 'Categoria excluída'],
        'brand.criada' => ['produtos', 'Marca criada'],
        'estoque.entrada' => ['estoque', 'Entrada de estoque'],
        'estoque.ajuste' => ['estoque', 'Ajuste manual de estoque'],
        'estoque.reserva' => ['estoque', 'Baixa de estoque por pedido'],
        'estoque.cancelado' => ['estoque', 'Reserva cancelada, estoque devolvido'],
        'estoque.reembolsado' => ['estoque', 'Estoque devolvido por estorno'],
        'pedido.aguardando_pagamento' => ['pedidos', 'Pedido criado'],
        'pedido.pago' => ['pedidos', 'Pedido aprovado'],
        'pedido.em_preparacao' => ['pedidos', 'Pedido em preparação'],
        'pedido.pronto_para_envio' => ['pedidos', 'Pedido pronto para envio'],
        'pedido.enviado' => ['pedidos', 'Pedido enviado'],
        'pedido.entregue' => ['pedidos', 'Pedido entregue'],
        'pedido.cancelado' => ['pedidos', 'Pedido cancelado'],
        'pedido.reembolsado' => ['pedidos', 'Pedido reembolsado'],
        'solicitacao.criada' => ['pedidos', 'Cliente pediu cancelamento, troca ou devolução'],
        'solicitacao.aprovada' => ['pedidos', 'Solicitação do cliente aprovada'],
        'solicitacao.recusada' => ['pedidos', 'Solicitação do cliente recusada'],
        'solicitacao.concluida' => ['pedidos', 'Solicitação do cliente concluída'],
        'cupom.criado' => ['loja', 'Cupom criado'],
        'cupom.alterado' => ['loja', 'Cupom alterado'],
        'entrega.criado' => ['loja', 'Forma de entrega criada'],
        'entrega.alterado' => ['loja', 'Forma de entrega alterada'],
        'banner.criado' => ['loja', 'Banner criado'],
        'banner.alterado' => ['loja', 'Banner alterado'],
        'banner.excluido' => ['loja', 'Banner excluído'],
        'avaliacao.alterado' => ['loja', 'Avaliação moderada'],
        'pagamentos.configurar' => ['configuracoes', 'Chaves de pagamento alteradas'],
        'contato.limites' => ['configuracoes', 'Limites dos códigos de telefone alterados'],
        'contato.provedor' => ['configuracoes', 'Provedor de confirmação de telefone alterado'],
        'contato.teste_enviado' => ['configuracoes', 'Teste de envio de código feito'],
        'contato.teste_falhou' => ['configuracoes', 'Falha no teste de envio de código'],
        'contato.testado' => ['configuracoes', 'Teste de envio de código aprovado'],
        'contato.ativado' => ['configuracoes', 'Confirmação de telefone ativada'],
        'contato.desativado' => ['configuracoes', 'Confirmação de telefone desativada'],
        'exportacao.pedidos' => ['relatorios', 'Relatório de pedidos exportado'],
        'exportacao.estoque' => ['relatorios', 'Relatório de estoque exportado'],
        'auditoria.consulta' => ['auditoria', 'Auditoria consultada'],
        'auditoria.exportada' => ['auditoria', 'Auditoria exportada'],
        'auditoria.verificada' => ['auditoria', 'Integridade conferida'],
        'auditoria.divergencia' => ['auditoria', 'Divergência na integridade'],
        'auditoria.copiada' => ['auditoria', 'Cópia externa da auditoria'],
        'auditoria.tentativa_alteracao' => ['auditoria', 'Tentativa de alterar ou apagar a auditoria'],
    ];

    public static function module(string $action): string
    {
        return self::ACTIONS[$action][0] ?? 'outros';
    }

    /** @return list<string> */
    public static function actionsOf(string $module): array
    {
        return array_keys(array_filter(self::ACTIONS, fn (array $item) => $item[0] === $module));
    }

    public static function label(string $action): string
    {
        return self::ACTIONS[$action][1] ?? $action;
    }
}
