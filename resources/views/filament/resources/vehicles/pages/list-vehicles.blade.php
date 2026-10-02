<x-filament-panels::page>

    @php
        $vehicles = $this->getVehicles();
    @endphp

    <div class="w-full max-w-md">
        <label for="vehicle-search" class="sr-only">Buscar vehículos</label>
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input
                id="vehicle-search"
                type="search"
                wire:model.live.debounce.400ms="search"
                placeholder="Buscar por marca, modelo o patente..."
            />
        </x-filament::input.wrapper>
    </div>

    @if ($vehicles->count())

        <div
            style="
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
                gap: 1rem;
            "
        >

            @foreach ($vehicles as $vehicle)

                <div
                    style="
                        background: white;
                        border-radius: 16px;
                        overflow: hidden;
                        border: 1px solid #e5e7eb;
                        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
                    "
                >

                    {{-- IMAGEN --}}
                    <div
                        style="
                            width: 100%;
                            height: 135px;
                            background: #f3f4f6;
                            overflow: hidden;
                        "
                    >

                        @if ($vehicle->image)

                            <img
                                src="{{ asset('storage/' . $vehicle->image) }}"
                                alt="{{ $vehicle->vehicleVersion->vehicleModel->brand->name ?? '' }}
                                     {{ $vehicle->vehicleVersion->vehicleModel->name ?? '' }}"
                                style="
                                    width: 100%;
                                    height: 100%;
                                    object-fit: cover;
                                "
                            >

                        @else

                            <div
                                style="
                                    width: 100%;
                                    height: 100%;
                                    display: flex;
                                    align-items: center;
                                    justify-content: center;
                                    color: #9ca3af;
                                "
                            >
                                Sin imagen
                            </div>

                        @endif

                    </div>


                    {{-- CONTENIDO --}}
                    <div style="padding: 1.25rem;">

                        {{-- MARCA --}}
                        <div
                            style="
                                font-size: 0.8rem;
                                color: #6b7280;
                                text-transform: uppercase;
                                font-weight: 600;
                            "
                        >
                            {{ $vehicle->vehicleVersion->vehicleModel->brand->name ?? 'Sin marca' }}
                        </div>


                        {{-- MODELO --}}
                        <h2
                            style="
                                font-size: 1.25rem;
                                font-weight: 700;
                                color: #111827;
                                margin-top: 2px;
                            "
                        >
                            {{ $vehicle->vehicleVersion->vehicleModel->name ?? 'Sin modelo' }}
                        </h2>


                        {{-- CATEGORÍA --}}
                        <div
                            style="
                                font-size: 0.9rem;
                                color: #6b7280;
                                margin-top: 2px;
                            "
                        >
                            {{ $vehicle->vehicleVersion->vehicleModel->vehicleCategory->name ?? 'Sin categoría' }}
                        </div>


                        {{-- DATOS PRINCIPALES --}}
                        <div
                            style="
                                margin-top: 1rem;
                                display: grid;
                                grid-template-columns: 1fr 1fr;
                                gap: 0.75rem;
                                font-size: 0.9rem;
                            "
                        >

                            <div>
                                <div style="color:#6b7280;">Patente</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->license_plate }}
                                </strong>
                            </div>

                            <div>
                                <div style="color:#6b7280;">Año</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->year }}
                                </strong>
                            </div>

                            <div>
                                <div style="color:#6b7280;">Transmisión</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->vehicleVersion->transmission ?? '-' }}
                                </strong>
                            </div>

                            <div>
                                <div style="color:#6b7280;">Combustible</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->vehicleVersion->fuel_type ?? '-' }}
                                </strong>
                            </div>

                            <div>
                                <div style="color:#6b7280;">Pasajeros</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->vehicleVersion->passenger_capacity ?? '-' }}
                                </strong>
                            </div>

                            <div>
                                <div style="color:#6b7280;">Maletas</div>

                                <strong style="color:#111827;">
                                    {{ $vehicle->vehicleVersion->luggage_capacity ?? 'Sin especificar' }}
                                </strong>
                            </div>

                        </div>


                        {{-- PRECIO --}}
                        <div
                            style="
                                margin-top: 1.2rem;
                                padding-top: 1rem;
                                border-top: 1px solid #e5e7eb;
                            "
                        >

                            <span
                                style="
                                    font-size: 1.3rem;
                                    font-weight: 700;
                                    color: #111827;
                                "
                            >
                                ${{ number_format($vehicle->daily_rate, 0, ',', '.') }}
                            </span>

                            <span style="color:#6b7280; font-size:0.9rem;">
                                / día
                            </span>

                        </div>


                        {{-- ESTADO --}}
                        <div style="margin-top: 1rem;">
                            <x-filament::badge :color="match ($vehicle->operationalStatus()) { 'Disponible' => 'success', 'En mantención' => 'warning', default => 'info' }">
                                {{ $vehicle->operationalStatus() }}
                            </x-filament::badge>
                            @unless ($vehicle->is_active)
                                <span style="font-size:0.8rem; color:#6b7280;">Oculto del catálogo</span>
                            @endunless
                        </div>

                        {{-- EDITAR --}}
                        <div style="margin-top: 1.25rem;">

                            <a
                                href="{{ \App\Filament\Resources\Vehicles\VehicleResource::getUrl('edit', ['record' => $vehicle]) }}"
                                style="
                                    display:block;
                                    width:100%;
                                    padding:10px;
                                    text-align:center;
                                    background:#f59e0b;
                                    color:white;
                                    border-radius:8px;
                                    font-weight:600;
                                    text-decoration:none;
                                "
                            >
                                Editar vehículo
                            </a>

                        </div>

                    </div>

                </div>

            @endforeach

        </div>


        {{-- PAGINACIÓN --}}
        <div style="margin-top: 2rem;">
            {{ $vehicles->links() }}
        </div>

    @else

        <div
            style="
                padding: 3rem;
                text-align:center;
                background:white;
                border-radius:12px;
                border:1px solid #e5e7eb;
            "
        >

            <h2 style="font-size:1.2rem; font-weight:600;">
                {{ $this->search !== '' ? 'No se encontraron vehículos' : 'No hay vehículos registrados' }}
            </h2>

            <p style="margin-top:5px; color:#6b7280;">
                {{ $this->search !== '' ? 'Prueba con otra marca, modelo o patente.' : 'Agrega tu primer vehículo utilizando el botón superior.' }}
            </p>

        </div>

    @endif

</x-filament-panels::page>

