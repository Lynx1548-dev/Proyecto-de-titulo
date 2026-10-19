<x-mail::message>
# Reserva cancelada

Hola {{ $rental->customer->first_name }},

Tu reserva fue cancelada porque el vehículo no se retiró dentro del período solicitado.

<x-mail::panel>
**Vehículo:** {{ $rental->vehicle->license_plate }}<br>
**Retiro:** {{ $rental->start_date->format('d/m/Y') }}<br>
**Devolución prevista:** {{ $rental->end_date->format('d/m/Y') }}
</x-mail::panel>

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
