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

    public const EXPIRED = 'expired';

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
            self::EXPIRED => 'No se ha aprobado su solicitud',
            default => throw new InvalidArgumentException('Estado de notificación de solicitud no válido.'),
        });
    }

    public function content(): Content
    {
        [$heading, $message] = match ($this->event) {
            self::RECEIVED => ['Solicitud recibida', 'Hemos recibido tu solicitud y está pendiente de revisión. Nuestro equipo se pondrá en contacto contigo.'],
            self::APPROVED => ['Solicitud aprobada', 'Tu solicitud fue aprobada. El equipo se pondrá en contacto contigo para coordinar los siguientes pasos.'],
            self::REJECTED => ['Solicitud rechazada', 'No fue posible aprobar tu solicitud. A continuación encontrarás el motivo informado por nuestro equipo.'],
            self::EXPIRED => ['No se ha aprobado su solicitud', 'El plazo de respuesta venció. Si todavía necesitas el vehículo, envía una nueva solicitud con fechas vigentes.'],
            default => throw new InvalidArgumentException('Estado de notificación de solicitud no válido.'),
        };

        return new Content(
            markdown: 'emails.reservation-request-status',
            with: [
                'heading' => $heading,
                'message' => $message,
                'request' => $this->reservationRequest,
                'rejectionReason' => in_array($this->event, [self::REJECTED, self::EXPIRED], true) ? $this->reservationRequest->rejection_reason : null,
            ],
        );
    }
}
