<?php

namespace App\Console\Commands;

use App\Services\Audit;
use App\Services\AuditChain;
use Illuminate\Console\Command;

class AuditoriaConferir extends Command
{
    protected $signature = 'auditoria:conferir';

    protected $description = 'Confere assinaturas, corrente e âncora da auditoria e avisa o Master se algo mudou';

    public function handle(AuditChain $chain): int
    {
        $result = Audit::automatic('rotina', fn () => $chain->check());
        $this->line(($result['ok'] ? '[ok] ' : '[falha] ')."Registros conferidos: {$result['checked']}. Anteriores às assinaturas: {$result['legacy']}.");
        foreach ($result['problems'] as $problem) {
            $this->error($problem);
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
