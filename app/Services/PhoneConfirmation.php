<?php

namespace App\Services;

use App\Contact\ContactSettings;
use App\Contact\DeliveryFailed;
use App\Enums\Role;
use App\Models\ContactConfirmation;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Confirma o telefone do cliente por SMS ou WhatsApp, quando o canal está ativo. A equipe não passa por aqui. */
class PhoneConfirmation
{
    private const WAIT = 60;

    public function __construct(private ContactSettings $settings) {}

    /** @return list<array{id: string, label: string}> */
    public function channelsFor(User $user): array
    {
        if ($user->role !== Role::Cliente) {
            return [];
        }
        $active = array_filter(array_keys(ContactSettings::CHANNELS), $this->settings->enabled(...));

        return array_values(array_map(fn (string $id) => ['id' => $id, 'label' => ContactSettings::CHANNELS[$id]['label']], $active));
    }

    public function send(User $user, string $channel): void
    {
        $this->requireChannel($user, $channel);
        abort_if($user->phone_verified_at !== null, 409, 'Este telefone já está confirmado.');
        abort_unless($user->phone !== null && Phone::isMobile($user->phone), 422, 'Salve um número de celular antes de pedir o código.');
        $limits = $this->settings->limits();
        $hash = $this->phoneHash($user->phone);
        $this->limit($user->id, $hash, $limits['resends'] + 1);

        $code = $this->newCode();
        $sent = DB::transaction(function () use ($user, $channel, $hash, $code, $limits) {
            // Só o código mais novo vale.
            ContactConfirmation::where('user_id', $user->id)->whereIn('status', ['enviando', 'enviado'])->update(['status' => 'substituido']);

            return ContactConfirmation::create([
                'user_id' => $user->id, 'channel' => $channel, 'provider' => $this->settings->channel($channel)['provider'],
                'phone_hash' => $hash, 'phone_end' => substr($user->phone, -4), 'code_hash' => $this->digest($hash, $code),
                'status' => 'enviando', 'expires_at' => now()->addMinutes($limits['minutes']),
            ]);
        });

        try {
            $this->settings->provider($channel)->send(Phone::international($user->phone), $code, $limits['minutes']);
        } catch (DeliveryFailed $failure) {
            $sent->update(['status' => 'falha']);
            Audit::log('telefone.codigo_falhou', $user, ['canal' => $channel, 'motivo' => $failure->getMessage()], result: 'erro');
            abort(503, 'Não conseguimos enviar o código agora. Tente de novo mais tarde.');
        }
        // Um pedido mais novo pode ter substituído este enquanto o provedor respondia.
        ContactConfirmation::whereKey($sent->id)->where('status', 'enviando')->update(['status' => 'enviado']);
        Audit::log('telefone.codigo_enviado', $user, ['canal' => $channel, 'final_do_telefone' => $sent->phone_end]);
    }

    public function confirm(User $user, #[SensitiveParameter] string $code): void
    {
        $max = $this->settings->limits()['attempts'];
        // O erro só é lançado depois da transação, para a tentativa contada não ser desfeita.
        $result = DB::transaction(function () use ($user, $code, $max) {
            // Relido com trava: o número não pode mudar no meio da confirmação.
            $user = User::lockForUpdate()->findOrFail($user->id);
            $sent = ContactConfirmation::where('user_id', $user->id)->where('status', 'enviado')->latest('id')->lockForUpdate()->first();
            if ($sent === null || $user->phone === null) {
                return null;
            }
            $this->requireChannel($user, $sent->channel);
            $hash = $this->phoneHash($user->phone);
            if ($sent->expires_at->isPast() || ! hash_equals($sent->phone_hash, $hash)) {
                $sent->update(['status' => 'vencido']);

                return $sent;
            }
            $sent->attempts++;
            if (hash_equals($sent->code_hash, $this->digest($hash, $code))) {
                $sent->fill(['status' => 'confirmado', 'confirmed_at' => now()]);
                $user->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => $sent->channel])->save();
            } elseif ($sent->attempts >= $max) {
                $sent->status = 'bloqueado';
            }
            $sent->save();

            return $sent;
        });

