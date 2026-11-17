<?php

namespace App\Filament\Resources\Vehicles\Schemas;

use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class VehicleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make('Identificación del vehículo')
                    ->description('Marca, modelo y datos de identificación.')
                    ->columns(2)
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->schema([
                        TextInput::make('brand')
                            ->label('Marca')
                            ->required()
                            ->maxLength(120),

                        TextInput::make('model')
                            ->label('Modelo')
                            ->required()
                            ->maxLength(120),

                        Select::make('category')
                            ->label('Categoría')
                            ->options(fn (): array => VehicleCategory::query()
                                ->orderBy('name')
                                ->pluck('name', 'name')
                                ->all() + [
                                    'Sedán' => 'Sedán',
                                    'SUV' => 'SUV',
                                    'Hatchback' => 'Hatchback',
                                    'Pickup' => 'Pickup',
                                    'Van' => 'Van',
                                ])
                            ->searchable()
                            ->required(),

                        TextInput::make('year')
                            ->label('Año')
                            ->integer()
                            ->minValue(1900)
                            ->maxValue(now(config('app.business_timezone'))->year)
                            ->required(),

                        TextInput::make('license_plate')
                            ->label('Patente')
                            ->maxLength(20)
                            ->mutateStateForValidationUsing(fn (?string $state): string => Vehicle::normalizeLicensePlate($state))
                            // Same expression as the normalized index, so historical plates with separators count before the photo is stored.
                            ->scopedUnique(
                                column: fn (): Expression => DB::raw("UPPER(REPLACE(REPLACE(REPLACE(REPLACE(license_plate, ' ', ''), '-', ''), '.', ''), '_', ''))"),
                                ignoreRecord: true,
                            )
                            ->validationMessages(['unique' => 'Ya existe un vehículo con esta patente.'])
                            ->required(),
                    ]),

                Section::make('Imagen del vehículo')
                    ->description('La fotografía que se muestra en la tarjeta.')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('image')
                            ->label('Fotografía')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->rule('image')
                            ->rule('extensions:jpg,jpeg,png,webp')
                            ->imageEditor()
                            ->imagePreviewHeight('220')
                            ->maxSize(5120)
                            ->helperText('JPEG, PNG o WebP de hasta 5 MB.')
                            ->directory('vehicles')
                            ->disk('public')
                            ->visibility('public')
                            ->preventFilePathTampering()
                            ->required(fn (string $operation): bool => $operation === 'create'),
                    ]),

                Section::make('Características')
                    ->description('Transmisión, combustible y capacidad del vehículo.')
                    ->columns(2)
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->schema([

                        Select::make('transmission')
                            ->label('Transmisión')
                            ->options([
                                'Manual' => 'Manual',
                                'Automática' => 'Automática',
                            ])
                            ->required(),

                        Select::make('fuel_type')
                            ->label('Combustible')
                            ->options([
                                'Gasolina' => 'Gasolina',
                                'Diésel' => 'Diésel',
                                'Híbrido' => 'Híbrido',
                                'Eléctrico' => 'Eléctrico',
                            ])
                            ->required(),

                        TextInput::make('passenger_capacity')
                            ->label('Pasajeros')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(9)
                            ->required(),

                        TextInput::make('luggage_capacity')
                            ->label('Cantidad de maletas')
                            ->integer()
                            ->minValue(0)
                            ->nullable(),
                    ]),

                Section::make('Tarifa y disponibilidad')
                    ->description('Precio de arriendo y estado del vehículo.')
                    ->columnSpan(1)
                    ->schema([

                        TextInput::make('daily_rate')
                            ->label('Precio diario')
                            ->prefix('$')
                            ->suffix('CLP / día')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(99999999.99)
                            ->required(),

                        Toggle::make('is_disabled')
                            ->label('Desactivar vehículo')
                            ->helperText('Un vehículo desactivado no aparece en el catálogo ni puede ingresar a nuevas mantenciones.')
                            ->default(false),
                    ]),
            ]);
    }
}
