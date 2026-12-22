<?php

namespace App\Jobs;

use App\Models\PaymentEvent;
use App\Services\Payments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessPaymentEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /** @var list<int> */
    public array $backoff = [30, 60, 300, 900, 3600];

    public function __construct(public int $eventId) {}

    public function handle(Payments $payments): void
    {
        $payments->process(PaymentEvent::findOrFail($this->eventId), willRetry: $this->attempts() < $this->tries);
    }
}
