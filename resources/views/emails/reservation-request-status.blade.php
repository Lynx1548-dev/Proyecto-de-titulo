<x-mail::message>
# {{ $heading }}

Hola {{ $request->contact_first_name }},

{{ $message }}

<x-mail::panel>
**Vehículo:** {{ $request->vehicle->license_plate }}<br>
**Retiro:** {{ $request->start_date->format('d/m/Y') }}<br>
**Devolución:** {{ $request->end_date->format('d/m/Y') }}
</x-mail::panel>

@if ($rejectionReason)
**Motivo:** {{ $rejectionReason }}
@endif

Saludos,<br>
{{ config('app.name') }}
</x-mail::message>
