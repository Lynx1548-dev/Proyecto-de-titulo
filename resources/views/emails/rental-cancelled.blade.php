<x-mail::message>
# Reserva cancelada

Hola {{ $rental->customer->first_name }},

Tu reserva fue cancelada porque el vehículo no se retiró dentro del período solicitado.

<x-mail::panel>
**Vehículo:** {{ $rental->vehicle->license_plate }}<br>
**Retiro:** {{ $rental->start_date->format('d/m/Y') }} {{ $rental->start_time ? substr($rental->start_time, 0, 5) : '(hora desconocida)' }}<br>
**Devolución prevista:** {{ $rental->end_date->format('d/m/Y') }} {{ $rental->end_time ? substr($rental->end_time, 0, 5) : '(hora desconocida)' }}
</x-mail::panel>

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
