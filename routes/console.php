<?php

use App\Services\ProfileChanges;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// A hospedagem não permite processos permanentes nem abrir outros processos (proc_open).
// Por isso os comandos rodam dentro do próprio schedule:run, chamado pelo cron a cada minuto.
Schedule::call(fn () => Artisan::call('pedidos:expirar'))
    ->name('pedidos-expirar')->everyMinute()->withoutOverlapping(5);

Schedule::call(fn () => app(ProfileChanges::class)->expireOverdue())
    ->name('convites-expirar')->everyFiveMinutes()->withoutOverlapping(5);

Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))
    ->name('fila')->everyMinute()->withoutOverlapping(5);
