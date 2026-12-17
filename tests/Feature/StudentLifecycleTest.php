<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_prospective_student_and_status_transition_closes_active_classroom(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP-LC', 'name' => 'SMP Lifecycle', 'level_type' => 'SMP', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $classroom = Classroom::create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'grade_level' => 7, 'name' => '7A']);

        // Prospective student without NIS
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/students', [
                'unit_id' => $unit->id,
                'full_name' => 'Calon Siswa Inden',
                'status' => 'PROSPECTIVE',
                'entry_type' => 'PPDB_INDEN',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'PROSPECTIVE')
            ->assertJsonPath('data.nis', null);

        // Active student with classroom placement
        $student = Student::create([
            'unit_id' => $unit->id,
            'nis' => '20260001',
            'full_name' => 'Siswa Pindah',
            'status' => 'ACTIVE',
            'entry_type' => 'PPDB_REGULAR',
        ]);
        ClassroomStudent::create([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'status' => 'ACTIVE',
        ]);

        // Assigning classroom from different unit returns 409 UNIT_MISMATCH
        $otherUnit = Unit::create(['code' => 'SD-LC', 'name' => 'SD Lain', 'level_type' => 'SD', 'is_active' => true]);
        $otherYear = AcademicYear::create(['unit_id' => $otherUnit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $otherClass = Classroom::create(['unit_id' => $otherUnit->id, 'academic_year_id' => $otherYear->id, 'grade_level' => 1, 'name' => '1A']);

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/students/{$student->id}/classroom", [
                'classroom_id' => $otherClass->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'UNIT_MISMATCH');

        // Change status to TRANSFERRED_OUT -> closes active classroom placement
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/students/{$student->id}/status", [
                'status' => 'TRANSFERRED_OUT',
                'status_reason' => 'Pindah ke luar kota',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'TRANSFERRED_OUT');

        $this->assertDatabaseHas('classroom_students', [
            'student_id' => $student->id,
            'status' => 'TRANSFERRED',
        ]);

        // Summary endpoint returns accurate counts
        $this->actingAs($user, 'api')
            ->getJson('/api/v1/students/summary')
            ->assertStatus(200)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.prospective', 1)
            ->assertJsonPath('data.transferred_out', 1);
    }
}
