<?php

namespace App\Http\Middleware;

use App\Enums\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Restricts a route to the teams listed on its middleware declaration. */
class EnsureTeam
{
    /** Continue only when the signed-in member belongs to an allowed team. */
    public function handle(Request $request, Closure $next, string ...$teamNames): Response
    {
        // A member who was switched off while logged in is signed out.
        if ($request->user() !== null && ! $request->user()->active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $allowedTeams = array_map(fn (string $name) => Team::tryFrom($name), $teamNames);

        if (! in_array($request->user()?->team, $allowedTeams, true)) {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
