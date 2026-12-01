<?php

namespace App\Http\Middleware;

use App\Enums\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Keeps the Corporate workspace limited to Corporate and Coordinator members.
class EnsureCorporateTeam
{
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->user()?->team;

        if (! in_array($team, [Team::Corporate, Team::Coordinator], true)) {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
