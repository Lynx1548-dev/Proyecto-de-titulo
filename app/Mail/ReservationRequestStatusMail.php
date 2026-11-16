<?php

namespace App\Mail;

use App\Models\ReservationRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use InvalidArgumentException;

class ReservationRequestStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const RECEIVED = 'received';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public ReservationRequest $reservationRequest, public string $event)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->event) {
            self::RECEIVED => 'Solicitud de arriendo recibida',
            self::APPROVED => 'Solicitud de arriendo aprobada',
            self::REJECTED => 'Solicitud de arriendo rechazada',
            default => throw new InvalidArgumentException('Estado de notificación de solicitud no válido.'),
        });
    }

    public function content(): Content
    {
        [$heading, $message] = match ($this->event) {
            self::RECEIVED => ['Solicitud recibida', 'Hemos recibido tu solicitud y está pendiente de revisión. Nuestro equipo se pondrá en contacto contigo.'],
            self::APPROVED => ['Solicitud aprobada', 'Tu solicitud fue aprobada. El equipo se pondrá en contacto contigo para coordinar los siguientes pasos.'],
            self::REJECTED => ['Solicitud rechazada', 'No fue posible aprobar tu solicitud. A continuación encontrarás el motivo informado por nuestro equipo.'],
            default => throw new InvalidArgumentException('Estado de notificación de solicitud no válido.'),
        };

        return new Content(
            markdown: 'emails.reservation-request-status',
            with: [
                'heading' => $heading,
                'message' => $message,
                'request' => $this->reservationRequest,
                // Entities are never Markdown syntax, and the plain-text part decodes them back.
                'greetingName' => preg_replace_callback('/[!-\/:-@\[-`{-~\t\r\n]/', fn (array $match): string => '&#'.ord($match[0]).';', $this->reservationRequest->contact_first_name),
                'rejectionReason' => $this->event === self::REJECTED ? $this->reservationRequest->rejection_reason : null,
            ],
        );
    }
}
