<x-filament-panels::page>
    <style>
        .rental-report-table { width: 100%; border-collapse: collapse; }
        .rental-report-table th, .rental-report-table td { padding: .75rem; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, .2); }
        .rental-report-table th { font-weight: 600; }
    </style>
    <x-filament::section>
        <form wire:submit="applyMonth" style="display:flex;flex-wrap:wrap;align-items:center;gap:1rem;">
            <label for="report-month">Mes del reporte</label>
            <x-filament::input.wrapper>
                <x-filament::input id="report-month" type="month" wire:model="month" required />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="applyMonth">Ver reporte</x-filament::button>
        </form>
        @error('month')
            <p role="alert" class="mt-2 text-danger-600">{{ $message }}</p>
        @enderror
        <p class="mt-4" role="status">
            <strong>{{ $report['month_label'] }}</strong> · {{ $report['total'] }} {{ $report['total'] === 1 ? 'arriendo' : 'arriendos' }}.
        </p>
    </x-filament::section>

    @if ($report['total'] === 0)
        <x-filament::section heading="No hay arriendos para este mes">
            No se registran arriendos activos o finalizados con fecha de inicio en el mes seleccionado. Selecciona otro mes para consultar sus estadísticas.
        </x-filament::section>
    @else
        @livewire(\App\Filament\Widgets\Reports\VehicleRentalsChart::class, ['rows' => $report['vehicles']], key('vehicles-report-'.$report['month'].'-'.md5(json_encode($report['vehicles']))))

        <x-filament::section heading="Ranking de vehículos">
            <div style="overflow-x:auto;">
                <table class="fi-ta-table rental-report-table">
                    <caption class="sr-only">Vehículos más arrendados en {{ $report['month_label'] }}</caption>
                    <thead><tr><th scope="col">Vehículo y patente</th><th scope="col">Arriendos</th></tr></thead>
                    <tbody>
                        @foreach ($report['vehicles'] as $vehicle)
                            <tr><td>{{ $vehicle['label'] }}</td><td>{{ $vehicle['count'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:1.5rem;align-items:start;">
            <div style="display:grid;gap:1.5rem;">
                @livewire(\App\Filament\Widgets\Reports\CategoryRentalsChart::class, ['rows' => $report['categories']], key('categories-report-'.$report['month'].'-'.md5(json_encode($report['categories']))))
                <x-filament::section heading="Frecuencia por categoría">
                    <div style="overflow-x:auto;">
                        <table class="fi-ta-table rental-report-table">
                            <caption class="sr-only">Distribución por categoría en {{ $report['month_label'] }}</caption>
                            <thead><tr><th scope="col">Categoría</th><th scope="col">Frecuencia</th><th scope="col">Porcentaje</th></tr></thead>
                            <tbody>
                                @foreach ($report['categories'] as $category)
                                    <tr><td>{{ $category['name'] }}</td><td>{{ $category['count'] }}</td><td>{{ number_format($category['percentage'], 1, ',', '.') }}%</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>
            <x-filament::section heading="Clientes más frecuentes" description="Los diez clientes con más arriendos en el mes seleccionado.">
                <ol style="display:grid;gap:1rem;">
                    @foreach ($report['clients'] as $client)
                        <li style="display:flex;align-items:center;justify-content:space-between;gap:1rem;">
                            <div>
                                <strong>{{ $loop->iteration }}. {{ $client['name'] }}</strong>
                                <p>RUT: {{ $client['rut'] }}</p>
                            </div>
                            <x-filament::badge>{{ $client['count'] }} {{ $client['count'] === 1 ? 'arriendo' : 'arriendos' }}</x-filament::badge>
                        </li>
                    @endforeach
                </ol>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
