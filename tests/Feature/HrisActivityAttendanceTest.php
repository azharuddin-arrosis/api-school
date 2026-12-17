<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\EmployeeAttendanceController;
use App\Http\Controllers\Api\V1\ExtracurricularController;
use App\Http\Controllers\Api\V1\TeachingSessionController;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HrisActivityAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1')->middleware(['api', 'auth:api'])->group(function () {
            Route::get('/employee-attendances', [EmployeeAttendanceController::class, 'index']);
            Route::post('/employee-attendances', [EmployeeAttendanceController::class, 'store']);
            Route::get('/leave-requests', [EmployeeAttendanceController::class, 'leaves']);
            Route::post('/leave-requests', [EmployeeAttendanceController::class, 'storeLeave']);
            Route::post('/leave-requests/{id}/approve', [EmployeeAttendanceController::class, 'approveLeave']);
            Route::get('/employee-overtimes', [EmployeeAttendanceController::class, 'overtimes']);
            Route::post('/employee-overtimes', [EmployeeAttendanceController::class, 'storeOvertime']);
            Route::post('/employee-overtimes/{id}/approve', [EmployeeAttendanceController::class, 'approveOvertime']);

            Route::get('/teaching/assignments', [TeachingSessionController::class, 'assignments']);
            Route::post('/teaching/assignments', [TeachingSessionController::class, 'storeAssignment']);
            Route::get('/teaching/sessions', [TeachingSessionController::class, 'sessions']);
            Route::post('/teaching/sessions', [TeachingSessionController::class, 'storeSession']);

            Route::get('/extracurriculars', [ExtracurricularController::class, 'index']);
            Route::get('/extracurriculars/{id}', [ExtracurricularController::class, 'show']);
            Route::post('/extracurriculars', [ExtracurricularController::class, 'store']);
            Route::patch('/extracurriculars/{id}', [ExtracurricularController::class, 'update']);
            Route::delete('/extracurriculars/{id}', [ExtracurricularController::class, 'destroy']);
            Route::post('/extracurriculars/{id}/coaches', [ExtracurricularController::class, 'assignCoach']);
            Route::post('/extracurriculars/{id}/students', [ExtracurricularController::class, 'enrollStudent']);
            Route::post('/extracurriculars/{id}/sessions', [ExtracurricularController::class, 'storeSession']);
        });
    }

    public function test_daily_attendance_checkin_checkout_and_listing(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA-01', 'name' => 'SMA Harapan', 'level_type' => 'SMA', 'is_active' => true]);
        $employee = Employee::create([
            'nip' => '19900101001',
            'full_name' => 'Budi Santoso',
            'category' => 'STAFF',
            'employment_status' => 'PERMANENT',
            'unit_id' => $unit->id,
        ]);

        // Check-in
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/employee-attendances', [
                'employee_id' => $employee->id,
                'date' => '2026-12-17',
                'check_in' => '07:15',
                'status' => 'PRESENT',
                'notes' => 'Hadir tepat waktu',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'PRESENT')
            ->assertJsonPath('data.unit_id', $unit->id);

        // Check-out on same date updates existing row
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/employee-attendances', [
                'employee_id' => $employee->id,
                'date' => '2026-12-17',
                'check_out' => '15:30',
            ])
            ->assertOk()
            ->assertJsonPath('data.check_out', '15:30');

        $this->assertDatabaseCount('employee_attendances', 1);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/employee-attendances?employee_id='.$employee->id)
            ->assertOk()
            ->assertJsonPath('pagination.total_items', 1);
    }

    public function test_leave_approval_auto_creates_leave_attendance_rows(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP-01', 'name' => 'SMP Harapan', 'level_type' => 'SMP', 'is_active' => true]);
        $employee = Employee::create([
            'nip' => '19900101002',
            'full_name' => 'Siti Aminah',
            'category' => 'TEACHER',
            'employment_status' => 'PERMANENT',
            'unit_id' => $unit->id,
        ]);
        $approver = Employee::create([
            'nip' => '19850101001',
            'full_name' => 'Kepala Sekolah',
            'category' => 'TEACHER',
            'employment_status' => 'PERMANENT',
            'unit_id' => $unit->id,
        ]);

        $leaveRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/leave-requests', [
                'employee_id' => $employee->id,
                'type' => 'ANNUAL',
                'start_date' => '2026-12-21',
                'end_date' => '2026-12-23',
                'reason' => 'Cuti tahunan keluarga',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'PENDING');

        $leaveId = $leaveRes->json('data.id');

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/leave-requests/{$leaveId}/approve", [
                'status' => 'APPROVED',
                'approved_by' => $approver->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED');

        // 3 days (21, 22, 23) should be created with status LEAVE
        $this->assertEquals(
            3,
            EmployeeAttendance::where('employee_id', $employee->id)
                ->where('status', 'LEAVE')
                ->count()
        );

        // Re-approving returns 409
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/leave-requests/{$leaveId}/approve", [
                'status' => 'REJECTED',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'LEAVE_ALREADY_PROCESSED');
    }

    public function test_overtime_submission_and_approval(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SD-01', 'name' => 'SD Harapan', 'level_type' => 'SD', 'is_active' => true]);
        $employee = Employee::create([
            'nip' => '19920101003',
            'full_name' => 'Rudi Hartono',
            'category' => 'STAFF',
            'employment_status' => 'CONTRACT',
            'unit_id' => $unit->id,
        ]);

        $res = $this->actingAs($user, 'api')
            ->postJson('/api/v1/employee-overtimes', [
                'employee_id' => $employee->id,
                'overtime_date' => '2026-12-18',
                'start_time' => '16:00',
                'end_time' => '18:30',
                'overtime_type' => 'WEEKDAY',
                'reason' => 'Input data rapor semester',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'PENDING');

        $this->assertEquals('2.50', $res->json('data.duration_hours'));

        $overtimeId = $res->json('data.id');

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/employee-overtimes/{$overtimeId}/approve", [
                'status' => 'APPROVED',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED');

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/employee-overtimes?status=APPROVED')
            ->assertOk()
            ->assertJsonPath('pagination.total_items', 1);
    }

    public function test_teaching_assignment_and_session_with_student_attendances(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA-02', 'name' => 'SMA Negeri 2', 'level_type' => 'SMA', 'is_active' => true]);
        $academicYear = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'semester' => 'ODD',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);
        $teacher = Employee::create([
            'nip' => '19880101004',
            'full_name' => 'Dewi Lestari, S.Pd',
            'category' => 'TEACHER',
            'employment_status' => 'PERMANENT',
            'unit_id' => $unit->id,
        ]);
        $subject = Subject::create([
            'unit_id' => $unit->id,
            'code' => 'MAT-10',
            'name' => 'Matematika Wajib',
            'kkm_score' => 75,
        ]);
        $classroom = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'X IPA 1',
            'grade_level' => 10,
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $student1 = Student::create([
            'unit_id' => $unit->id,
            'nis' => '2026001',
            'full_name' => 'Andi Pratama',
            'gender' => 'L',
            'status' => 'ACTIVE',
        ]);
        $student2 = Student::create([
            'unit_id' => $unit->id,
            'nis' => '2026002',
            'full_name' => 'Citra Kirana',
            'gender' => 'P',
            'status' => 'ACTIVE',
        ]);

        // Create teaching assignment
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/teaching/assignments', [
                'employee_id' => $teacher->id,
                'unit_id' => $unit->id,
                'subject_id' => $subject->id,
                'classroom_id' => $classroom->id,
                'hours_per_week' => 4,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.hours_per_week', 4);

        // Record teaching session + student attendances
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/teaching/sessions', [
                'employee_id' => $teacher->id,
                'classroom_id' => $classroom->id,
                'subject_id' => $subject->id,
                'session_date' => '2026-12-17',
                'jp_count' => 2,
                'topic' => 'Persamaan Kuadrat',
                'status' => 'TAUGHT',
                'student_attendances' => [
                    ['student_id' => $student1->id, 'status' => 'PRESENT'],
                    ['student_id' => $student2->id, 'status' => 'SICK'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.topic', 'Persamaan Kuadrat');

        $this->assertEquals(2, StudentAttendance::where('classroom_id', $classroom->id)->count());

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/teaching/sessions?employee_id='.$teacher->id)
            ->assertOk()
            ->assertJsonPath('pagination.total_items', 1);
    }

    public function test_extracurricular_crud_coach_student_and_session_attendance(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP-02', 'name' => 'SMP Bina Bangsa', 'level_type' => 'SMP', 'is_active' => true]);
        $coach = Employee::create([
            'nip' => '19910101005',
            'full_name' => 'Fajar Nugroho',
            'category' => 'TEACHER',
            'employment_status' => 'HONORARY',
            'unit_id' => $unit->id,
        ]);
        $student = Student::create([
            'unit_id' => $unit->id,
            'nis' => '2026010',
            'full_name' => 'Bagas Saputra',
            'gender' => 'L',
            'status' => 'ACTIVE',
        ]);

        // Create extracurricular
        $extraRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/extracurriculars', [
                'unit_id' => $unit->id,
                'code' => 'EKS-PRM',
                'name' => 'Pramuka',
                'schedule_day' => 5,
                'start_time' => '15:00',
                'end_time' => '17:00',
                'is_active' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Pramuka');

        $extraId = $extraRes->json('data.id');

        // Assign coach
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/extracurriculars/{$extraId}/coaches", [
                'employee_id' => $coach->id,
                'role' => 'PEMBINA',
                'honor_type' => 'PER_SESSION',
                'honor_amount' => 100000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.role', 'PEMBINA');

        // Enroll student
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/extracurriculars/{$extraId}/students", [
                'student_id' => $student->id,
                'grade' => 'A',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.grade', 'A');

        // Store session + attendance
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/extracurriculars/{$extraId}/sessions", [
                'employee_id' => $coach->id,
                'session_date' => '2026-12-17',
                'topic' => 'Latihan Tali Temali',
                'status' => 'HELD',
                'attendances' => [
                    ['student_id' => $student->id, 'status' => 'PRESENT'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.topic', 'Latihan Tali Temali')
            ->assertJsonPath('data.attendances.0.status', 'PRESENT');

        // Show detail
        $this->actingAs($user, 'api')
            ->getJson("/api/v1/extracurriculars/{$extraId}")
            ->assertOk()
            ->assertJsonPath('data.coaches.0.employee_id', $coach->id)
            ->assertJsonPath('data.students.0.student_id', $student->id);

        // Update & delete
        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/extracurriculars/{$extraId}", ['name' => 'Pramuka Inti'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Pramuka Inti');

        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/extracurriculars/{$extraId}")
            ->assertOk();
    }
}
