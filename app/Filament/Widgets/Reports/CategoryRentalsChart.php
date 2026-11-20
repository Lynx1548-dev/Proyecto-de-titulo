<?php

namespace App\Filament\Widgets\Reports;

use App\Filament\Pages\StatisticalReports;
use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Locked;

class CategoryRentalsChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Categorías más utilizadas';

    protected ?string $description = 'Distribución de los arriendos por categoría de vehículo.';

    protected ?string $maxHeight = '350px';

    protected ?array $options = ['plugins' => ['legend' => ['position' => 'bottom']]];

    #[Locked]
    public array $rows = [];

    public static function canView(): bool
    {
        return StatisticalReports::canAccess();
    }

    protected function getType(): string
    {
        return 'pie';
    }

    protected function getData(): array
    {
        return [
            'labels' => array_map(fn ($row) => $row['name'].' ('.$row['percentage'].'%)', $this->rows),
            'datasets' => [['label' => 'Arriendos', 'data' => array_column($this->rows, 'count'),
                'backgroundColor' => ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#9333ea', '#0891b2', '#ea580c', '#4f46e5', '#db2777', '#65a30d']]],
        ];
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }
}
