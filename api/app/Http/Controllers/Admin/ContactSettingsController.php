<?php

namespace App\Http\Controllers\Admin;

use App\Contact\ContactSettings;
use App\Http\Controllers\Controller;
use App\Rules\ValidPhone;
use App\Services\Audit;
use App\Services\PhoneConfirmation;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Confirmação de telefone por SMS e WhatsApp. Chaves secretas entram por aqui e nunca saem. */
class ContactSettingsController extends Controller
{
    public function __construct(private ContactSettings $settings, private PhoneConfirmation $confirmation) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => [
            'limits' => $this->settings->limits(),
            'ranges' => array_map(fn (array $limit) => ['min' => $limit[1], 'max' => $limit[2]], ContactSettings::LIMITS),
            'channels' => array_map($this->channel(...), array_keys(ContactSettings::CHANNELS)),
        ]]);
    }

    public function updateLimits(Request $request): JsonResponse
    {
        $data = $request->validate(array_map(fn (array $limit) => ['required', 'integer', 'between:'.$limit[1].','.$limit[2]], ContactSettings::LIMITS));
        $before = $this->settings->limits();
        $this->settings->saveLimits($after = array_map(intval(...), $data));
        if ($after != $before) {
            Audit::log('contato.limites', null, before: $this->names($before), after: $this->names($after));
        }

        return $this->show();
    }

    public function updateProvider(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(ContactSettings::CHANNELS[$channel]['providers']))],
            'credentials' => ['present', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
        ]);
        $before = $this->settings->channel($channel);
        if ($this->settings->saveProvider($channel, $data['provider'], $data['credentials'])) {
            // Registra que mudou, sem as chaves.
            Audit::log('contato.provedor', null, ['canal' => $channel, 'canal_desativado' => $before['enabled']],
                before: ['provedor' => $before['provider']], after: ['provedor' => $data['provider']]);
        }

        return $this->show();
    }

    public function test(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', new ValidPhone]]);
        $phone = Phone::normalize($data['phone']);
        abort_unless(Phone::isMobile($phone), 422, 'Use um número de celular.');
        $this->confirmation->sendTest($channel, $phone);

        return response()->json(['message' => 'Código de teste enviado.']);
    }

    public function confirmTest(Request $request, string $channel): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $this->confirmation->confirmTest($channel, $data['code']);

        return $this->show();
    }

    public function toggle(Request $request, string $channel): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        if ($this->settings->toggle($channel, $enabled)) {
            if ($enabled) {
                Audit::log('contato.ativado', null, ['canal' => $channel]);
            } else {
                Audit::log('contato.desativado', null, ['canal' => $channel]);
            }
        }

        return $this->show();
    }

    private function channel(string $id): array
    {
        $current = $this->settings->channel($id);
        $providers = [];
        foreach (ContactSettings::CHANNELS[$id]['providers'] as $name => $class) {
            $saved = $current['provider'] === $name ? $current['credentials'] : [];
            $fields = [];
            foreach ($class::fields() as $field => $about) {
                $fields[] = [
                    'name' => $field, 'label' => $about['label'], 'hint' => $about['hint'], 'secret' => $about['secret'],
                    'saved' => isset($saved[$field]),
                    'value' => $about['secret'] ? null : ($saved[$field] ?? null),
                ];
            }
            $providers[] = ['id' => $name, 'label' => $class::label(), 'fields' => $fields];
        }

        return [
            'id' => $id, 'label' => ContactSettings::CHANNELS[$id]['label'], 'enabled' => $this->settings->enabled($id),
            'provider' => $current['provider'], 'tested' => $this->settings->tested($id), 'tested_at' => $current['tested_at'],
            'providers' => $providers,
        ];
    }

    private function names(array $limits): array
    {
        return ['validade_em_minutos' => $limits['minutes'], 'tentativas' => $limits['attempts'], 'reenvios_por_hora' => $limits['resends']];
    }
}
