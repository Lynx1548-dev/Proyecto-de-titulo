<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExpireInactiveSession
{
    public const ACTIVITY_KEY = 'auth.last_user_activity';

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $now = now()->timestamp;
            $lastActivity = $request->session()->get(self::ACTIVITY_KEY);
            $expired = $lastActivity !== null && $now - (int) $lastActivity >= (int) config('session.lifetime') * 60;

            if ($expired || Auth::viaRemember()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $loginUrl = route('filament.admin.auth.login');

                if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                    return response()->json(['message' => 'Tu sesión expiró por inactividad.', 'redirect' => $loginUrl], 401);
                }

                return redirect($loginUrl)->with('status', 'Tu sesión expiró por inactividad. Vuelve a iniciar sesión.');
            }

            // Background Livewire polls must not count as user interaction.
            if ($lastActivity === null || (! $request->hasHeader('X-Livewire') && ! $request->is('livewire*'))) {
                $request->session()->put(self::ACTIVITY_KEY, $now);
            }
        }

        return $next($request);
    }
}
