<?php

namespace App\Enums;

enum Role: string
{
    case Cliente = 'cliente';
    case Atendimento = 'atendimento';
    case Financeiro = 'financeiro';
    case Gerente = 'gerente';
    case Admin = 'admin';

    /** @return list<string> */
    public function permissions(): array
    {
        return match ($this) {
            self::Cliente => [],
            self::Atendimento => ['pedidos.ver'],
            self::Financeiro => ['pedidos.ver', 'pedidos.reembolsar', 'repasses.gerir'],
            self::Gerente => ['pedidos.ver', 'lojas.gerir', 'produtos.moderar', 'categorias.gerir'],
            self::Admin => ['pedidos.ver', 'pedidos.reembolsar', 'repasses.gerir', 'lojas.gerir', 'produtos.moderar',
                'categorias.gerir', 'comissoes.gerir', 'usuarios.gerir', 'auditoria.ver'],
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Cliente;
    }
}
