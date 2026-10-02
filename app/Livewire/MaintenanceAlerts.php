<?php

namespace App\Livewire;

use App\Models\Maintenance;
use App\Services\VehicleMaintenance;
use Livewire\Component;

class MaintenanceAlerts extends Component
{
    public function render()
    {
        app(VehicleMaintenance::class)->activateDue();
        $today = now('America/Santiago');
        $alerts = Maintenance::query()->with('vehicle')->whereHas('vehicle', fn ($query) => $query->where('is_active', true))
            ->where(fn ($query) => $query->where('status', 'in_progress')
                ->orWhere(fn ($query) => $query->where('status', 'scheduled')->whereDate('due_on', '<=', $today->copy()->addDays(3)->toDateString())))
            ->orderBy('due_on')->get();

        return view('livewire.maintenance-alerts', compact('alerts'));
    }
}
