<?php

namespace App\Http\Controllers;

use App\Models\ProfileChangeRequest;
use App\Services\Audit;
use App\Services\ProfileChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Etapas que a pessoa convidada cumpre para ativar o novo perfil. */
class ProfileActivationController extends Controller
{
    public function __construct(private ProfileChanges $changes) {}

    /** Mostra o convite a quem tem o link, sem mudar nada. */
    public function preview(Request $request): JsonResponse
    {
        $change = $this->changes->preview($this->token($request));

        return response()->json(['data' => $this->summary($change) + [
            'name' => Str::before($change->user->name, ' '),
            'email' => Str::mask($change->user->email, '*', 2, max(1, strpos($change->user->email, '@') - 2)),
        ]]);
    }

    public function pending(Request $request): JsonResponse
    {
        $change = $this->changes->pendingFor($request->user());

        return response()->json(['data' => $change ? $this->summary($change) : null]);
    }

    public function confirm(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->summary($this->changes->confirm($request->user(), $this->token($request)))]);
    }

    public function sendCode(Request $request): JsonResponse
    {
        $this->changes->sendCode($request->user());

        return response()->json(['message' => 'Enviamos um novo código. Use sempre o mais recente.']);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        return response()->json(['data' => $this->summary($this->changes->verifyCode($request->user(), $data['code']))]);
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $session = $request->session();
        try {
            $codes = $this->changes->activate($request->user(), $data['code'], $session->getId());
        } catch (ValidationException $error) {
            // Fora da transação desfeita, para a falha ficar registrada.
            Audit::log('mfa.falha', $request->user(), ['etapa' => 'ativação do perfil'], result: 'negado');
            throw $error;
        }
        // Privilégio novo, identificador de sessão novo.
        $session->regenerate(true);

        return response()->json(['recovery_codes' => $codes]);
    }

    private function token(Request $request): string
    {
        return $request->validate(['token' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']], ['token' => 'Este link está incompleto. Abra de novo o link do e-mail.'])['token'];
    }

    private function summary(ProfileChangeRequest $change): array
    {
        return [
            'from' => $change->from_role->label(),
            'to' => $change->to_role->label(),
            'status' => $change->status->value,
            'expires_at' => $change->expires_at,
        ];
    }
}
