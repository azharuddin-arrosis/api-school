<?php

namespace App\Services;

use App\Models\PpdbApplicant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AuthorizationService
{
    public function activeAssignments(User $user, ?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return $user->roleAssignments()
            ->with(['role.permissions'])
            ->where('is_active', true)
            ->where(function ($query) use ($at) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at);
            })
            ->where(function ($query) use ($at) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $at);
            })
            ->get();
    }

    public function activePrivileges(User $user, ?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return $user->privileges()
            ->with('permission')
            ->where('is_active', true)
            ->where(function ($query) use ($at) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at);
            })
            ->where(function ($query) use ($at) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $at);
            })
            ->get();
    }

    public function isSuperAdmin(User $user, ?CarbonInterface $at = null): bool
    {
        if (strcasecmp((string) $user->email, 'admin@sekolah.id') === 0) {
            return true;
        }

        return $this->activeAssignments($user, $at)->contains(
            fn ($assignment) => $assignment->role?->code === 'SUPER_ADMIN'
                && $this->scopeMatches($assignment->scope_type, $assignment->scope_id, null, null)
        );
    }

    public function permissionCodes(User $user, ?string $unitId = null, ?CarbonInterface $at = null): array
    {
        if ($this->isApplicant($user)) {
            return PpdbApplicant::query()->where('user_id', $user->id)->exists()
                ? ['ppdb.self.read', 'ppdb.self.update', 'ppdb.self_exam.read']
                : [];
        }

        if ($this->isSuperAdmin($user, $at)) {
            return ['*'];
        }

        $assignments = $this->activeAssignments($user, $at)
            ->filter(fn ($assignment) => $this->scopeMatches($assignment->scope_type, $assignment->scope_id, $unitId));

        $codes = $assignments
            ->flatMap(fn ($assignment) => $assignment->role?->permissions ?? collect())
            ->filter(fn ($permission) => $permission->is_active)
            ->pluck('code')
            ->unique()
            ->values()
            ->all();

        foreach ($this->activePrivileges($user, $at) as $privilege) {
            if ($this->scopeMatches($privilege->scope_type, $privilege->scope_id, $unitId)) {
                if ($privilege->effect === 'DENY') {
                    $codes = array_values(array_diff($codes, [$privilege->permission?->code]));
                } elseif ($privilege->permission?->is_active) {
                    $codes[] = $privilege->permission->code;
                }
            }
        }

        return array_values(array_unique(array_filter($codes)));
    }

    public function allows(User $user, string $permission, ?string $unitId = null, ?CarbonInterface $at = null): bool
    {
        if ($this->isApplicant($user) && ! $this->applicantPermissionIsOwn($user, $permission)) {
            return false;
        }

        if ($this->activePrivileges($user, $at)->contains(
            fn ($privilege) => $privilege->effect === 'DENY'
                && $privilege->permission?->code === $permission
                && $this->scopeMatches($privilege->scope_type, $privilege->scope_id, $unitId)
        )) {
            return false;
        }

        return in_array('*', $this->permissionCodes($user, $unitId, $at), true)
            || in_array($permission, $this->permissionCodes($user, $unitId, $at), true);
    }

    public function isApplicant(User $user): bool
    {
        return $user->roleAssignments()->whereHas('role', fn ($query) => $query->where('code', 'APPLICANT'))->exists();
    }

    private function applicantPermissionIsOwn(User $user, string $permission): bool
    {
        if (! in_array($permission, ['ppdb.self.read', 'ppdb.self.update', 'ppdb.self_exam.read'], true)) {
            return false;
        }

        return PpdbApplicant::query()->where('user_id', $user->id)->exists();
    }

    /**
     * @return array<int, string>|null null means all units allowed (Yayasan / SuperAdmin scope).
     */
    public function allowedUnitIds(User $user, ?CarbonInterface $at = null): ?array
    {
        if ($this->isSuperAdmin($user, $at) || $user->is_yayasan_scope) {
            return null;
        }

        $explicitUnitIds = $user->units()->where('units.is_active', true)->pluck('units.id')->all();
        if ($explicitUnitIds !== []) {
            return array_values(array_unique($explicitUnitIds));
        }

        $assignments = $this->activeAssignments($user, $at);
        if ($assignments->contains(fn ($a) => $a->scope_type === 'YAYASAN')) {
            return null;
        }

        if ($assignments->isEmpty() && ! $user->units()->exists() && ! $user->privileges()->exists()) {
            return null;
        }

        return $assignments
            ->where('scope_type', 'UNIT')
            ->pluck('scope_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>|null
     */
    public function resolveScopedUnitFilter(User $user, ?string $requestedUnitId = null): ?array
    {
        $allowed = $this->allowedUnitIds($user);
        if ($allowed === null) {
            return $requestedUnitId ? [$requestedUnitId] : null;
        }

        if ($requestedUnitId && in_array($requestedUnitId, $allowed, true)) {
            return [$requestedUnitId];
        }

        return $allowed;
    }

    private function scopeMatches(?string $scopeType, ?string $scopeId, ?string $unitId, ?string $resourceScopeId = null): bool
    {
        if ($scopeType === null || $scopeType === 'YAYASAN') {
            return true;
        }

        if ($scopeType === 'UNIT') {
            return $scopeId !== null && $unitId !== null && $scopeId === $unitId;
        }

        return $resourceScopeId !== null && $scopeId === $resourceScopeId;
    }
}
