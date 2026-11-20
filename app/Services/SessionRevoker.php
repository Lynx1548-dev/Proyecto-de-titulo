<?php

namespace App\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class SessionRevoker
{
    public function revoke(Authenticatable $user): void
    {
        if (config('session.driver') !== 'database') {
            // shortcut: database sessions only, add a driver-specific revoker before changing deployment drivers.
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier())
            ->delete();
    }
}
