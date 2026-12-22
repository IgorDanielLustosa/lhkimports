<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\Aviso;
use App\Notifications\CodigoEmail;
use App\Notifications\PedidoAtualizado;
use App\Notifications\RedefinirSenha;
use Tests\TestCase;

class EmailTest extends TestCase
{
    public function test_todo_email_leva_a_logo_e_o_nome_da_pessoa(): void
    {
        config(['app.frontend_url' => 'https://loja.example']);
        app()->setLocale('pt_BR');
        $user = new User(['name' => 'José da Silva', 'email' => 'jose@example.com']);
        foreach ([new Aviso('Assunto', 'Texto'), new PedidoAtualizado('1', 'Assunto', 'Texto'), new CodigoEmail('123456'), new RedefinirSenha('token')] as $mail) {
            $html = (string) $mail->toMail($user)->render();
            $this->assertStringContainsString('Olá, José!', $html);
            $this->assertStringContainsString('src="https://loja.example/email-logo.png"', $html);
            $this->assertStringContainsString('background-color: #14171f', $html);
            $this->assertStringContainsString('Todos os direitos reservados.', $html);
            $this->assertStringNotContainsString('having trouble', $html);
        }
        $this->assertFileExists(base_path('../public/email-logo.png'));
    }

    /** O e-mail de cadastro vai para um endereço ainda não confirmado: o nome não pode virar propaganda nem link. */
    public function test_nome_nao_leva_links_nem_formatacao(): void
    {
        $greeting = fn (string $name) => (new User(['name' => $name]))->greeting();
        $this->assertSame('Olá, Ana-Clara!', $greeting('Ana-Clara Souza'));
        $this->assertSame('Olá!', $greeting('12345 !!!'));
        foreach (['[clique](https://golpe.example)', '<b>Oi</b>', "Ana\n# Título", 'https://golpe.example'] as $name) {
            $this->assertMatchesRegularExpression('/^Olá, [\p{L}]+!$/u', $greeting($name));
            $html = (string) (new Aviso('Assunto', 'Texto'))->toMail(new User(['name' => $name]))->render();
            $this->assertStringNotContainsString('golpe.example', $html);
        }
        $this->assertSame(36, mb_strlen($greeting(str_repeat('a', 100))));
    }
}
