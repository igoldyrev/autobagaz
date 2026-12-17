<?php

namespace App\Mail;

use App\Models\CallbackRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CallbackRequested extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public CallbackRequest $callbackRequest) {}

    public function heading(): string
    {
        return match ($this->callbackRequest->request_type) {
            'vehicle_selection' => 'Новая заявка на индивидуальный подбор',
            'installation' => 'Новая заявка на установку',
            default => 'Новая заявка на обратный звонок',
        };
    }

    public function build(): self
    {
        return $this->subject($this->heading())
            ->view('emails.callback-requests.created', ['heading' => $this->heading()]);
    }
}
