<?php

use App\Services\AuditChain;
use App\Services\ProfileChanges;
use App\Services\Refunds;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// A hospedagem não permite processos permanentes nem abrir outros processos (proc_open).
// Por isso os comandos rodam dentro do próprio schedule:run, chamado pelo cron a cada minuto.
Schedule::call(fn () => Artisan::call('pedidos:expirar'))
    ->name('pedidos-expirar')->everyMinute()->withoutOverlapping(5);

Schedule::call(fn () => app(ProfileChanges::class)->expireOverdue())
    ->name('convites-expirar')->everyFiveMinutes()->withoutOverlapping(5);

Schedule::call(fn () => app(Refunds::class)->followUp())
    ->name('estornos-acompanhar')->everyMinute()->withoutOverlapping(5);

// Auditoria: sela o que ficou solto, confere tudo de madrugada, copia para fora do banco e manda a impressão digital.
Schedule::call(fn () => app(AuditChain::class)->seal())->name('auditoria-selar')->everyMinute()->withoutOverlapping(5);
Schedule::call(fn () => Artisan::call('auditoria:conferir'))->name('auditoria-conferir')->dailyAt('06:15')->withoutOverlapping(60);
Schedule::call(fn () => Artisan::call('auditoria:copiar'))->name('auditoria-copiar')->dailyAt('06:45')->withoutOverlapping(60);
Schedule::call(fn () => app(AuditChain::class)->mailFingerprint())->name('auditoria-digital')->weeklyOn(1, '11:00');

Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))
    ->name('fila')->everyMinute()->withoutOverlapping(5);
