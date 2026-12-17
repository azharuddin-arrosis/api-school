<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\RoleMenu;
use App\Models\Unit;
use App\Models\UnitConfig;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    use ApiResponse;

    public function login(Request $request, AuthorizationService $authorization): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (User::where('email', $credentials['email'])->where('is_active', false)->exists()) {
            return $this->errorResponse('Akun sedang dikunci. Hubungi administrator.', 'ACCOUNT_LOCKED', [], 403);
        }

        if (! $token = Auth::guard('api')->attempt($credentials)) {
            return $this->errorResponse('Email atau password salah', 'UNAUTHORIZED', [], 401);
        }

        return $this->respondWithToken($token, $request, 'Login berhasil', $authorization);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->successResponse($this->schoolPayload(Auth::guard('api')->user(), $request, app(AuthorizationService::class)), 'Profil user');
    }

    public function refresh(Request $request): JsonResponse
    {
        $token = Auth::guard('api')->refresh();

        return $this->respondWithToken($token, $request, 'Token diperbarui', app(AuthorizationService::class));
    }

    public function logout(): JsonResponse
    {
        Auth::guard('api')->logout();

        return $this->successResponse(null, 'Logout berhasil');
    }

    private function respondWithToken(string $token, Request $request, string $message, AuthorizationService $authorization): JsonResponse
    {
        $payload = $this->schoolPayload(Auth::guard('api')->user(), $request, $authorization);
        $payload['access_token'] = $token;
        $payload['token_type'] = 'bearer';
        $payload['expires_in'] = Auth::guard('api')->factory()->getTTL() * 60;

        return $this->successResponse($payload, $message);
    }

    /**
     * Konteks sekolah untuk frontend: user, daftar unit aktif, unit aktif,
     * dan konfigurasi unit aktif (PRD 10: unit_configs ikut di /auth/me).
     * Unit aktif dipilih dari header X-Unit-Id bila valid, selain itu unit pertama.
     */
    private function schoolPayload($user, Request $request, AuthorizationService $authorization): array
    {
        $allUnits = Unit::with('activeAcademicYear')->where('is_active', true)->orderBy('code')->get();
        $allowedIds = $authorization->allowedUnitIds($user);
        $units = $allowedIds === null
            ? $allUnits->values()
            : $allUnits->whereIn('id', $allowedIds)->values();

        $activeUnit = $units->firstWhere('id', $request->header('X-Unit-Id')) ?? $units->first();

        $configsByUnit = UnitConfig::whereIn('unit_id', $units->pluck('id'))
            ->get()
            ->groupBy('unit_id')
            ->map(fn ($rows) => $rows->pluck('config_value', 'config_key'));

        $unitConfigs = $activeUnit
            ? ($configsByUnit[$activeUnit->id] ?? collect())
            : collect();

        $unitPayload = fn (Unit $unit) => [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'level_type' => $unit->level_type,
            'principal_name' => $unit->principal_name,
            'npsn' => $unit->npsn,
            'sk_operasional_number' => $unit->sk_operasional_number,
            'sk_operasional_date' => $unit->sk_operasional_date,
            'accreditation' => $unit->accreditation,
            'accreditation_number' => $unit->accreditation_number,
            'accreditation_year' => $unit->accreditation_year,
            'penyelenggara' => $unit->penyelenggara,
            'address' => $unit->address,
            'active_academic_year' => $unit->activeAcademicYear ? [
                'name' => $unit->activeAcademicYear->name,
                'semester' => $unit->activeAcademicYear->semester,
            ] : null,
            'configs' => $configsByUnit[$unit->id] ?? [],
        ];

        $effectivePermissions = $authorization->permissionCodes($user, $activeUnit?->id);
        $accessibleMenus = $this->accessibleMenus($user, $activeUnit?->id, $authorization, $effectivePermissions);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_code' => $authorization->activeAssignments($user)->pluck('role.code')->filter()->unique()->values()->first(),
                'role_name' => $authorization->activeAssignments($user)->pluck('role.name')->filter()->unique()->values()->first(),
                'is_superadmin' => $authorization->isSuperAdmin($user),
                'permissions' => $effectivePermissions,
            ],
            'menus' => $accessibleMenus,
            'units' => $units->map($unitPayload)->values(),
            'active_unit' => $activeUnit ? $unitPayload($activeUnit) : null,
            'unit_configs' => $unitConfigs,
        ];
    }

    /**
     * @param  array<int, string>  $effectivePermissions
     * @return array<int, array<string, mixed>>
     */
    private function accessibleMenus(User $user, ?string $unitId, AuthorizationService $authorization, array $effectivePermissions): array
    {
        $allMenus = Menu::with(['permissions:id,menu_id,code,action'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($authorization->isSuperAdmin($user)) {
            return $allMenus->map(fn (Menu $m) => [
                'id' => $m->id,
                'code' => $m->code,
                'section' => $m->section,
                'group_name' => $m->group_name,
                'label' => $m->label,
                'route' => $m->route,
                'icon' => $m->icon,
                'sort_order' => $m->sort_order,
            ])->values()->all();
        }

        $roleIds = $authorization->activeAssignments($user, null, $unitId)->pluck('role_id')->filter()->unique();
        $roleMenuIds = RoleMenu::whereIn('role_id', $roleIds)->pluck('menu_id')->all();
        $permSet = array_flip($effectivePermissions);

        return $allMenus->filter(function (Menu $menu) use ($roleMenuIds, $permSet) {
            if (in_array($menu->id, $roleMenuIds, true)) {
                return true;
            }
            foreach ($menu->permissions as $perm) {
                if (isset($permSet[$perm->code])) {
                    return true;
                }
            }

            return false;
        })->map(fn (Menu $m) => [
            'id' => $m->id,
            'code' => $m->code,
            'section' => $m->section,
            'group_name' => $m->group_name,
            'label' => $m->label,
            'route' => $m->route,
            'icon' => $m->icon,
            'sort_order' => $m->sort_order,
        ])->values()->all();
    }
}
