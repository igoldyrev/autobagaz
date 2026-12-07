<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

class OrderPaid extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $snapshot, public string $adminUrl) {}

    public function build(): self
    {
        return $this->subject(($this->snapshot['test'] ? '[Тест] ' : '').'Заказ '.$this->snapshot['number'].' оплачен')
            ->view('emails.orders.paid');
    }
}
