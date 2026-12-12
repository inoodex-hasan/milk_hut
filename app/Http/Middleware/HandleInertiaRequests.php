<?php

namespace App\Http\Middleware;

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

        if ($user) {
            $user->loadMissing([
                'currentTeam',
            ]);
        }

        $roles = [];
        $permissions = [];
        if ($user && $user->currentTeam) {
            $cacheKey = "user_auth_rp_{$user->id}_{$user->current_team_id}";
            $cached = \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($user) {
                return [
                    'roles' => $user->roles()->pluck('name')->toArray(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->toArray(),
                ];
            });
            $roles = $cached['roles'] ?? [];
            $permissions = $cached['permissions'] ?? [];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'current_team_id' => $user->current_team_id,
                ] : null,
                'team' => ($user && $user->currentTeam) ? [
                    'id' => $user->currentTeam->id,
                    'name' => $user->currentTeam->name,
                    'status' => $user->currentTeam->status ?? 'active',
                    'currency_symbol' => $user->currentTeam->currency_symbol ?? '৳',
                    'currency_code' => $user->currentTeam->currency_code ?? 'BDT',
                    'company_phone' => $user->currentTeam->company_phone,
                    'company_email' => $user->currentTeam->company_email,
                    'company_address' => $user->currentTeam->company_address,
                    'logo_path' => $user->currentTeam->logo_path,
                ] : null,
                'roles' => $roles,
                'permissions' => $permissions,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'site' => function () {
                return \Illuminate\Support\Facades\Cache::remember('site_settings_shared_payload', 3600, function () {
                    $raw = [];
                    try {
                        $raw = \App\Models\SiteSetting::getAll();
                    } catch (\Throwable $e) {
                    }

                    $logoPath = $raw['logo_path'] ?? null;
                    $faviconPath = $raw['favicon_path'] ?? null;

                    return [
                        'logo_url' => $logoPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath)
                            ? asset(\Illuminate\Support\Facades\Storage::url($logoPath)) : null,
                        'favicon_url' => $faviconPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($faviconPath)
                            ? asset(\Illuminate\Support\Facades\Storage::url($faviconPath)) : null,
                        'brand_name' => $raw['brand_name'] ?? 'InoManage',
                        'brand_tagline' => $raw['brand_tagline'] ?? 'Inventory & ERP',
                        'site_title' => $raw['site_title'] ?? 'InoManage Cloud Inventory Management Software',
                        'maintenance_mode' => (bool) ($raw['maintenance_mode'] ?? false),
                    ];
                });
            },
            'ziggy' => fn () => [
                ...\Illuminate\Support\Facades\Cache::remember('ziggy_routes_v2', 3600, fn () => (new \Tighten\Ziggy\Ziggy)->toArray()),
                'location' => $request->url(),
            ],
        ];
    }
}
