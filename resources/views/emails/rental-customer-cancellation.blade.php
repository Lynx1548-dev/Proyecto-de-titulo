<x-mail::message>
# Solicitud de cancelación registrada

Hola {{ $rental->customer->first_name }},

El personal registró la cancelación de tu reserva a solicitud tuya.

<x-mail::panel>
**Motivo:** {{ $rental->cancellation_reason }}<br>
**Vehículo:** {{ $rental->vehicle->license_plate }}<br>
**Retiro:** {{ $rental->start_date->format('d/m/Y') }} {{ $rental->start_time ? substr($rental->start_time, 0, 5) : '(hora desconocida)' }}<br>
**Devolución prevista:** {{ $rental->end_date->format('d/m/Y') }} {{ $rental->end_time ? substr($rental->end_time, 0, 5) : '(hora desconocida)' }}
</x-mail::panel>

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
