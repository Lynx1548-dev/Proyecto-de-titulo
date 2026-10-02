<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class EmployeeManagement
{
    public function unlink(User $employee): void
    {
        DB::transaction(function () use ($employee) {
            $actor = User::query()->whereKey(auth()->id())->first();
            abort_unless($actor?->isAdministrator(), 403);
            $employee = User::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            abort_unless($employee->role === 'employee', 403);
            $employee->forceFill(['is_active' => false, 'remember_token' => null])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $employee->id)->delete();
            }
        });
    }
}
