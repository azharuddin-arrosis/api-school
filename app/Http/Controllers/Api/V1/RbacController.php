<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleMenu;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPrivilege;
use App\Models\UserRoleAssignment;
use App\Models\UserUnit;
use App\Services\AuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RbacController extends Controller
{
    use ApiResponse;

    private const SCOPE_TYPES = ['YAYASAN', 'UNIT', 'ACADEMIC_YEAR', 'CLASSROOM', 'SUBJECT'];

    public function roles(Request $request): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }

        $query = Role::withCount(['permissions', 'menus', 'assignments as users_count'])
            ->with(['permissions:id,code,module,name,action,scope_mode,menu_id', 'menus:id,code,section,label,route', 'unit:id,code,name,level_type']);

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($request->string('scope')->toString() === 'YAYASAN') {
            $query->whereNull('unit_id');
        } elseif ($request->filled('unit_ids')) {
            $rawUnitIds = $request->input('unit_ids');
            $unitIds = is_array($rawUnitIds)
                ? $rawUnitIds
                : array_filter(array_map('trim', explode(',', (string) $rawUnitIds)));

            if ($unitIds !== []) {
                $query->whereIn('unit_id', $unitIds);
            }
        }

        $roles = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name', 'description'],
            ['code', 'name', 'scope_mode', 'unit_id', 'is_system', 'is_active']
        );

        return $this->paginatedResponse($roles, 'Daftar role');
    }

    public function storeRole(Request $request): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:80', 'regex:/^[A-Z0-9_]+$/', 'unique:roles,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'scope_mode' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['uuid', 'distinct', 'exists:permissions,id'],
            'menu_ids' => ['sometimes', 'array'],
            'menu_ids.*' => ['uuid', 'distinct', 'exists:menus,id'],
        ]);

        if (empty($data['scope_mode'])) {
            $data['scope_mode'] = ! empty($data['unit_id']) ? 'UNIT' : 'YAYASAN';
        }

        if (empty($data['code'])) {
            $baseCode = Str::upper(Str::slug($data['name'], '_'));
            $baseCode = $baseCode !== '' ? substr($baseCode, 0, 70) : 'ROLE';
            $candidate = $baseCode;
            $suffix = 1;
            while (Role::withTrashed()->where('code', $candidate)->exists()) {
                $candidate = $baseCode.'_'.$suffix;
                $suffix++;
            }
            $data['code'] = $candidate;
        }

        $permissionIds = $data['permission_ids'] ?? [];
        $menuIds = $data['menu_ids'] ?? [];
        unset($data['permission_ids'], $data['menu_ids']);
        $role = DB::transaction(function () use ($data, $permissionIds, $menuIds) {
            $role = Role::create($data);
            $this->syncRolePermissions($role, $permissionIds);
            $this->syncRoleMenus($role, $menuIds);

            return $role->load(['permissions', 'menus', 'unit']);
        });

        return $this->successResponse($role, 'Role berhasil dibuat', 201);
    }

    public function showRole(string $id): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }

        return $this->successResponse(Role::with(['permissions', 'menus', 'unit'])->findOrFail($id), 'Detail role');
    }

    public function updateRole(Request $request, string $id): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }
        $role = Role::findOrFail($id);
        if ($role->is_system && $request->hasAny(['code', 'is_system'])) {
            return $this->errorResponse('Role sistem tidak dapat mengubah identitasnya.', 'SYSTEM_ROLE_LOCKED', [], 409);
        }

        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:80', 'regex:/^[A-Z0-9_]+$/', Rule::unique('roles', 'code')->ignore($role->id)],
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'scope_mode' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['uuid', 'distinct', 'exists:permissions,id'],
            'menu_ids' => ['sometimes', 'array'],
            'menu_ids.*' => ['uuid', 'distinct', 'exists:menus,id'],
        ]);

        if (array_key_exists('unit_id', $data) && empty($data['scope_mode'])) {
            $data['scope_mode'] = ! empty($data['unit_id']) ? 'UNIT' : 'YAYASAN';
        }

        $permissionIds = $data['permission_ids'] ?? null;
        $menuIds = $data['menu_ids'] ?? null;
        unset($data['permission_ids'], $data['menu_ids']);
        DB::transaction(function () use ($role, $data, $permissionIds, $menuIds) {
            $role->update($data);
            if ($permissionIds !== null) {
                $this->syncRolePermissions($role, $permissionIds);
            }
            if ($menuIds !== null) {
                $this->syncRoleMenus($role, $menuIds);
            }
        });

        return $this->successResponse($role->fresh(['permissions', 'menus', 'unit']), 'Role berhasil diperbarui');
    }

    public function destroyRole(string $id): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }
        $role = Role::findOrFail($id);
        if ($role->is_system) {
            return $this->errorResponse('Role sistem tidak dapat dihapus.', 'SYSTEM_ROLE_LOCKED', [], 409);
        }
        if ($role->assignments()->exists()) {
            return $this->errorResponse('Role masih digunakan oleh assignment user.', 'ROLE_IN_USE', [], 409);
        }
        $role->delete();

        return $this->successResponse(null, 'Role berhasil dihapus');
    }

    public function permissions(Request $request): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }
        $permissions = $this->applyTableQuery(Permission::query(), $request, ['code', 'module', 'name', 'action', 'description'], ['module', 'action', 'scope_mode', 'is_active']);

        return $this->paginatedResponse($permissions, 'Daftar permission');
    }

    public function menus(): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }

        $menus = Menu::with(['permissions' => fn ($q) => $q->where('is_active', true)->orderBy('action')])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return $this->successResponse($menus, 'Daftar menu sistem beserta URL web, API endpoints, dan permissions');
    }

    public function matrix(Request $request): JsonResponse
    {
        if ($response = $this->requireGlobalManager()) {
            return $response;
        }
        $roles = Role::with('permissions')->where('is_active', true)->orderBy('name')->get();
        $permissions = Permission::where('is_active', true)->orderBy('module')->orderBy('action')->get();

        return $this->successResponse([
            'roles' => $roles,
            'permissions' => $permissions,
            'matrix' => $roles->mapWithKeys(fn (Role $role) => [$role->id => $role->permissions->pluck('id')->values()]),
        ], 'Matrix role dan permission');
    }

    public function users(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $userQuery = User::with(['units:id,code,name,level_type', 'roleAssignments.role', 'roleAssignments.unit', 'privileges.permission']);
        if ($this->isUnitAdmin()) {
            $userQuery->whereHas('roleAssignments', function ($query) {
                $query->where('scope_type', 'UNIT')
                    ->where('scope_id', $this->activeUnitId())
                    ->where('is_active', true);
            });
        }
        $users = $this->applyTableQuery(
            $userQuery,
            $request,
            ['name', 'email'],
            ['email']
        );

        return $this->paginatedResponse($users, 'Daftar user');
    }

    public function storeUser(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['sometimes', 'boolean'],
            'is_yayasan_scope' => ['sometimes', 'boolean'],
            'unit_ids' => ['sometimes', 'array'],
            'unit_ids.*' => ['uuid', 'distinct', 'exists:units,id'],
            'role_assignments' => ['sometimes', 'array'],
            'role_assignments.*.role_id' => ['required_with:role_assignments', 'uuid', 'exists:roles,id'],
            'role_assignments.*.assignment_type' => ['sometimes', Rule::in(['MAIN', 'SECONDARY'])],
            'role_assignments.*.scope_type' => ['sometimes', Rule::in(self::SCOPE_TYPES)],
            'role_assignments.*.scope_id' => ['nullable', 'uuid'],
            'role_assignments.*.starts_at' => ['nullable', 'date'],
            'role_assignments.*.ends_at' => ['nullable', 'date'],
            'role_assignments.*.reason' => ['nullable', 'string'],
            'privileges' => ['sometimes', 'array'],
            'privileges.*.permission_id' => ['required_with:privileges', 'uuid', 'exists:permissions,id'],
            'privileges.*.effect' => ['required_with:privileges', Rule::in(['ALLOW', 'DENY'])],
            'privileges.*.scope_type' => ['sometimes', Rule::in(self::SCOPE_TYPES)],
            'privileges.*.scope_id' => ['nullable', 'uuid'],
            'privileges.*.starts_at' => ['nullable', 'date'],
            'privileges.*.ends_at' => ['nullable', 'date'],
            'privileges.*.reason' => ['nullable', 'string'],
        ]);

        $assignments = $data['role_assignments'] ?? null;
        $privileges = $data['privileges'] ?? null;
        $unitIds = $data['unit_ids'] ?? null;
        unset($data['role_assignments'], $data['privileges'], $data['unit_ids']);
        $data['password'] = $data['password'] ?? Str::random(16);

        $user = DB::transaction(function () use ($data, $assignments, $privileges, $unitIds) {
            $user = User::create($data);
            $this->syncUserUnits($user, $unitIds);
            $this->syncUserAccess($user, $assignments, $privileges);

            return $user;
        });

        return $this->successResponse(
            $user->load(['units:id,code,name,level_type', 'roleAssignments.role', 'roleAssignments.unit', 'privileges.permission']),
            'User berhasil dibuat',
            201
        );
    }

    public function showUser(string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }

        return $this->successResponse(User::with(['units:id,code,name,level_type', 'roleAssignments.role', 'roleAssignments.unit', 'privileges.permission'])->findOrFail($id), 'Detail user');
    }

    public function updateUser(Request $request, string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $user = User::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'is_active' => ['sometimes', 'boolean'],
            'is_yayasan_scope' => ['sometimes', 'boolean'],
            'unit_ids' => ['sometimes', 'array'],
            'unit_ids.*' => ['uuid', 'distinct', 'exists:units,id'],
            'role_assignments' => ['sometimes', 'array'],
            'role_assignments.*.role_id' => ['required_with:role_assignments', 'uuid', 'exists:roles,id'],
            'role_assignments.*.assignment_type' => ['sometimes', Rule::in(['MAIN', 'SECONDARY'])],
            'role_assignments.*.scope_type' => ['sometimes', Rule::in(self::SCOPE_TYPES)],
            'role_assignments.*.scope_id' => ['nullable', 'uuid'],
            'role_assignments.*.starts_at' => ['nullable', 'date'],
            'role_assignments.*.ends_at' => ['nullable', 'date'],
            'role_assignments.*.reason' => ['nullable', 'string'],
            'privileges' => ['sometimes', 'array'],
            'privileges.*.permission_id' => ['required_with:privileges', 'uuid', 'exists:permissions,id'],
            'privileges.*.effect' => ['required_with:privileges', Rule::in(['ALLOW', 'DENY'])],
            'privileges.*.scope_type' => ['sometimes', Rule::in(self::SCOPE_TYPES)],
            'privileges.*.scope_id' => ['nullable', 'uuid'],
            'privileges.*.starts_at' => ['nullable', 'date'],
            'privileges.*.ends_at' => ['nullable', 'date'],
            'privileges.*.reason' => ['nullable', 'string'],
        ]);

        $assignments = $data['role_assignments'] ?? null;
        $privileges = $data['privileges'] ?? null;
        $unitIds = $data['unit_ids'] ?? null;
        unset($data['role_assignments'], $data['privileges'], $data['unit_ids']);

        DB::transaction(function () use ($user, $data, $assignments, $privileges, $unitIds) {
            $user->update($data);
            $this->syncUserUnits($user, $unitIds);
            $this->syncUserAccess($user, $assignments, $privileges);
        });

        return $this->successResponse(
            $user->fresh(['units:id,code,name,level_type', 'roleAssignments.role', 'roleAssignments.unit', 'privileges.permission']),
            'User berhasil diperbarui'
        );
    }

    public function resetUserPassword(string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $user = User::findOrFail($id);
        $temporaryPassword = Str::random(16);
        $user->update(['password' => Hash::make($temporaryPassword)]);

        return $this->successResponse(['temporary_password' => $temporaryPassword], 'Password sementara berhasil dibuat. Sampaikan melalui kanal aman.');
    }

    public function assignments(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $query = UserRoleAssignment::with(['user:id,name,email', 'role:id,code,name,scope_mode', 'unit:id,name,level_type,code', 'assignedBy:id,name']);
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->query('user_id'));
        }
        if ($request->filled('role_id')) {
            $query->where('role_id', $request->query('role_id'));
        }
        if ($request->filled('scope_type')) {
            $query->where('scope_type', $request->query('scope_type'));
        }
        if ($this->isUnitAdmin()) {
            $query->where('scope_type', 'UNIT')->where('scope_id', $this->activeUnitId());
        }

        return $this->paginatedResponse($this->applyTableQuery($query, $request, [], ['is_active']), 'Daftar assignment role');
    }

    public function storeAssignment(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $data = $this->validatedAssignment($request);
        if ($response = $this->ensureWritableScope($data['scope_type'], $data['scope_id'] ?? null)) {
            return $response;
        }
        $data['assigned_by'] = Auth::guard('api')->id();
        $assignment = UserRoleAssignment::create($data)->load(['user', 'role', 'assignedBy']);

        return $this->successResponse($assignment, 'Assignment berhasil dibuat', 201);
    }

    public function updateAssignment(Request $request, string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $assignment = UserRoleAssignment::findOrFail($id);
        $data = $this->validatedAssignment($request, true);
        $scopeType = $data['scope_type'] ?? $assignment->scope_type;
        $scopeId = array_key_exists('scope_id', $data) ? $data['scope_id'] : $assignment->scope_id;
        if ($response = $this->ensureWritableScope($scopeType, $scopeId)) {
            return $response;
        }
        $assignment->update($data);

        return $this->successResponse($assignment->fresh(['user', 'role', 'assignedBy']), 'Assignment berhasil diperbarui');
    }

    public function destroyAssignment(string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $assignment = UserRoleAssignment::findOrFail($id);
        if ($response = $this->ensureWritableScope($assignment->scope_type, $assignment->scope_id)) {
            return $response;
        }
        $assignment->delete();

        return $this->successResponse(null, 'Assignment berhasil dihapus');
    }

    public function privileges(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $query = UserPrivilege::with(['user:id,name,email', 'permission:id,code,module,name,action', 'assignedBy:id,name']);
        foreach (['user_id', 'permission_id', 'effect', 'scope_type', 'scope_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->query($field));
            }
        }
        if ($this->isUnitAdmin()) {
            $query->where('scope_type', 'UNIT')->where('scope_id', $this->activeUnitId());
        }

        return $this->paginatedResponse($this->applyTableQuery($query, $request, [], ['effect', 'scope_type', 'scope_id', 'is_active']), 'Daftar direct privilege');
    }

    public function storePrivilege(Request $request): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $data = $this->validatedPrivilege($request);
        if ($response = $this->ensureWritableScope($data['scope_type'], $data['scope_id'] ?? null)) {
            return $response;
        }
        $data['assigned_by'] = Auth::guard('api')->id();
        $privilege = UserPrivilege::create($data)->load(['user', 'permission', 'assignedBy']);

        return $this->successResponse($privilege, 'Direct privilege berhasil dibuat', 201);
    }

    public function updatePrivilege(Request $request, string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $privilege = UserPrivilege::findOrFail($id);
        $data = $this->validatedPrivilege($request, true);
        $scopeType = $data['scope_type'] ?? $privilege->scope_type;
        $scopeId = array_key_exists('scope_id', $data) ? $data['scope_id'] : $privilege->scope_id;
        if ($response = $this->ensureWritableScope($scopeType, $scopeId)) {
            return $response;
        }
        $privilege->update($data);

        return $this->successResponse($privilege->fresh(['user', 'permission', 'assignedBy']), 'Direct privilege berhasil diperbarui');
    }

    public function destroyPrivilege(string $id): JsonResponse
    {
        if ($response = $this->requireManager()) {
            return $response;
        }
        $privilege = UserPrivilege::findOrFail($id);
        if ($response = $this->ensureWritableScope($privilege->scope_type, $privilege->scope_id)) {
            return $response;
        }
        $privilege->delete();

        return $this->successResponse(null, 'Direct privilege berhasil dihapus');
    }

    private function validatedAssignment(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'user_id' => [$required, 'uuid', 'exists:users,id'],
            'role_id' => [$required, 'uuid', 'exists:roles,id'],
            'scope_type' => [$required, Rule::in(self::SCOPE_TYPES)],
            'scope_id' => ['nullable', 'uuid'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string'],
        ]);
    }

    private function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $permissionIds = array_values(array_unique($permissionIds));
        RolePermission::where('role_id', $role->id)
            ->whereNotIn('permission_id', $permissionIds ?: ['__none__'])
            ->delete();

        foreach ($permissionIds as $permissionId) {
            $pivot = RolePermission::withTrashed()->firstOrNew([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
            ]);
            if ($pivot->trashed()) {
                $pivot->restore();
            }
            if (! $pivot->exists) {
                $pivot->save();
            }
        }
    }

    private function syncRoleMenus(Role $role, array $menuIds): void
    {
        $menuIds = array_values(array_unique($menuIds));
        RoleMenu::where('role_id', $role->id)
            ->whereNotIn('menu_id', $menuIds ?: ['__none__'])
            ->delete();

        foreach ($menuIds as $menuId) {
            $pivot = RoleMenu::withTrashed()->firstOrNew([
                'role_id' => $role->id,
                'menu_id' => $menuId,
            ]);
            if ($pivot->trashed()) {
                $pivot->restore();
            }
            if (! $pivot->exists) {
                $pivot->save();
            }
        }
    }

    private function validatedPrivilege(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'user_id' => [$required, 'uuid', 'exists:users,id'],
            'permission_id' => [$required, 'uuid', 'exists:permissions,id'],
            'effect' => [$required, Rule::in(['ALLOW', 'DENY'])],
            'scope_type' => [$required, Rule::in(self::SCOPE_TYPES)],
            'scope_id' => ['nullable', 'uuid'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string'],
        ]);
    }

    private function requireManager(): ?JsonResponse
    {
        $user = Auth::guard('api')->user();
        if (! $user) {
            return $this->errorResponse('Belum login.', 'UNAUTHORIZED', [], 401);
        }
        if (app(AuthorizationService::class)->isSuperAdmin($user)) {
            return null;
        }
        if (! $user->roleAssignments()->whereHas('role', fn ($q) => $q->whereIn('code', ['SUPER_ADMIN', 'ADMIN_YAYASAN', 'ADMIN_UNIT']))->where('is_active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->exists()) {
            return $this->errorResponse('Anda tidak memiliki hak mengelola RBAC.', 'FORBIDDEN', [], 403);
        }

        return null;
    }

    private function requireGlobalManager(): ?JsonResponse
    {
        $user = Auth::guard('api')->user();
        if (! $user) {
            return $this->errorResponse('Belum login.', 'UNAUTHORIZED', [], 401);
        }
        if (app(AuthorizationService::class)->isSuperAdmin($user)) {
            return null;
        }
        $allowed = $user->roleAssignments()
            ->whereHas('role', fn ($q) => $q->whereIn('code', ['SUPER_ADMIN', 'ADMIN_YAYASAN']))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->exists();

        return $allowed ? null : $this->errorResponse('Hanya SUPER_ADMIN atau ADMIN_YAYASAN yang dapat mengelola role dan permission.', 'FORBIDDEN', [], 403);
    }

    private function isUnitAdmin(): bool
    {
        return Auth::guard('api')->user()?->roleAssignments()
            ->whereHas('role', fn ($q) => $q->where('code', 'ADMIN_UNIT'))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->exists() ?? false;
    }

    private function activeUnitId(): ?string
    {
        return request()->header('X-Unit-Id');
    }

    private function ensureWritableScope(string $scopeType, ?string $scopeId): ?JsonResponse
    {
        if (! $this->isUnitAdmin()) {
            return null;
        }
        if ($scopeType !== 'UNIT' || ! $scopeId || $scopeId !== $this->activeUnitId()) {
            return $this->errorResponse('ADMIN_UNIT hanya dapat mengelola scope unit yang sedang aktif.', 'FORBIDDEN', [], 403);
        }
        $allowed = Auth::guard('api')->user()->roleAssignments()
            ->where('scope_type', 'UNIT')->where('scope_id', $scopeId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->exists();

        return $allowed ? null : $this->errorResponse('Unit tidak termasuk dalam assignment Anda.', 'FORBIDDEN', [], 403);
    }

    /**
     * @param  array<int, string>|null  $unitIds
     */
    private function syncUserUnits(User $user, ?array $unitIds): void
    {
        if ($unitIds === null) {
            return;
        }

        $unitIds = array_values(array_unique($unitIds));
        UserUnit::where('user_id', $user->id)
            ->whereNotIn('unit_id', $unitIds ?: ['__none__'])
            ->delete();

        foreach ($unitIds as $unitId) {
            $pivot = UserUnit::withTrashed()->firstOrNew([
                'user_id' => $user->id,
                'unit_id' => $unitId,
            ]);
            if ($pivot->trashed()) {
                $pivot->restore();
            }
            if (! $pivot->exists) {
                $pivot->save();
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $assignments
     * @param  array<int, array<string, mixed>>|null  $privileges
     */
    private function syncUserAccess(User $user, ?array $assignments, ?array $privileges): void
    {
        $actorId = Auth::guard('api')->id();

        if ($assignments !== null) {
            UserRoleAssignment::where('user_id', $user->id)->delete();
            foreach ($assignments as $item) {
                $scopeId = ! empty($item['scope_id']) ? (string) $item['scope_id'] : null;
                $scopeType = ! empty($item['scope_type']) ? (string) $item['scope_type'] : ($scopeId ? 'UNIT' : 'YAYASAN');
                $assignmentType = strtoupper((string) ($item['assignment_type'] ?? 'MAIN'));
                $isMain = $assignmentType === 'MAIN';
                UserRoleAssignment::create([
                    'user_id' => $user->id,
                    'role_id' => $item['role_id'],
                    'assignment_type' => $isMain ? 'MAIN' : 'SECONDARY',
                    'scope_type' => $scopeType,
                    'scope_id' => $scopeId,
                    'starts_at' => $isMain ? null : ($item['starts_at'] ?? null),
                    'ends_at' => $isMain ? null : ($item['ends_at'] ?? null),
                    'is_active' => true,
                    'assigned_by' => $actorId,
                    'reason' => $item['reason'] ?? null,
                ]);
            }
        }

        if ($privileges !== null) {
            UserPrivilege::where('user_id', $user->id)->delete();
            foreach ($privileges as $item) {
                $scopeId = ! empty($item['scope_id']) ? (string) $item['scope_id'] : null;
                $scopeType = ! empty($item['scope_type']) ? (string) $item['scope_type'] : ($scopeId ? 'UNIT' : 'YAYASAN');
                UserPrivilege::create([
                    'user_id' => $user->id,
                    'permission_id' => $item['permission_id'],
                    'effect' => $item['effect'],
                    'scope_type' => $scopeType,
                    'scope_id' => $scopeId,
                    'starts_at' => $item['starts_at'] ?? null,
                    'ends_at' => $item['ends_at'] ?? null,
                    'is_active' => true,
                    'assigned_by' => $actorId,
                    'reason' => $item['reason'] ?? null,
                ]);
            }
        }
    }
}
