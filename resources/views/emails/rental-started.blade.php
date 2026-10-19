<x-mail::message>
# Entrega del vehículo registrada

Hola {{ $rental->customer->first_name }},

El personal registró la entrega del vehículo y el inicio de tu arriendo.

<x-mail::panel>
**Vehículo:** {{ $rental->vehicle->license_plate }}<br>
**Retiro:** {{ $rental->start_date->format('d/m/Y') }}<br>
**Devolución:** {{ $rental->end_date->format('d/m/Y') }}
</x-mail::panel>

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
