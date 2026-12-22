<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    /** Quem pode mudar o perfil, suspender ou ver o histórico de outra conta. */
    public function manage(User $actor, User $target): Response
    {
        return match (true) {
            $actor->suspended_at !== null, ! $actor->hasPermission('usuarios.gerir') => Response::deny('Você não tem permissão para esta ação.'),
            $actor->is($target) => Response::deny('Você não pode alterar a própria conta aqui.'),
            ! in_array($target->role, $actor->role->manages(), true) => Response::deny('Você não pode alterar uma conta deste nível.'),
            default => Response::allow(),
        };
    }
}
