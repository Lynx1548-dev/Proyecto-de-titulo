<div wire:poll.60s class="mb-4">
    @if ($alerts->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">Avisos de mantenciones</x-slot>
            <div role="status" class="space-y-2">
                @foreach ($alerts as $maintenance)
                    <p wire:key="maintenance-alert-{{ $maintenance->id }}">
                        <x-filament::badge :color="$maintenance->status === 'in_progress' ? 'info' : ($maintenance->displayStatus() === 'Pendiente' ? 'danger' : 'warning')">
                            {{ $maintenance->status === 'in_progress' ? 'En mantención' : ($maintenance->displayStatus() === 'Pendiente' ? 'Pendiente de inicio' : 'Próxima mantención') }}
                        </x-filament::badge>
                        <strong>{{ $maintenance->vehicle->license_plate }}</strong> — {{ $maintenance->title }}.
                        Fecha programada: {{ $maintenance->due_on->format('d/m/Y') }}.
                    </p>
                @endforeach
                <x-filament::link :href="\App\Filament\Resources\Maintenances\MaintenanceResource::getUrl('index')">
                    Ver mantenciones
                </x-filament::link>
            </div>
        </x-filament::section>
    @endif
</div>