        if ($result?->status === 'confirmado') {
            Audit::log('telefone.confirmado', $user, ['canal' => $result->channel, 'final_do_telefone' => $result->phone_end]);

            return;
        }
        if ($result !== null && $result->status !== 'vencido') {
            Audit::log('telefone.codigo_incorreto', $user, ['canal' => $result->channel, 'tentativa' => $result->attempts], result: 'negado');
        }
        throw ValidationException::withMessages(['code' => $result?->status === 'enviado' ? 'Código incorreto.' : 'Código incorreto ou vencido. Peça outro código.']);
    }

    /** Envia um código de teste ao número escolhido pelo administrador. É o único envio possível com o canal desligado. */
    public function sendTest(string $channel, string $phone): void
    {
        $provider = $this->settings->provider($channel);
        abort_if($provider === null, 422, 'Salve o provedor e as chaves antes de testar.');
        abort_unless(RateLimiter::attempt('contato-teste:'.$channel, 10, fn () => true, 3600), 429, 'Muitos testes seguidos. Aguarde uma hora.');
        $code = $this->newCode();
        $fingerprint = $this->settings->fingerprint($this->settings->channel($channel));

        try {
            $provider->send(Phone::international($phone), $code, 10);
        } catch (DeliveryFailed $failure) {
            Audit::log('contato.teste_falhou', null, ['canal' => $channel, 'motivo' => $failure->getMessage()], result: 'erro');
            $reason = $failure->getMessage() === 'sem_resposta' ? 'não respondeu' : 'recusou o envio ('.str_replace('http_', 'erro ', $failure->getMessage()).')';
            abort(422, 'O provedor '.$reason.'. Confira as chaves e tente de novo.');
        }
        RateLimiter::clear('contato-teste-codigo:'.$channel);
        Cache::put('contato-teste:'.$channel, ['fingerprint' => $fingerprint, 'code' => $this->digest($channel, $code)], now()->addMinutes(10));
        Audit::log('contato.teste_enviado', null, ['canal' => $channel, 'final_do_telefone' => substr($phone, -4)]);
    }

    public function confirmTest(string $channel, #[SensitiveParameter] string $code): void
    {
        $key = 'contato-teste:'.$channel;
        $test = Cache::get($key);
        $allowed = RateLimiter::hit('contato-teste-codigo:'.$channel, 600) <= 5;
        if (! $allowed || ! is_array($test) || ! hash_equals($test['code'], $this->digest($channel, $code))) {
            throw ValidationException::withMessages(['code' => 'Código incorreto ou vencido.']);
        }
        Cache::forget($key);
        abort_unless($this->settings->markTested($channel, $test['fingerprint']), 409, 'As chaves mudaram depois do envio. Faça o teste de novo.');
        Audit::log('contato.testado', null, ['canal' => $channel]);
    }

    private function requireChannel(User $user, string $channel): void
    {
        abort_unless($user->role === Role::Cliente && $this->settings->enabled($channel), 403, 'A confirmação por telefone não está disponível.');
    }

    /** Conta por pessoa e por número: trocar de conta não permite encher o celular de alguém. */
    private function limit(int $userId, string $phoneHash, int $perHour): void
    {
        abort_unless(RateLimiter::attempt('telefone-espera:'.$userId, 1, fn () => true, self::WAIT), 429, 'Aguarde um minuto para pedir outro código.');
        foreach (['telefone-conta:'.$userId, 'telefone-numero:'.$phoneHash] as $key) {
            abort_if(RateLimiter::hit($key, 3600) > $perHour, 429, 'Limite de códigos atingido. Tente de novo em uma hora.');
        }
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function phoneHash(string $phone): string
    {
        return hash_hmac('sha256', 'telefone|'.$phone, (string) config('app.key'));
    }

    private function digest(string $context, #[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', 'codigo|'.$context.'|'.$code, (string) config('app.key'));
    }
}
