<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Inertia\Middleware;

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
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email', 'email_verified_at']),
                'can' => [
                    'editShapes' => (bool) $user?->can(Permission::EditShapes),
                    'manageRooms' => (bool) $user?->can(Permission::ManageRooms),
                    'manageRules' => (bool) $user?->can(Permission::ManageRules),
                    'manageSchedules' => (bool) $user?->can(Permission::ManageSchedules),
                    'manageTravel' => (bool) $user?->can(Permission::ManageTravel),
                    'manageUsers' => (bool) $user?->can(Permission::ManageUsers),
                    'viewChangeLog' => (bool) $user?->can(Permission::ViewChangeLog),
                ],
            ],
            'menuNarrow' => $request->cookie('menu_narrow') === 'true',
        ];
    }
}
