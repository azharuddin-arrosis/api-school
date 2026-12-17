<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'APPLICANT')->value('id');
        if (! $roleId) return;

        DB::table('ppdb_applicants')->whereNotNull('user_id')->get(['id', 'user_id'])->each(function ($applicant) use ($roleId): void {
            $exists = DB::table('user_role_assignments')
                ->where('user_id', $applicant->user_id)
                ->where('role_id', $roleId)
                ->where('scope_type', 'OWN_APPLICANT')
                ->where('scope_id', $applicant->id)
                ->whereNull('deleted_at')
                ->exists();

            if (! $exists) {
                DB::table('user_role_assignments')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $applicant->user_id,
                    'role_id' => $roleId,
                    'scope_type' => 'OWN_APPLICANT',
                    'scope_id' => $applicant->id,
                    'starts_at' => now(),
                    'is_active' => true,
                    'reason' => 'Backfill PPDB registration account',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', 'APPLICANT')->value('id');
        if ($roleId) {
            DB::table('user_role_assignments')->where('role_id', $roleId)->where('scope_type', 'OWN_APPLICANT')->delete();
        }
    }
};
