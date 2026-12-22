<?php

namespace App\Enums;

enum Role: string
{
    case Cliente = 'cliente';
    case Atendimento = 'atendimento';
    case Estoquista = 'estoquista';
    case Financeiro = 'financeiro';
    case Gerente = 'gerente';
    case Admin = 'admin';
    case Proprietario = 'proprietario';

    /** @return list<string> */
    public function permissions(): array
    {
        $admin = ['pedidos.ver', 'pedidos.operar', 'pagamentos.reembolsar', 'solicitacoes.gerir', 'produtos.gerir', 'estoque.gerir',
            'custos.ver', 'promocoes.gerir', 'entregas.gerir', 'vitrine.gerir', 'clientes.ver', 'relatorios.ver', 'auditoria.ver'];

        return match ($this) {
            self::Cliente => [],
            self::Atendimento => ['pedidos.ver', 'solicitacoes.gerir', 'clientes.ver'],
            self::Estoquista => ['pedidos.ver', 'pedidos.operar', 'produtos.gerir', 'estoque.gerir'],
            self::Financeiro => ['pedidos.ver', 'pagamentos.reembolsar', 'custos.ver', 'relatorios.ver'],
            self::Gerente => ['pedidos.ver', 'pedidos.operar', 'solicitacoes.gerir', 'produtos.gerir', 'estoque.gerir', 'custos.ver',
                'promocoes.gerir', 'entregas.gerir', 'vitrine.gerir', 'clientes.ver', 'relatorios.ver'],
            self::Admin => $admin,
            // Só o proprietário define a equipe e a conta que recebe os pagamentos.
            self::Proprietario => [...$admin, 'usuarios.gerir', 'pagamentos.configurar'],
        };
    }
}
