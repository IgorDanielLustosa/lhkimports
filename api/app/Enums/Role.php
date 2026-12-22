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
    /** Administra o sistema. Só é definido no servidor. */
    case Master = 'master';

    public function label(): string
    {
        return match ($this) {
            self::Master => 'Administrador do sistema',
            self::Proprietario => 'Dono',
            self::Admin => 'Funcionário (Administrador da loja)',
            self::Atendimento, self::Estoquista, self::Financeiro, self::Gerente => 'Funcionário ('.ucfirst($this->value).')',
            default => ucfirst($this->value),
        };
    }

    /** Ordem das listas: do maior nível para o menor. */
    public static function rankSql(): string
    {
        $cases = array_map(fn (self $role, int $level) => "when '{$role->value}' then {$level}", self::cases(), array_keys(self::cases()));

        return 'case role '.implode(' ', $cases).' end desc';
    }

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
            self::Proprietario, self::Master => [...$admin, 'usuarios.gerir', 'pagamentos.configurar', 'contato.configurar', 'auditoria.exportar'],
        };
    }

    /**
     * Perfis que este pode dar, tirar ou suspender. Ninguém mexe no próprio nível nem acima dele.
     *
     * @return list<self>
     */
    public function manages(): array
    {
        $team = [self::Cliente, self::Atendimento, self::Estoquista, self::Financeiro, self::Gerente, self::Admin];

        return match ($this) {
            self::Master => [...$team, self::Proprietario],
            self::Proprietario => $team,
            default => [],
        };
    }
}
