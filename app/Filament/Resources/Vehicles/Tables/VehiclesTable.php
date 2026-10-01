<?php

namespace App\Filament\Resources\Vehicles\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VehiclesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('operational_status')->label('Estado')->badge()
                    ->getStateUsing(fn ($record) => $record->operationalStatus())
                    ->color(fn (string $state) => match ($state) {
                        'Disponible' => 'success', 'En mantención' => 'warning', default => 'info'
                    }),
                TextColumn::make('vehicleVersion.vehicleModel.brand.name')
                    ->label('Marca')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('vehicleVersion.vehicleModel.name')
                    ->label('Modelo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('vehicleVersion.vehicleModel.vehicleCategory.name')
                    ->label('Categoría')
                    ->badge()
                    ->sortable(),

                TextColumn::make('year')
                    ->label('Año')
                    ->sortable(),

                TextColumn::make('license_plate')
                    ->label('Patente')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('vehicleVersion.transmission')
                    ->label('Transmisión')
                    ->sortable(),

                TextColumn::make('vehicleVersion.fuel_type')
                    ->label('Combustible')
                    ->sortable(),

                TextColumn::make('vehicleVersion.passenger_capacity')
                    ->label('Pasajeros')
                    ->sortable(),

                TextColumn::make('daily_rate')
                    ->label('Precio diario')
                    ->money('CLP')
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label('Activo')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Sí' : 'No'
                    )
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'
                    ),
            ])

            ->filters([
                SelectFilter::make('is_active')
                    ->label('Activo')
                    ->options([
                        true => 'Sí',
                        false => 'No',
                    ]),
            ])

            ->recordActions([
                EditAction::make(),
            ])

            ->defaultSort('id', 'desc');
    }
}
