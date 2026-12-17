<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrisPositionEmployeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_position_hierarchy_auto_level_tree_and_circular_guard(): void
    {
        $user = User::factory()->create();

        $parentRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/positions', [
                'code' => 'KEPSEK',
                'name' => 'Kepala Sekolah',
                'scope' => 'UNIT',
                'category' => 'STRUCTURAL',
                'default_allowance' => 2500000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.level', 1);

        $parentId = $parentRes->json('data.id');

        $childRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/positions', [
                'code' => 'WAKASEK',
                'name' => 'Wakil Kepala Sekolah',
                'parent_id' => $parentId,
                'scope' => 'UNIT',
                'category' => 'STRUCTURAL',
                'default_allowance' => 1500000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.level', 2);

        $childId = $childRes->json('data.id');

        // Tree endpoint returns nested children
        $this->actingAs($user, 'api')
            ->getJson('/api/v1/positions/tree')
            ->assertOk()
            ->assertJsonPath('data.0.id', $parentId)
            ->assertJsonPath('data.0.children.0.id', $childId);

        // Circular hierarchy: self-parent rejected with 409
        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/positions/{$parentId}", [
                'parent_id' => $parentId,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CIRCULAR_HIERARCHY');

        // Circular hierarchy: descendant as parent rejected with 409
        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/positions/{$parentId}", [
                'parent_id' => $childId,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CIRCULAR_HIERARCHY');

        // Cannot delete parent while it has children
        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/positions/{$parentId}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'POSITION_IN_USE');

        // Delete child first, then parent
        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/positions/{$childId}")
            ->assertOk();

        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/positions/{$parentId}")
            ->assertOk();
    }

    public function test_position_cannot_be_deleted_when_assigned_to_employee(): void
    {
        $user = User::factory()->create();
        $position = Position::create([
            'code' => 'GURU-MAPEL',
            'name' => 'Guru Mata Pelajaran',
            'level' => 3,
            'scope' => 'UNIT',
            'category' => 'TEACHER',
            'default_allowance' => 500000,
        ]);

        Employee::create([
            'nip' => '199001012020011001',
            'full_name' => 'Ahmad Fauzi, S.Pd',
            'category' => 'TEACHER',
            'employment_status' => 'PERMANENT',
            'position_id' => $position->id,
        ]);

        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/positions/{$position->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'POSITION_IN_USE');
    }

    public function test_employee_crud_with_position_and_unit(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create([
            'code' => 'SMA-01',
            'name' => 'SMA Harapan Bangsa',
            'level_type' => 'SMA',
            'is_active' => true,
        ]);
        $position = Position::create([
            'code' => 'KEPSEK-SMA',
            'name' => 'Kepala Sekolah SMA',
            'level' => 1,
            'scope' => 'UNIT',
            'category' => 'STRUCTURAL',
            'default_allowance' => 3000000,
        ]);

        $createRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/employees', [
                'nip' => '198501012010011002',
                'nuptk' => '1234567890123456',
                'full_name' => 'Budi Santoso, M.Pd',
                'category' => 'TEACHER',
                'employment_status' => 'PERMANENT',
                'position_id' => $position->id,
                'unit_id' => $unit->id,
                'phone' => '081234567890',
                'email' => 'budi@sekolah.sch.id',
                'join_date' => '2020-07-01',
                'is_active' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.position.id', $position->id)
            ->assertJsonPath('data.unit.id', $unit->id);

        $employeeId = $createRes->json('data.id');

        $this->actingAs($user, 'api')
            ->getJson("/api/v1/employees?unit_id={$unit->id}&position_id={$position->id}")
            ->assertOk()
            ->assertJsonPath('data.0.id', $employeeId);

        $this->actingAs($user, 'api')
            ->getJson("/api/v1/employees/{$employeeId}")
            ->assertOk()
            ->assertJsonPath('data.email', 'budi@sekolah.sch.id')
            ->assertJsonPath('data.position.code', 'KEPSEK-SMA');

        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/employees/{$employeeId}", [
                'phone' => '089876543210',
                'employment_status' => 'CONTRACT',
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', '089876543210')
            ->assertJsonPath('data.employment_status', 'CONTRACT');

        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/employees/{$employeeId}")
            ->assertOk();

        $this->assertSoftDeleted('employees', ['id' => $employeeId]);
    }
}
