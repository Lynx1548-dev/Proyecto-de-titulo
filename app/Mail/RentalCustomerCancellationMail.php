<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdown;
use App\Models\Rental;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RentalCustomerCancellationMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdown, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public Rental $rental)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reserva cancelada a solicitud del cliente');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.rental-customer-cancellation',
            with: [
                'rental' => $this->rental,
                'greetingName' => self::escapeMarkdown($this->rental->customer->first_name),
                'reason' => self::escapeMarkdown($this->rental->cancellation_reason),
            ],
        );
    }
}
