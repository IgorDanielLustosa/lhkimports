<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeProfileRequest;
use App\Models\AuditLog;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Services\AuditCatalog;
use App\Services\ProfileChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Usuários, equipe e alterações de perfil. As regras ficam em ProfileChanges. */
class UserController extends Controller
{
    public function __construct(private ProfileChanges $changes) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'busca' => ['nullable', 'string', 'max:80'],
            'grupo' => ['nullable', 'in:equipe,antigos,pendentes'],
        ]);
        $this->changes->expireOverdue();
        $like = '%'.addcslashes($data['busca'] ?? '', '%_\\').'%';

        $page = User::with('latestProfileChange', 'teamMember', 'latestAddress')
            ->where(fn ($q) => $q->where('email', 'like', $like)->orWhere('name', 'like', $like))
            ->when($data['grupo'] ?? null, fn ($q, $group) => match ($group) {
                'equipe' => $q->whereHas('teamMember', fn ($m) => $m->where('active', true)),
                'antigos' => $q->whereHas('teamMember', fn ($m) => $m->where('active', false)),
                'pendentes' => $q->whereHas('profileChanges', fn ($c) => $c->whereNotNull('open_key')),
            })
            ->orderByRaw(Role::rankSql())->latest('id')->paginate(20);
        $actor = $request->user();

        return response()->json($page->through(fn (User $user) => [
            ...$user->only('id', 'name', 'email', 'role', 'created_at', 'suspended_at'),
            'email_verified' => $user->hasVerifiedEmail(),
            'mfa' => $user->hasMfa(),
            // Sem telefone no cadastro, vale o do endereço mais recente.
            'phone' => $user->phone ?? $user->latestAddress?->phone,
            'member' => $user->teamMember?->only('role', 'active', 'joined_at', 'rejoined_at', 'left_at'),
            'change' => $user->latestProfileChange ? $this->change($user->latestProfileChange) : null,
            'can_manage' => Gate::forUser($actor)->allows('manage', $user),
        ]));
    }

    public function changeProfile(ChangeProfileRequest $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->change($this->changes->change($request->user(), $id, $request->role()))]);
    }

    public function suspend(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['suspended' => ['required', 'boolean']]);
        $user = $this->changes->setSuspended($request->user(), $id, (bool) $data['suspended']);

        return response()->json(['data' => $user->only('id', 'suspended_at')]);
    }

    public function resend(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->change($this->changes->resend($request->user(), $id))]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->change($this->changes->cancel($request->user(), $id))]);
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        Gate::authorize('manage', $user);

        return response()->json([
            'changes' => $user->profileChanges()->with('requester:id,name')->latest('id')->limit(50)->get()
                ->map(fn (ProfileChangeRequest $change) => $this->change($change) + ['requester' => $change->requester?->name]),
            'events' => AuditLog::where('subject_type', 'User')->where('subject_id', $id)
                ->where(fn ($q) => $q->where('action', 'like', 'perfil.%')->orWhere('action', 'like', 'mfa.%')->orWhereIn('action', ['usuario.alterado', 'usuario.suspenso', 'usuario.reativado', 'sessoes.revogadas']))
                ->latest('id')->limit(100)->get(['id', 'action', 'user_id', 'actor_name', 'ip', 'created_at'])
                ->map(fn (AuditLog $log) => $log->only('id', 'user_id', 'ip', 'created_at') + ['label' => AuditCatalog::label($log->action), 'actor' => $log->actor_name]),
        ]);
    }

    private function change(ProfileChangeRequest $change): array
    {
        return $change->only('id', 'from_role', 'to_role', 'status', 'created_at', 'expires_at', 'invite_sent_at',
            'invite_failed_at', 'confirmed_at', 'email_verified_at', 'mfa_verified_at', 'activated_at', 'cancelled_at')
            + ['open' => $change->isOpen()];
    }
}
