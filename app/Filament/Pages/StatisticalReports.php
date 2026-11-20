<?php

namespace App\Filament\Pages;

use App\Services\MonthlyRentalReport;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

class StatisticalReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Reportes estadísticos';

    protected static ?string $title = 'Reportes estadísticos mensuales';

    protected static ?string $slug = 'reportes-estadisticos';

    protected string $view = 'filament.pages.statistical-reports';

    public string $month = '';

    #[Locked]
    public string $reportMonth = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->is_active && in_array($user->role, ['admin', 'employee'], true);
    }

    public function mount(): void
    {
        $this->month = $this->reportMonth = now(config('app.business_timezone'))->format('Y-m');
    }

    public function applyMonth(): void
    {
        $this->validate(['month' => ['required', 'date_format:Y-m']], [
            'month.required' => 'Selecciona un mes.', 'month.date_format' => 'Selecciona un mes válido.',
        ]);
        $this->reportMonth = $this->month;
    }

    public function getSubheading(): ?string
    {
        return 'Arriendos activos y finalizados agrupados por el mes de su fecha de inicio. Las reservas pendientes y los cancelados quedan fuera del conteo.';
    }

    protected function getViewData(): array
    {
        return ['report' => app(MonthlyRentalReport::class)->forMonth($this->reportMonth)];
    }
}
