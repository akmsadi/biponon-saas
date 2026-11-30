<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentOrganization
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organizations = $request->user()->activeOrganizations;
        $sessionOrganizationId = $request->session()->get('current_organization_id');

        // Prefer the session's organization while the user is still an active member, otherwise the first by name.
        $organization = $organizations->firstWhere('id', $sessionOrganizationId) ?? $organizations->first();

        if ($organization === null) {
            abort_if($request->expectsJson(), 403, 'You are not a member of any active organization.');

            // Super-admins usually belong to no organization; their home is the platform admin area.
            return $request->user()->isSuperAdmin()
                ? redirect()->route('admin.organizations.index')
                : redirect()->route('no-organization');
        }

        if ($organization->id !== $sessionOrganizationId) {
            $request->session()->put('current_organization_id', $organization->id);
        }

        $request->attributes->set('organization', $organization);

        // Without a paid month only the billing pages stay open, where an admin can pay.
        if (! $organization->hasPaidAccess() && ! $request->routeIs('billing.*')) {
            abort_if($request->expectsJson(), 402, 'This organization has no paid month left.');

            return redirect()->route('billing.show');
        }

        return $next($request);
    }
}
