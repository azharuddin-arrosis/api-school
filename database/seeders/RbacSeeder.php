<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $roles = [
            ['code' => 'SUPER_ADMIN', 'name' => 'Super Admin', 'scope_mode' => 'YAYASAN', 'is_system' => true],
            ['code' => 'ADMIN_YAYASAN', 'name' => 'Admin Yayasan', 'scope_mode' => 'YAYASAN', 'is_system' => true],
            ['code' => 'ADMIN_UNIT', 'name' => 'Admin Unit', 'scope_mode' => 'UNIT', 'is_system' => true],
            ['code' => 'KEPALA_SEKOLAH', 'name' => 'Kepala Sekolah', 'scope_mode' => 'UNIT', 'is_system' => true],
            ['code' => 'GURU', 'name' => 'Guru', 'scope_mode' => 'ASSIGNED_CLASSROOM', 'is_system' => true],
            ['code' => 'WALI_KELAS', 'name' => 'Wali Kelas', 'scope_mode' => 'ASSIGNED_CLASSROOM', 'is_system' => true],
            ['code' => 'STAFF_TU', 'name' => 'Staff Tata Usaha', 'scope_mode' => 'UNIT', 'is_system' => true],
            ['code' => 'BENDAHARA_UNIT', 'name' => 'Bendahara Unit', 'scope_mode' => 'UNIT', 'is_system' => true],
            ['code' => 'HRD', 'name' => 'HRD', 'scope_mode' => 'YAYASAN', 'is_system' => true],
            ['code' => 'APPLICANT', 'name' => 'Peserta PPDB', 'scope_mode' => 'OWN_APPLICANT', 'is_system' => true],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->updateOrInsert(
                ['code' => $role['code']],
                array_merge($role, ['id' => DB::table('roles')->where('code', $role['code'])->value('id') ?: (string) Str::uuid(), 'is_active' => true, 'updated_at' => $now, 'created_at' => $now])
            );
        }

        $permissions = [];
        foreach ([
            'users', 'roles', 'permissions', 'units', 'ppdb.applicants', 'students', 'attendance',
            'grades', 'reports', 'finance.invoices', 'finance.payments', 'employees', 'audit.logs',
        ] as $module) {
            foreach (['read', 'create', 'update', 'delete', 'approve'] as $action) {
                $code = $module.'.'.$action;
                $permissions[] = ['code' => $code, 'module' => $module, 'name' => ucwords(str_replace('.', ' ', $module)).' '.ucfirst($action), 'action' => strtoupper($action), 'scope_mode' => in_array($module, ['roles', 'permissions', 'audit.logs'], true) ? 'YAYASAN' : 'UNIT'];
            }
        }

        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['code' => $permission['code']],
                array_merge($permission, ['id' => DB::table('permissions')->where('code', $permission['code'])->value('id') ?: (string) Str::uuid(), 'is_active' => true, 'updated_at' => $now, 'created_at' => $now])
            );
        }

        $superAdmin = DB::table('roles')->where('code', 'SUPER_ADMIN')->value('id');
        $permissionIds = DB::table('permissions')->pluck('id');
        foreach ($permissionIds as $permissionId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $superAdmin, 'permission_id' => $permissionId],
                ['id' => (string) Str::uuid(), 'updated_at' => $now, 'created_at' => $now]
            );
        }
    }
}
