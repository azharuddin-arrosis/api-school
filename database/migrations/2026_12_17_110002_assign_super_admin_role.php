<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $userId = DB::table('users')->where('email', 'admin@sekolah.id')->value('id');
        $roleId = DB::table('roles')->where('code', 'SUPER_ADMIN')->value('id');

        if (! $userId || ! $roleId) {
            return;
        }

        $exists = DB::table('user_role_assignments')
            ->where('user_id', $userId)
            ->where('role_id', $roleId)
            ->where('scope_type', 'YAYASAN')
            ->whereNull('deleted_at')
            ->exists();

        if (! $exists) {
            DB::table('user_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'role_id' => $roleId,
                'scope_type' => 'YAYASAN',
                'scope_id' => null,
                'starts_at' => now(),
                'ends_at' => null,
                'is_active' => true,
                'assigned_by' => $userId,
                'reason' => 'System Super Admin bootstrap',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $userId = DB::table('users')->where('email', 'admin@sekolah.id')->value('id');
        $roleId = DB::table('roles')->where('code', 'SUPER_ADMIN')->value('id');

        if ($userId && $roleId) {
            DB::table('user_role_assignments')
                ->where('user_id', $userId)
                ->where('role_id', $roleId)
                ->where('scope_type', 'YAYASAN')
                ->delete();
        }
    }
};
