<?php

namespace App\Providers;

use App\Payments\MercadoPagoCredentials;
use App\Payments\MercadoPagoGateway;
use App\Payments\PaymentGateway;
use App\Payments\SimulatedGateway;
use App\Services\AuditChain;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditChain::class);

        $this->app->singleton(PaymentGateway::class, fn () => match (config('loja.gateway')) {
            'mercadopago' => $this->mercadoPago(),
            'simulado' => $this->app->isProduction()
                ? throw new RuntimeException('O pagamento simulado não pode ser usado em produção.')
                : new SimulatedGateway,
            default => throw new RuntimeException('Nenhum provedor de pagamento configurado.'),
        });
    }

    private function mercadoPago(): MercadoPagoGateway
    {
        $credentials = $this->app->make(MercadoPagoCredentials::class)->current();

        return new MercadoPagoGateway($credentials['token'], $credentials['webhook_secret']);
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Bloqueia migrate:fresh, db:wipe e similares em produção.
        DB::prohibitDestructiveCommands($production);

        // Fora de produção, consultas N+1 e atribuições indevidas viram erro.
        Model::shouldBeStrict(! $production);

        if ($production) {
            URL::forceScheme('https');
        }

        // Depois da resposta, os registros novos entram na corrente da auditoria.
        $this->app->terminating(fn () => $this->app->make(AuditChain::class)->sealPending());

        Password::defaults(fn () => $production
            ? Password::min(12)->uncompromised()
            : Password::min(12));

        // O catálogo tem limite maior: o servidor do site consulta em nome dos visitantes.
        RateLimiter::for('api', fn (Request $request) => $request->is('v1/catalogo/*')
            ? Limit::perMinute(1200)->by('catalogo:'.$request->ip())
            : Limit::perMinute(120)->by('api:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('perfil', fn (Request $request) => Limit::perMinute(20)->by('perfil:'.$request->ip()));
        RateLimiter::for('sensivel', fn (Request $request) => Limit::perMinute(10)->by('sensivel:'.$request->ip()));
    }
}
