<?php

namespace App\Http\Middleware;

use App\Models\AccessRequest;
use App\Models\Organization;
use App\Models\PlatformSetting;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Fortify\Features;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'activeOrganizations' => fn () => $user?->activeOrganizations->map(fn ($org) => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'role' => $org->pivot->role,
                ]) ?? [],
                'currentOrganizationId' => fn () => $request->session()->get('current_organization_id'),
                'can' => fn () => $this->permissions($request),
            ],
            // Organization pages show and enter dates in the organization's timezone; elsewhere the browser's.
            'organizationTimezone' => fn () => $request->attributes->get('organization')?->setting('timezone'),
            // ISO 4217 code that organization pages show money in.
            'organizationCurrency' => fn () => $request->attributes->get('organization')?->setting('currency'),
            // "Visit shop" in the header: only while the shop is open, since a closed shop shows "not found".
            'organizationShopLink' => function () use ($request): ?string {
                $organization = $request->attributes->get('organization');

                return $organization?->shopIsOpen() ? $organization->shopLink() : null;
            },

            // Unanswered landing page requests, counted next to "Access requests" in a super-admin's menu.
            'newAccessRequests' => fn () => $user?->isSuperAdmin()
                ? AccessRequest::query()->where('status', 'new')->count()
                : 0,

            // Demo mode adds a "how this is built" panel to every page, for showing the app to clients.
            'demoMode' => fn () => PlatformSetting::demoMode(),

            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'canRegister' => Features::enabled(Features::registration()),
        ];
    }

    /**
     * What the user may do in the current organization, so pages can hide actions they would be refused.
     * Pages outside the `organization` middleware get no organization permissions. `administerPlatform` does not
     * depend on the organization.
     *
     * @return array{runOperations: bool, manageCatalog: bool, manageWarehouses: bool, managePurchasing: bool, manageSales: bool, viewCosts: bool, manageMembers: bool, manageSettings: bool, manageBilling: bool, administerPlatform: bool}
     */
    private function permissions(Request $request): array
    {
        $role = $request->attributes->get('organization')?->pivot?->role;

        return [
            'runOperations' => Organization::roleIncludes($role, 'member'),
            'manageCatalog' => Organization::roleIncludes($role, 'manager'),
            'manageWarehouses' => Organization::roleIncludes($role, 'manager'),
            'managePurchasing' => Organization::roleIncludes($role, 'manager'),
            'manageSales' => Organization::roleIncludes($role, 'manager'),
            'viewCosts' => Organization::roleIncludes($role, 'manager'),
            'manageMembers' => Organization::roleIncludes($role, 'admin'),
            'manageSettings' => Organization::roleIncludes($role, 'admin'),
            // Only organizations that signed themselves up pay; super-admin-created ones have no Billing page.
            'manageBilling' => Organization::roleIncludes($role, 'admin')
                && (bool) $request->attributes->get('organization')?->requires_payment,
            'administerPlatform' => $request->user()?->isSuperAdmin() ?? false,
        ];
    }
}
