<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves {workspace} and requires an active membership; anything else looks like "not found" (FR-011).
 */
class EnsureWorkspaceMember
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $parameter = $request->route('workspace');
        $workspace = $parameter instanceof Workspace
            ? $parameter
            : Workspace::query()->where('ulid', (string) $parameter)->first();

        $user = $request->user();

        abort_if($workspace === null || $user === null, 404);

        $membership = $user->activeMembershipIn($workspace);

        abort_if($membership === null, 404);

        $request->route()?->setParameter('workspace', $workspace);
        app(CurrentWorkspace::class)->set($workspace, $membership->load('denials'));
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            if ($request->is('api/*') && ! $request->isMethodSafe() && $workspace->isArchived()) {
                return response()->json(['message' => __('transactions.errors.workspace_archived'), 'code' => 'workspace_archived'], 403);
            }

            return $next($request);
        } finally {
            setPermissionsTeamId(null);
        }
    }
}
