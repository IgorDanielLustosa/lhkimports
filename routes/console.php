<?php

use Illuminate\Support\Facades\Schedule;

// A hospedagem não permite processos permanentes: o cron esvazia a fila a cada minuto.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping(5);
