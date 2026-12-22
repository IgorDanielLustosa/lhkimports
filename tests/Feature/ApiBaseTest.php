<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_responde_com_cabecalhos_de_seguranca(): void
    {
        $this->getJson('/v1/status')
            ->assertOk()
            ->assertExactJson(['status' => 'ok'])
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_cors_aceita_somente_o_site(): void
    {
        config(['cors.allowed_origins' => ['https://lhkimports.com.br']]);

        $this->getJson('/v1/status', ['Origin' => 'https://lhkimports.com.br'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://lhkimports.com.br');

        $other = $this->getJson('/v1/status', ['Origin' => 'https://malicioso.example']);
        $this->assertNotSame('https://malicioso.example', $other->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $other->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_ip_do_visitante_so_vale_com_a_chave_da_loja(): void
    {
        config(['app.proxy_key' => 'chave-da-loja']);
        Route::get('/ip-teste', fn (Request $request) => $request->ip());
        $ip = fn (string $key, string $value) => $this->get('/ip-teste', ['X-LHK-Proxy-Key' => $key, 'X-LHK-Client-IP' => $value])->getContent();

        $this->assertSame('9.9.9.9', $ip('chave-da-loja', '9.9.9.9'));
        $this->assertSame('127.0.0.1', $ip('errada', '9.9.9.9'));
        $this->assertSame('127.0.0.1', $ip('chave-da-loja', 'texto'));
        config(['app.proxy_key' => '']);
        $this->assertSame('127.0.0.1', $ip('', '9.9.9.9'));
    }

    public function test_erro_interno_nao_revela_detalhes(): void
    {
        config(['app.debug' => false]);
        Route::get('/erro-de-teste', fn () => throw new RuntimeException('segredo interno'));

        $this->get('/erro-de-teste')->assertStatus(500)->assertDontSee('segredo interno');
    }

    public function test_rota_protegida_nega_visitante(): void
    {
        Route::get('/privado', fn () => 'dados')->middleware('auth:sanctum');

        $this->get('/privado')->assertUnauthorized()->assertDontSee('dados');
    }

    public function test_excesso_de_requisicoes_e_bloqueado(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/v1/status')->assertOk();
        }

        $this->getJson('/v1/status')->assertTooManyRequests();
    }

    public function test_diagnostico_aprova_instalacao_correta(): void
    {
        config(['app.debug' => false]);

        $this->artisan('app:diagnostico')
            ->expectsOutputToContain('[ok] Conexão com o banco')
            ->assertSuccessful();
    }

    public function test_diagnostico_acusa_falha_sem_revelar_o_servidor(): void
    {
        config(['app.debug' => false, 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'servidor-secreto.invalid']);

        $this->artisan('app:diagnostico', ['--email' => 'teste@example.com'])
            ->expectsOutputToContain('[falha] Envio de e-mail')
            ->doesntExpectOutputToContain('servidor-secreto')
            ->assertFailed();
    }
}
