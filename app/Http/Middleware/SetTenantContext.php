<?php

namespace App\Http\Middleware;

use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();

            // Pin every authenticated user to the single company workspace
            if (!$user->current_team_id) {
                $defaultTeam = $user->allTeams()->first() ?? Team::first();
                if ($defaultTeam) {
                    $user->forceFill(['current_team_id' => $defaultTeam->id])->save();
                }
            }

            // Sync Spatie Permissions team context
            if ($user->current_team_id && function_exists('setPermissionsTeamId')) {
                setPermissionsTeamId($user->current_team_id);
            }

            // Enforce read-only access for 'viewer' role on mutating requests
            if (
                in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                && !$request->routeIs('logout', 'current-team.update')
                && method_exists($user, 'hasRole')
                && $user->hasRole('viewer')
                && !$user->hasAnyRole(['owner', 'admin', 'staff'])
            ) {
                abort(403, 'Viewer accounts have read-only access.');
            }
        }

        return $next($request);
    }
}
