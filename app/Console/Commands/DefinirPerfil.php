<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\Audit;
use App\Services\ProfileChanges;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class DefinirPerfil extends Command
{
    protected $signature = 'usuario:perfil {email} {perfil} {--forcar : Permite tirar o último Dono ou o Master}';

    protected $description = 'Define o perfil de um usuário (use para criar o primeiro administrador)';

    public function handle(ProfileChanges $changes): int
    {
        $user = User::where('email', $this->argument('email'))->whereNotNull('email_verified_at')->first();
        $role = Role::tryFrom($this->argument('perfil'));

        if (! $user || ! $role) {
            $this->error('Usuário com e-mail confirmado não encontrado ou perfil inválido. Perfis: '.implode(', ', array_column(Role::cases(), 'value')));

            return self::FAILURE;
        }

        if ($role === Role::Master && User::where('role', Role::Master)->whereKeyNot($user->id)->exists()) {
            $this->error('Já existe um Master, e só pode haver um.');

            return self::FAILURE;
        }

        try {
            Audit::automatic('servidor', fn () => $changes->applyFromServer($user, $role, (bool) $this->option('forcar')));
        } catch (ValidationException $error) {
            $this->error($error->getMessage().' Para continuar mesmo assim, use --forcar.');

            return self::FAILURE;
        }
        $this->info("{$user->email} agora é {$role->value}.");

        return self::SUCCESS;
    }
}
