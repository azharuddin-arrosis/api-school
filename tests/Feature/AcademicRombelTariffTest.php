<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\FeeTariffController;
use App\Http\Controllers\Api\V1\GradeController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Room;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class AcademicRombelTariffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure new Wave 2A endpoints are reachable during isolated test runs before routes/api.php is wired.
        Route::prefix('api/v1')->middleware('auth:api')->group(function () {
            Route::get('/finance/tariffs', [FeeTariffController::class, 'index']);
            Route::get('/finance/tariffs/{id}', [FeeTariffController::class, 'show']);
            Route::post('/finance/tariffs', [FeeTariffController::class, 'store']);
            Route::patch('/finance/tariffs/{id}', [FeeTariffController::class, 'update']);
            Route::delete('/finance/tariffs/{id}', [FeeTariffController::class, 'destroy']);

            Route::get('/students/{id}', [StudentController::class, 'show']);
            Route::post('/students/{id}/assign-classroom', [StudentController::class, 'assignClassroom']);

            Route::post('/report-cards/generate', [GradeController::class, 'generateReportCard']);
        });
    }

    public function test_fee_tariff_per_grade_and_per_unit_and_ppdb_wave_type(): void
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
        $unit = Unit::create(['code' => 'SMA1', 'name' => 'SMA Islam 1', 'level_type' => 'SMA']);
        $ay = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        // Create PPDB INDEN wave
        $waveRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $ay->id,
                'name' => 'Gelombang Inden 2026',
                'wave_type' => 'INDEN',
                'description' => 'Diskon khusus pendaftar awal',
                'quota' => 50,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.wave_type', 'INDEN');

        $waveId = $waveRes->json('data.id');

        // Tariff per unit (grade_level = null)
        $unitTariff = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/tariffs', [
                'unit_id' => $unit->id,
                'academic_year_id' => $ay->id,
                'ppdb_wave_id' => $waveId,
                'code' => 'DSP-INDEN',
                'name' => 'Uang Pangkal Inden',
                'fee_type' => 'ENROLLMENT',
                'amount' => 5000000,
                'billing_cycle' => 'ONCE',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.grade_level', null)
            ->assertJsonPath('data.ppdb_wave_id', $waveId);

        // Tariff per grade (grade_level = 10)
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/tariffs', [
                'unit_id' => $unit->id,
                'academic_year_id' => $ay->id,
                'grade_level' => 10,
                'code' => 'SPP-10',
                'name' => 'SPP Kelas 10',
                'fee_type' => 'SPP_MONTHLY',
                'amount' => 650000,
                'billing_cycle' => 'MONTHLY',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.grade_level', 10);

        // Filter by grade_level=10 returns only SPP-10
        $this->actingAs($user, 'api')
            ->getJson("/api/v1/finance/tariffs?unit_id={$unit->id}&grade_level=10")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'SPP-10');

        // Update & soft delete
        $tariffId = $unitTariff->json('data.id');
        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/finance/tariffs/{$tariffId}", ['amount' => 4500000])
            ->assertOk()
            ->assertJsonPath('data.amount', '4500000.00');

        $this->actingAs($user, 'api')
            ->deleteJson("/api/v1/finance/tariffs/{$tariffId}")
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_student_mutation_and_classroom_placement_and_profile(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP1', 'name' => 'SMP Islam 1', 'level_type' => 'SMP']);
        $ay = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $teacher = Employee::create([
            'unit_id' => $unit->id,
            'nip' => 'G-001',
            'full_name' => 'Ustadz Ahmad',
            'role_type' => 'TEACHER',
        ]);
        $classroomA = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $ay->id,
            'grade_level' => 7,
            'name' => '7A',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $classroomB = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $ay->id,
            'grade_level' => 7,
            'name' => '7B',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        // Create mutation student
        $studentRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/students', [
                'unit_id' => $unit->id,
                'nis' => '20269001',
                'full_name' => 'Zaid Mutasi',
                'entry_type' => 'MUTATION_IN',
                'origin_school' => 'SMP Negeri 2',
                'mutation_letter_no' => 'SURAT/MUT/01',
                'mutation_date' => '2026-08-10',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.entry_type', 'MUTATION_IN')
            ->assertJsonPath('data.origin_school', 'SMP Negeri 2');

        $studentId = $studentRes->json('data.id');

        // Assign to 7A
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/students/{$studentId}/assign-classroom", [
                'classroom_id' => $classroomA->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'ACTIVE');

        // Move to 7B -> 7A becomes TRANSFERRED, 7B is ACTIVE
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/students/{$studentId}/assign-classroom", [
                'classroom_id' => $classroomB->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.classroom.name', '7B');

        $this->assertDatabaseHas('classroom_students', [
            'student_id' => $studentId,
            'classroom_id' => $classroomA->id,
            'status' => 'TRANSFERRED',
        ]);
        $this->assertDatabaseHas('classroom_students', [
            'student_id' => $studentId,
            'classroom_id' => $classroomB->id,
            'status' => 'ACTIVE',
        ]);

        // Profile endpoint returns active_classroom and homeroom_teacher
        $this->actingAs($user, 'api')
            ->getJson("/api/v1/students/{$studentId}")
            ->assertOk()
            ->assertJsonPath('data.active_classroom.name', '7B')
            ->assertJsonPath('data.active_classroom.homeroom_teacher.full_name', 'Ustadz Ahmad');
    }

    public function test_schedule_allows_multi_teacher_per_subject_and_rejects_conflict_with_409(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA2', 'name' => 'SMA Islam 2', 'level_type' => 'SMA']);
        $ay = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $classroom1 = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $ay->id,
            'grade_level' => 10,
            'name' => 'X-A',
        ]);
        $classroom2 = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $ay->id,
            'grade_level' => 10,
            'name' => 'X-B',
        ]);
        $math = Subject::create(['unit_id' => $unit->id, 'code' => 'MTK', 'name' => 'Matematika']);
        $physics = Subject::create(['unit_id' => $unit->id, 'code' => 'FIS', 'name' => 'Fisika']);
        $teacher1 = Employee::create(['unit_id' => $unit->id, 'nip' => 'G-101', 'full_name' => 'Guru Satu', 'role_type' => 'TEACHER']);
        $teacher2 = Employee::create(['unit_id' => $unit->id, 'nip' => 'G-102', 'full_name' => 'Guru Dua', 'role_type' => 'TEACHER']);
        $room1 = Room::create(['unit_id' => $unit->id, 'code' => 'R101', 'name' => 'Ruang 101', 'capacity' => 32]);
        $room2 = Room::create(['unit_id' => $unit->id, 'code' => 'R102', 'name' => 'Ruang 102', 'capacity' => 32]);

        // 1 teacher teaches Math in X-A (08:00-09:00)
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/schedules', [
                'classroom_id' => $classroom1->id,
                'subject_id' => $math->id,
                'teacher_id' => $teacher1->id,
                'room_id' => $room1->id,
                'academic_year_id' => $ay->id,
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '09:00',
            ])
            ->assertStatus(201);

        // Same teacher teaches Physics in X-A at different hour (09:00-10:00) -> allowed
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/schedules', [
                'classroom_id' => $classroom1->id,
                'subject_id' => $physics->id,
                'teacher_id' => $teacher1->id,
                'room_id' => $room1->id,
                'academic_year_id' => $ay->id,
                'day_of_week' => 1,
                'start_time' => '09:00',
                'end_time' => '10:00',
            ])
            ->assertStatus(201);

        // Different teacher teaches Math in X-B at 08:00-09:00 in room2 -> allowed
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/schedules', [
                'classroom_id' => $classroom2->id,
                'subject_id' => $math->id,
                'teacher_id' => $teacher2->id,
                'room_id' => $room2->id,
                'academic_year_id' => $ay->id,
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '09:00',
            ])
            ->assertStatus(201);

        // Conflict: teacher1 already teaching at 08:30 in X-B -> 409 SCHEDULE_CONFLICT
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/schedules', [
                'classroom_id' => $classroom2->id,
                'subject_id' => $physics->id,
                'teacher_id' => $teacher1->id,
                'room_id' => $room2->id,
                'academic_year_id' => $ay->id,
                'day_of_week' => 1,
                'start_time' => '08:30',
                'end_time' => '09:30',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'SCHEDULE_CONFLICT');
    }

    public function test_report_card_generation_aggregates_grades_attendance_and_summaries(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SD1', 'name' => 'SD Islam 1', 'level_type' => 'SD']);
        $ay = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $classroom = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $ay->id,
            'grade_level' => 5,
            'name' => '5A',
        ]);
        $subject = Subject::create(['unit_id' => $unit->id, 'code' => 'IPA', 'name' => 'IPA']);

        $studentRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/students', [
                'unit_id' => $unit->id,
                'nis' => '20265001',
                'full_name' => 'Fatimah Az-Zahra',
            ])
            ->assertStatus(201);
        $studentId = $studentRes->json('data.id');

        // Store grade with teacher_summary
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/grades', [
                'student_id' => $studentId,
                'classroom_id' => $classroom->id,
                'subject_id' => $subject->id,
                'component_name' => 'FINAL',
                'score' => 92.5,
                'teacher_summary' => 'Sangat aktif dalam praktikum IPA.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.teacher_summary', 'Sangat aktif dalam praktikum IPA.');

        // Seed attendances
        StudentAttendance::create([
            'student_id' => $studentId,
            'classroom_id' => $classroom->id,
            'date' => '2026-08-01',
            'status' => 'PRESENT',
        ]);
        StudentAttendance::create([
            'student_id' => $studentId,
            'classroom_id' => $classroom->id,
            'date' => '2026-08-02',
            'status' => 'SICK',
        ]);

        // Generate report card
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/report-cards/generate', [
                'student_id' => $studentId,
                'classroom_id' => $classroom->id,
                'academic_year_id' => $ay->id,
                'homeroom_summary' => 'Pertahankan semangat belajar.',
                'extracurricular_summary' => [
                    ['name' => 'Pramuka', 'grade' => 'A'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.attendance_summary.PRESENT', 1)
            ->assertJsonPath('data.attendance_summary.SICK', 1)
            ->assertJsonPath('data.homeroom_summary', 'Pertahankan semangat belajar.')
            ->assertJsonPath('data.grades.0.teacher_summary', 'Sangat aktif dalam praktikum IPA.')
            ->assertJsonPath('data.extracurricular_summary.0.name', 'Pramuka');
    }
}
