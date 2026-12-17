<?php

namespace Tests\Feature;

use App\Helpers\ConfigHelper;
use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_cannot_be_reused_in_same_academic_year_and_homeroom_limit_is_configurable(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA-V', 'name' => 'SMA Validasi', 'level_type' => 'SMA', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $room1 = Room::create(['unit_id' => $unit->id, 'code' => 'R-1', 'name' => 'Ruang 1', 'capacity' => 30]);
        $room2 = Room::create(['unit_id' => $unit->id, 'code' => 'R-2', 'name' => 'Ruang 2', 'capacity' => 30]);
        $teacher = Employee::create(['full_name' => 'Bapak Upin', 'category' => 'TEACHER']);

        // Create first classroom with room1 and teacher
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/classrooms', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'grade_level' => 10,
                'name' => 'X IPA A',
                'room_id' => $room1->id,
                'homeroom_teacher_id' => $teacher->id,
            ])
            ->assertStatus(201);

        // Reusing room1 in same academic year -> 409 ROOM_ALREADY_USED
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/classrooms', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'grade_level' => 10,
                'name' => 'X IPS A',
                'room_id' => $room1->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ROOM_ALREADY_USED');

        // Assigning same teacher with default max_homeroom_per_teacher=1 -> 409 HOMEROOM_LIMIT_EXCEEDED
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/classrooms', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'grade_level' => 10,
                'name' => 'X IPS A',
                'room_id' => $room2->id,
                'homeroom_teacher_id' => $teacher->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'HOMEROOM_LIMIT_EXCEEDED');

        // Update unit config max_homeroom_per_teacher = 2 -> now succeeds
        $this->actingAs($user, 'api')
            ->putJson("/api/v1/units/{$unit->id}/configs", [
                'configs' => [
                    ['config_key' => 'max_homeroom_per_teacher', 'config_value' => '2'],
                ],
            ])
            ->assertStatus(200);
        ConfigHelper::clearCache($unit->id);

        $this->actingAs($user, 'api')
            ->postJson('/api/v1/classrooms', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'grade_level' => 10,
                'name' => 'X IPS A',
                'room_id' => $room2->id,
                'homeroom_teacher_id' => $teacher->id,
            ])
            ->assertStatus(201);
    }
}
