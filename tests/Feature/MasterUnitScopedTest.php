<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MasterUnitScopedTest extends TestCase
{
    use RefreshDatabase;

    public function test_grade_majors_and_rooms_require_and_filter_by_unit_id(): void
    {
        $this->seed([RbacSeeder::class, MenuSeeder::class]);
        $user = User::factory()->create();
        $roleId = Role::where('code', 'SUPER_ADMIN')->value('id');
        DB::table('user_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'role_id' => $roleId,
            'scope_type' => 'YAYASAN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $smp = Unit::create(['code' => 'SMP-T', 'name' => 'SMP Test', 'level_type' => 'SMP', 'is_active' => true]);
        $smk = Unit::create(['code' => 'SMK-T', 'name' => 'SMK Test', 'level_type' => 'SMK', 'is_active' => true]);

        // GradeMajor scoped to SMK
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/grade-majors', [
                'unit_id' => $smk->id,
                'grade_level' => 10,
                'grade_label' => 'Kelas X',
                'major_code' => 'RPL',
                'major_name' => 'Rekayasa Perangkat Lunak',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.unit_id', $smk->id);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/grade-majors?unit_id='.$smp->id)
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/grade-majors?unit_id='.$smk->id)
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Room scoped to SMP with building
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/rooms', [
                'unit_id' => $smp->id,
                'building' => 'Gedung B',
                'code' => 'R-7A',
                'name' => 'Ruang Kelas 7A',
                'type' => 'CLASSROOM',
                'capacity' => 32,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.building', 'Gedung B')
            ->assertJsonPath('data.unit_id', $smp->id);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/rooms?unit_id='.$smk->id)
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
