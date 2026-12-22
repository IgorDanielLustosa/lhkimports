<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeProfileRequest extends FormRequest
{
    /** A conta afetada é conferida pela UserPolicy dentro da transação. */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('usuarios.gerir');
    }

    public function rules(): array
    {
        return ['role' => ['required', 'string', Rule::enum(Role::class)->only($this->user()->role->manages())]];
    }

    public function messages(): array
    {
        return ['role' => 'Você não pode dar este perfil.'];
    }

    public function role(): Role
    {
        return Role::from($this->validated('role'));
    }
}
