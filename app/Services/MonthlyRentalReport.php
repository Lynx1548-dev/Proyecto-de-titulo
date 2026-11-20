<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MonthlyRentalReport
{
    public function forMonth(string $month): array
    {
        Validator::make(['month' => $month], ['month' => ['required', 'date_format:Y-m']], ['month.date_format' => 'Selecciona un mes válido.'])->validate();
        $start = Carbon::createFromFormat('!Y-m', $month, config('app.business_timezone'));
        $base = DB::table('rentals')->whereIn('rentals.status', ['active', 'completed'])
            ->where('rentals.start_date', '>=', $start->toDateString())
            ->where('rentals.start_date', '<', $start->copy()->addMonth()->toDateString());

        $vehicles = (clone $base)->leftJoin('vehicles', 'vehicles.id', '=', 'rentals.vehicle_id')
            ->leftJoin('vehicle_versions', 'vehicle_versions.id', '=', 'vehicles.vehicle_version_id')
            ->leftJoin('vehicle_models', 'vehicle_models.id', '=', 'vehicle_versions.vehicle_model_id')
            ->leftJoin('brands', 'brands.id', '=', 'vehicle_models.brand_id')
            ->select('rentals.vehicle_id', 'brands.name as brand', 'vehicle_models.name as model', 'vehicles.license_plate')
            ->selectRaw('COUNT(*) as rental_count')->groupBy('rentals.vehicle_id', 'brands.name', 'vehicle_models.name', 'vehicles.license_plate')
            ->orderByDesc('rental_count')->orderBy('rentals.vehicle_id')->limit(10)->get()
            ->map(fn ($row) => ['id' => $row->vehicle_id, 'label' => trim(($row->brand ?? '').' '.($row->model ?? '')).' · '.($row->license_plate ?? 'Sin patente'), 'count' => (int) $row->rental_count])->all();

        $categories = (clone $base)->leftJoin('vehicles', 'vehicles.id', '=', 'rentals.vehicle_id')
            ->leftJoin('vehicle_versions', 'vehicle_versions.id', '=', 'vehicles.vehicle_version_id')
            ->leftJoin('vehicle_models', 'vehicle_models.id', '=', 'vehicle_versions.vehicle_model_id')
            ->leftJoin('vehicle_categories', 'vehicle_categories.id', '=', 'vehicle_models.vehicle_category_id')
            ->select('vehicle_categories.id', 'vehicle_categories.name')->selectRaw('COUNT(*) as rental_count')
            ->groupBy('vehicle_categories.id', 'vehicle_categories.name')->orderByDesc('rental_count')->orderBy('vehicle_categories.id')->get();
        $total = (int) $categories->sum('rental_count');

        // Query Builder keeps historical clients in the rankings even after logical deletion.
        $clients = (clone $base)->leftJoin('customers', 'customers.id', '=', 'rentals.customer_id')
            ->select('rentals.customer_id', 'customers.first_name', 'customers.last_name', 'customers.rut')
            ->selectRaw('COUNT(*) as rental_count')->groupBy('rentals.customer_id', 'customers.first_name', 'customers.last_name', 'customers.rut')
            ->orderByDesc('rental_count')->orderBy('rentals.customer_id')->limit(10)->get()
            ->map(fn ($row) => ['id' => $row->customer_id, 'name' => trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: 'Sin cliente', 'rut' => $row->rut ?? 'Sin RUT', 'count' => (int) $row->rental_count])->all();

        return [
            'month' => $month, 'month_label' => ucfirst($start->locale('es')->translatedFormat('F Y')), 'total' => $total,
            'vehicles' => $vehicles, 'clients' => $clients,
            'categories' => $categories->map(fn ($row) => ['name' => $row->name ?? 'Sin categoría', 'count' => (int) $row->rental_count, 'percentage' => $total ? round($row->rental_count * 100 / $total, 1) : 0])->all(),
        ];
    }
}
