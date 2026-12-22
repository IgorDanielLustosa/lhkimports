<?php

namespace App\Console\Commands;

use App\Services\AuditChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Diagnostico extends Command
{
    protected $signature = 'app:diagnostico {--email= : Envia um e-mail de teste para este endereço}';

    protected $description = 'Verifica configuração, banco e, se pedido, o envio de e-mail';

    public function handle(): int
    {
        $ok = $this->check('APP_KEY definida', fn () => filled(config('app.key')));
        $ok = $this->check('Modo de depuração desligado', fn () => ! config('app.debug')) && $ok;
        $ok = $this->check('Hash de senha disponível', fn () => Hash::check('teste', Hash::make('teste'))) && $ok;
        $ok = $this->check('Conexão com o banco', fn () => DB::select('select 1') !== []) && $ok;

        // Só avisa: sem os gatilhos a auditoria continua assinada, mas o banco não recusa alterações.
        if (Schema::hasTable('audit_seals')) {
            $this->check('Auditoria protegida pelo banco', fn () => AuditChain::databaseProtected());
        }

        if ($email = $this->option('email')) {
            $ok = $this->check('Envio de e-mail', function () use ($email) {
                Mail::raw('Teste de envio da LHK Imports.', fn ($message) => $message
                    ->to($email)->subject('Teste de e-mail'));

                return true;
            }) && $ok;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $label, callable $test): bool
    {
        try {
            $passed = (bool) $test();
            $detail = '';
        } catch (Throwable $e) {
            // Só o tipo do erro: a mensagem pode conter usuário e servidor.
            $passed = false;
            $detail = ' ('.class_basename($e).', código '.$e->getCode().')';
        }

        $this->line(($passed ? '[ok] ' : '[falha] ').$label.$detail);

        return $passed;
    }
}
