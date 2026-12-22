<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_agenda_expira_pedidos_sem_abrir_outros_processos(): void
    {
        $variant = $this->makeVariant(5000);
        $order = $this->placeOrder($this->customer(), [$variant->id => 1]);
        $this->travel(2)->days();

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotSame('aguardando_pagamento', Order::findOrFail($order->id)->status->value ?? Order::findOrFail($order->id)->status);
        // Um comando do agendador com linha de comando própria dependeria de proc_open.
        foreach (app(Schedule::class)->events() as $event) {
            $this->assertNull($event->command);
        }
    }
}
