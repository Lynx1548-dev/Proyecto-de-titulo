<?php

namespace App\Http\Middleware;

use App\Services\VehicleMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ActivateDueMaintenances
{
    public function handle(Request $request, Closure $next): Response
    {
        app(VehicleMaintenance::class)->activateDue();

        return $next($request);
    }
}
