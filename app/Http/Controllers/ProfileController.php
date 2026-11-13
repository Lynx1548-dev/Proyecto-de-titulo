<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\CustomerObservation;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->safe()->only(['name', 'email']));

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user): void {
            User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->orderBy('id')
                ->lock('for no key update')
                ->get();

            $user = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($user->isAdministrator() && User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->doesntExist()) {
                throw ValidationException::withMessages([
                    'password' => 'No puedes eliminar tu cuenta porque eres el último administrador activo',
                ]);
            }

            if (
                Rental::query()->where('created_by_user_id', $user->id)->exists()
                || Maintenance::query()->where('user_id', $user->id)->exists()
                || DB::table('rental_charges')->where('user_id', $user->id)->exists()
                || CustomerObservation::query()->where('user_id', $user->id)->exists()
                || ReservationRequest::query()->where('resolved_by_user_id', $user->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'password' => 'No puedes eliminar tu cuenta mientras tenga registros asociados.',
                ]);
            }

            Auth::logout();
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
