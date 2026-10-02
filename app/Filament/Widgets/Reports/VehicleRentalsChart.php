<?php

namespace App\Filament\Widgets\Reports;

use App\Filament\Pages\StatisticalReports;
use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Locked;

class VehicleRentalsChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Vehículos más arrendados';

    protected ?string $description = 'Los diez vehículos con más arriendos en el mes seleccionado.';

    protected ?string $maxHeight = '420px';

    protected ?array $options = ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];

    #[Locked]
    public array $rows = [];

    public static function canView(): bool
    {
        return StatisticalReports::canAccess();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return ['labels' => array_column($this->rows, 'label'), 'datasets' => [['label' => 'Arriendos', 'data' => array_column($this->rows, 'count'), 'backgroundColor' => '#2563eb', 'borderRadius' => 6]]];
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }
}
