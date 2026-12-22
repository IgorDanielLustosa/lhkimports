<?php

namespace App\Contact;

use App\Models\Setting;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Configuração da confirmação de telefone. Tudo começa desligado, e desligado nada sai do servidor. */
class ContactSettings
{
    private const NAME = 'contato';

    /** @var array<string, array{label: string, providers: array<string, class-string<PhoneProvider>>}> */
    public const CHANNELS = [
        'sms' => ['label' => 'SMS', 'providers' => ['zenvia' => ZenviaSms::class, 'twilio' => TwilioSms::class]],
        'whatsapp' => ['label' => 'WhatsApp', 'providers' => ['meta' => MetaWhatsApp::class]],
    ];

    /** Padrão, mínimo e máximo de cada limite. */
    public const LIMITS = ['minutes' => [10, 3, 30], 'attempts' => [5, 3, 10], 'resends' => [3, 0, 10]];

    private const EMPTY = ['enabled' => false, 'provider' => null, 'credentials' => [], 'tested' => null, 'tested_at' => null];

    /** @return array{minutes: int, attempts: int, resends: int} */
    public function limits(): array
    {
        return $this->all()['limits'];
    }

    /** @return array{enabled: bool, provider: ?string, credentials: array<string, string>, tested: ?string, tested_at: ?string} */
    public function channel(string $channel): array
    {
        return $this->all()[$channel];
    }

    /** Vale só ligado de forma explícita e com o teste feito nas chaves atuais. */
    public function enabled(string $channel): bool
    {
        return isset(self::CHANNELS[$channel]) && $this->channel($channel)['enabled'] === true && $this->tested($channel);
    }

    public function tested(string $channel): bool
    {
        $current = $this->channel($channel);

        return $current['tested'] !== null && hash_equals($current['tested'], $this->fingerprint($current));
    }

    public function provider(string $channel): ?PhoneProvider
    {
        $current = $this->channel($channel);
        $class = self::CHANNELS[$channel]['providers'][$current['provider'] ?? ''] ?? null;

        return $class ? new $class($current['credentials']) : null;
    }

    /** @param array{minutes: int, attempts: int, resends: int} $limits */
    public function saveLimits(array $limits): void
    {
        $this->change(function (array $all) use ($limits) {
            $all['limits'] = $limits;

            return $all;
        });
    }

    /**
     * Guarda o provedor e as chaves. Campo vazio mantém o valor salvo do mesmo provedor.
     * Qualquer mudança desliga o canal e pede novo teste; salvar nunca liga. Devolve se algo mudou.
     *
     * @param  array<string, ?string>  $input
     */
    public function saveProvider(string $channel, string $provider, #[SensitiveParameter] array $input): bool
    {
        return $this->change(function (array $all) use ($channel, $provider, $input) {
            $current = $all[$channel];
            $saved = $current['provider'] === $provider ? $current['credentials'] : [];
            $credentials = $errors = [];
            foreach (self::CHANNELS[$channel]['providers'][$provider]::fields() as $name => $field) {
                $value = trim((string) ($input[$name] ?? '')) ?: ($saved[$name] ?? '');
                if ($value === '') {
                    $errors['credentials.'.$name] = 'Preencha: '.$field['label'].'.';
                } elseif (! preg_match($field['pattern'].'D', $value)) {
                    $errors['credentials.'.$name] = $field['label'].' parece incorreto. Copie de novo.';
                }
                $credentials[$name] = $value;
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if ($current['provider'] !== $provider || $credentials !== $current['credentials']) {
                $all[$channel] = ['provider' => $provider, 'credentials' => $credentials] + self::EMPTY;
            }

            return $all;
        });
    }

    /** Marca como testado só se as chaves ainda forem as mesmas que enviaram o código. */
    public function markTested(string $channel, string $fingerprint): bool
    {
        return $this->change(function (array $all) use ($channel, $fingerprint) {
            if (hash_equals($this->fingerprint($all[$channel]), $fingerprint)) {
                $all[$channel] = ['tested' => $fingerprint, 'tested_at' => now()->toIso8601String()] + $all[$channel];
            }

            return $all;
        });
    }

    public function toggle(string $channel, bool $enabled): bool
    {
        return $this->change(function (array $all) use ($channel, $enabled) {
            $ready = $all[$channel]['tested'] !== null && hash_equals($all[$channel]['tested'], $this->fingerprint($all[$channel]));
            abort_if($enabled && ! $ready, 422, 'Faça o teste de envio antes de ativar.');
            $all[$channel]['enabled'] = $enabled;

            return $all;
        });
    }

    /** Resumo do provedor e das chaves, para saber se mudaram depois do teste. */
    public function fingerprint(#[SensitiveParameter] array $channel): string
    {
        return hash_hmac('sha256', json_encode([$channel['provider'], $channel['credentials']]), (string) config('app.key'));
    }

    private function all(?Setting $setting = null): array
    {
        $saved = ($setting ?? Setting::find(self::NAME))?->value ?? [];
        $all = ['limits' => ($saved['limits'] ?? []) + array_map(fn (array $limit) => $limit[0], self::LIMITS)];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $all[$channel] = ($saved[$channel] ?? []) + self::EMPTY;
        }

        return $all;
    }

    private function change(Closure $change): bool
    {
        // A linha precisa existir para a trava valer entre duas gravações ao mesmo tempo.
        Setting::firstOrCreate(['name' => self::NAME], ['value' => []]);

        return DB::transaction(function () use ($change) {
            $setting = Setting::lockForUpdate()->find(self::NAME);
            $before = $this->all($setting);
            $after = $change($before);
            if ($after == $before) {
                return false;
            }

            return $setting->fill(['value' => $after])->save();
        });
    }
}
