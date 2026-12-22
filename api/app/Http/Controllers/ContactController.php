<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Rules\ValidCpf;
use App\Rules\ValidPhone;
use App\Services\Audit;
use App\Services\Cep;
use App\Services\PhoneConfirmation;
use App\Support\Cpf;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Telefone e CPF do cliente. */
class ContactController extends Controller
{
    public function show(Request $request, PhoneConfirmation $confirmation): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'phone' => $user->phone,
            'phone_verified' => $user->phone_verified_at !== null,
            'mobile' => $user->phone !== null && Phone::isMobile($user->phone),
            'cpf' => $user->cpf === null ? null : Cpf::mask($user->cpf),
            'channels' => $confirmation->channelsFor($user),
        ]]);
    }

    /** Só muda o campo enviado; vazio apaga. */
    public function update(Request $request, PhoneConfirmation $confirmation): JsonResponse
    {
        $user = $request->user();
        abort_if($user->role !== Role::Cliente, 403, 'Estes dados são só da conta de cliente.');
        $data = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', new ValidPhone],
            'cpf' => ['sometimes', 'nullable', 'string', new ValidCpf],
        ]);
        $changed = DB::transaction(function () use ($user, $data) {
            // Trocar o número sempre apaga a confirmação do anterior, mesmo com pedidos ao mesmo tempo.
            $user = User::lockForUpdate()->findOrFail($user->id);
            $changed = [];
            if (array_key_exists('phone', $data)) {
                $phone = $data['phone'] === null ? null : Phone::normalize($data['phone']);
                if ($phone !== $user->phone) {
                    $user->forceFill(['phone' => $phone, 'phone_verified_at' => null, 'phone_verified_via' => null]);
                    $changed[] = 'telefone';
                }
            }
            if (array_key_exists('cpf', $data)) {
                $cpf = $data['cpf'] === null ? null : Cpf::normalize($data['cpf']);
                if ($cpf !== $user->cpf) {
                    $user->forceFill(['cpf' => $cpf]);
                    $changed[] = 'CPF';
                }
            }
            $user->save();

            return $changed;
        });
        $user->refresh();
        if ($changed) {
            Audit::log('conta.dados', $user, ['campos' => $changed]);
        }

        return $this->show($request, $confirmation);
    }

    public function sendCode(Request $request, PhoneConfirmation $confirmation): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', 'string', 'max:20']]);
        $confirmation->send($request->user(), $data['channel']);

        return response()->json(['message' => 'Código enviado.']);
    }

    public function confirmCode(Request $request, PhoneConfirmation $confirmation): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $confirmation->confirm($request->user(), $data['code']);

        return response()->json(['message' => 'Telefone confirmado.']);
    }

    public function cep(string $cep, Cep $service): JsonResponse
    {
        $address = $service->find($cep);
        abort_if($address === null, 404, 'CEP não encontrado.');

        return response()->json(['data' => $address]);
    }
}
