<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentLeave;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentLeaveAndBulkPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_permit_leave_creates_attendance_rows_and_keeps_student_active(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP-LV', 'name' => 'SMP Leave', 'level_type' => 'SMP', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $classroom = Classroom::create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'grade_level' => 7, 'name' => '7A']);
        $student = Student::create([
            'unit_id' => $unit->id,
            'nis' => '20260101',
            'full_name' => 'Siswa Izin',
            'status' => 'ACTIVE',
            'entry_type' => 'PPDB_REGULAR',
        ]);
        ClassroomStudent::create([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'status' => 'ACTIVE',
        ]);

        $createResponse = $this->actingAs($user, 'api')
            ->postJson('/api/v1/student-leaves', [
                'student_id' => $student->id,
                'type' => 'PERMIT',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
                'reason' => 'Acara keluarga',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.unit_id', $unit->id);

        $leaveId = $createResponse->json('data.id');

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/student-leaves/{$leaveId}/approve", [
                'status' => 'APPROVED',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.approved_by', $user->id);

        $this->assertSame('ACTIVE', $student->fresh()->status);
        $this->assertSame(
            3,
            StudentAttendance::where('student_id', $student->id)
                ->where('classroom_id', $classroom->id)
                ->where('status', 'PERMIT')
                ->count()
        );

        // Re-approving returns 409 ALREADY_PROCESSED
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/student-leaves/{$leaveId}/approve", [
                'status' => 'REJECTED',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ALREADY_PROCESSED');
    }

    public function test_leave_sets_student_inactive_with_reason_and_date(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA-LV', 'name' => 'SMA Leave', 'level_type' => 'SMA', 'is_active' => true]);
        $student = Student::create([
            'unit_id' => $unit->id,
            'nis' => '20260102',
            'full_name' => 'Siswa Cuti',
            'status' => 'ACTIVE',
            'entry_type' => 'PPDB_REGULAR',
        ]);

        $leave = StudentLeave::create([
            'student_id' => $student->id,
            'unit_id' => $unit->id,
            'type' => 'LEAVE',
            'start_date' => '2026-12-25',
            'end_date' => '2027-01-10',
            'reason' => 'Pertukaran pelajar',
            'status' => 'PENDING',
        ]);

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/student-leaves/{$leave->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'APPROVED');

        $freshStudent = $student->fresh();
        $this->assertSame('INACTIVE', $freshStudent->status);
        $this->assertSame('Cuti: Pertukaran pelajar', $freshStudent->status_reason);
        $this->assertSame('2026-12-25', $freshStudent->status_changed_at);
    }

    public function test_bulk_placement_activates_prospective_students_and_rejects_unit_mismatch(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP-BP', 'name' => 'SMP Bulk', 'level_type' => 'SMP', 'is_active' => true]);
        $otherUnit = Unit::create(['code' => 'SD-BP', 'name' => 'SD Bulk', 'level_type' => 'SD', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $classroom = Classroom::create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'grade_level' => 7, 'name' => '7B']);

        $prospective1 = Student::create([
            'unit_id' => $unit->id,
            'full_name' => 'Calon 1',
            'status' => 'PROSPECTIVE',
            'entry_type' => 'PPDB_INDEN',
        ]);
        $prospective2 = Student::create([
            'unit_id' => $unit->id,
            'full_name' => 'Calon 2',
            'status' => 'PROSPECTIVE',
            'entry_type' => 'PPDB_REGULAR',
        ]);
        $otherUnitStudent = Student::create([
            'unit_id' => $otherUnit->id,
            'full_name' => 'Siswa Unit Lain',
            'status' => 'PROSPECTIVE',
            'entry_type' => 'PPDB_REGULAR',
        ]);

        // Mismatched unit returns 409 UNIT_MISMATCH
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/students/bulk-placement', [
                'classroom_id' => $classroom->id,
                'student_ids' => [$prospective1->id, $otherUnitStudent->id],
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'UNIT_MISMATCH');

        // Valid bulk placement activates PROSPECTIVE students and generates NIS
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/students/bulk-placement', [
                'classroom_id' => $classroom->id,
                'student_ids' => [$prospective1->id, $prospective2->id],
                'academic_year_id' => $year->id,
                'semester' => 'GANJIL',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.placed_count', 2)
            ->assertJsonPath('data.classroom.id', $classroom->id);

        $fresh1 = $prospective1->fresh();
        $fresh2 = $prospective2->fresh();
        $this->assertSame('ACTIVE', $fresh1->status);
        $this->assertNotNull($fresh1->nis);
        $this->assertSame('ACTIVE', $fresh2->status);
        $this->assertNotNull($fresh2->nis);

        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $classroom->id,
            'student_id' => $prospective1->id,
            'status' => 'ACTIVE',
        ]);
        $this->assertDatabaseHas('classroom_students', [
            'classroom_id' => $classroom->id,
            'student_id' => $prospective2->id,
            'status' => 'ACTIVE',
        ]);
    }
}
