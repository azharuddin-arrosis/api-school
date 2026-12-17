<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\FinancePayrollController;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeExtracurricular;
use App\Models\EmployeeOvertime;
use App\Models\Extracurricular;
use App\Models\ExtracurricularSession;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Position;
use App\Models\Subject;
use App\Models\TeachingSession;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FinancePayrollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1')->middleware('auth:api')->group(function () {
            Route::get('/finance/payroll/components', [FinancePayrollController::class, 'components']);
            Route::post('/finance/payroll/components', [FinancePayrollController::class, 'storeComponent']);
            Route::delete('/finance/payroll/components/{id}', [FinancePayrollController::class, 'destroyComponent']);

            Route::get('/finance/payroll/salaries', [FinancePayrollController::class, 'salaries']);
            Route::put('/finance/payroll/salaries/{employeeId}', [FinancePayrollController::class, 'upsertSalary']);

            Route::get('/finance/payroll/runs', [FinancePayrollController::class, 'runs']);
            Route::get('/finance/payroll/runs/{id}', [FinancePayrollController::class, 'showRun']);
            Route::post('/finance/payroll/runs/generate', [FinancePayrollController::class, 'generate']);
            Route::post('/finance/payroll/runs/{id}/approve', [FinancePayrollController::class, 'approve']);
            Route::post('/finance/payroll/runs/{id}/pay', [FinancePayrollController::class, 'pay']);
        });
    }

    public function test_salary_components_and_employee_salary_upsert(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMP1', 'name' => 'SMP Harapan', 'level_type' => 'SMP']);
        $employee = Employee::create([
            'unit_id' => $unit->id,
            'full_name' => 'Budi Santoso',
            'employment_type' => 'GURU',
            'is_active' => true,
        ]);

        $compRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/payroll/components', [
                'code' => 'TRANS-01',
                'name' => 'Tunjangan Transport',
                'type' => 'EARNING',
                'calculation_type' => 'FIXED',
                'default_amount' => 300000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'TRANS-01');

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/finance/payroll/components')
            ->assertStatus(200)
            ->assertJsonPath('pagination.total_items', 1);

        $this->actingAs($user, 'api')
            ->putJson("/api/v1/finance/payroll/salaries/{$employee->id}", [
                'base_salary' => 4500000,
                'standard_teaching_hours' => 24,
                'excess_hour_rate' => 50000,
                'overtime_hour_rate' => 30000,
                'alpha_deduction_rate' => 100000,
                'bank_name' => 'BSI',
                'bank_account_number' => '700999888',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.base_salary', '4500000.00');

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/finance/payroll/salaries')
            ->assertStatus(200)
            ->assertJsonPath('data.0.salary.base_salary', '4500000.00');

        $this->actingAs($user, 'api')
            ->deleteJson('/api/v1/finance/payroll/components/'.$compRes->json('data.id'))
            ->assertStatus(200);
    }

    public function test_generate_approve_and_pay_payroll_creates_finance_transaction(): void
    {
        $user = User::factory()->create();
        $unit = Unit::create(['code' => 'SMA1', 'name' => 'SMA Harapan', 'level_type' => 'SMA']);

        $position = Position::create([
            'code' => 'WAKA-KUR',
            'name' => 'Wakil Kepala Kurikulum',
            'level' => 2,
            'default_allowance' => 500000,
            'is_active' => true,
        ]);

        $employee = Employee::create([
            'unit_id' => $unit->id,
            'position_id' => $position->id,
            'full_name' => 'Siti Aminah',
            'employment_type' => 'GURU',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'api')
            ->putJson("/api/v1/finance/payroll/salaries/{$employee->id}", [
                'base_salary' => 4000000,
                'standard_teaching_hours' => 24,
                'excess_hour_rate' => 50000,
                'overtime_hour_rate' => 40000,
                'alpha_deduction_rate' => 100000,
            ])
            ->assertStatus(200);

        // Excess JP: 30 JP taught vs 24 standard = 6 excess * 50.000 = 300.000
        $academicYear = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'semester' => 'GANJIL',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);
        $classroom = Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'X IPA 1',
            'grade_level' => 10,
        ]);
        $subject = Subject::create([
            'unit_id' => $unit->id,
            'code' => 'MAT-10',
            'name' => 'Matematika',
        ]);
        TeachingSession::create([
            'employee_id' => $employee->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'session_date' => '2026-12-05',
            'jp_count' => 20,
            'status' => 'TAUGHT',
        ]);
        TeachingSession::create([
            'employee_id' => $employee->id,
            'classroom_id' => $classroom->id,
            'subject_id' => $subject->id,
            'session_date' => '2026-12-12',
            'jp_count' => 10,
            'status' => 'TAUGHT',
        ]);

        // Extracurricular PER_SESSION: 2 HELD sessions * 75.000 = 150.000
        $ekskul = Extracurricular::create([
            'unit_id' => $unit->id,
            'code' => 'PRAMUKA',
            'name' => 'Pramuka',
            'is_active' => true,
        ]);
        EmployeeExtracurricular::create([
            'extracurricular_id' => $ekskul->id,
            'employee_id' => $employee->id,
            'role' => 'PEMBINA',
            'honor_type' => 'PER_SESSION',
            'honor_amount' => 75000,
        ]);
        ExtracurricularSession::create([
            'extracurricular_id' => $ekskul->id,
            'employee_id' => $employee->id,
            'session_date' => '2026-12-06',
            'status' => 'HELD',
        ]);
        ExtracurricularSession::create([
            'extracurricular_id' => $ekskul->id,
            'employee_id' => $employee->id,
            'session_date' => '2026-12-13',
            'status' => 'HELD',
        ]);
        ExtracurricularSession::create([
            'extracurricular_id' => $ekskul->id,
            'employee_id' => $employee->id,
            'session_date' => '2026-12-20',
            'status' => 'CANCELLED',
        ]);

        // Approved overtime: 3 hours * 40.000 = 120.000 (PENDING should be ignored)
        EmployeeOvertime::create([
            'employee_id' => $employee->id,
            'unit_id' => $unit->id,
            'overtime_date' => '2026-12-08',
            'start_time' => '15:00',
            'end_time' => '18:00',
            'duration_hours' => 3.00,
            'status' => 'APPROVED',
        ]);
        EmployeeOvertime::create([
            'employee_id' => $employee->id,
            'unit_id' => $unit->id,
            'overtime_date' => '2026-12-09',
            'start_time' => '15:00',
            'end_time' => '17:00',
            'duration_hours' => 2.00,
            'status' => 'PENDING',
        ]);

        // Attendance ALPHA: 2 days * 100.000 = 200.000 deduction
        EmployeeAttendance::create([
            'employee_id' => $employee->id,
            'unit_id' => $unit->id,
            'date' => '2026-12-02',
            'status' => 'ALPHA',
        ]);
        EmployeeAttendance::create([
            'employee_id' => $employee->id,
            'unit_id' => $unit->id,
            'date' => '2026-12-03',
            'status' => 'ALPHA',
        ]);

        // Expected:
        // base_salary = 4.000.000
        // allowances = 500.000 (position) + 300.000 (excess JP) + 150.000 (ekskul) + 120.000 (overtime) = 1.070.000
        // deductions = 200.000 (alpha)
        // net_salary = 4.000.000 + 1.070.000 - 200.000 = 4.870.000
        $genRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/payroll/runs/generate', [
                'month' => 12,
                'year' => 2026,
                'unit_id' => $unit->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.generated_count', 1)
            ->assertJsonPath('data.payrolls.0.base_salary', '4000000.00')
            ->assertJsonPath('data.payrolls.0.total_allowances', '1070000.00')
            ->assertJsonPath('data.payrolls.0.total_deductions', '200000.00')
            ->assertJsonPath('data.payrolls.0.net_salary', '4870000.00')
            ->assertJsonPath('data.payrolls.0.status', 'DRAFT');

        $payrollId = $genRes->json('data.payrolls.0.id');
        $this->assertCount(5, $genRes->json('data.payrolls.0.items'));

        // Re-generating same month/year skips existing payroll
        $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/payroll/runs/generate', [
                'month' => 12,
                'year' => 2026,
                'unit_id' => $unit->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.generated_count', 0);

        // Setup FinanceAccount & GAJI category
        $account = FinanceAccount::create([
            'code' => 'BANK-PAY',
            'name' => 'Rekening Payroll Yayasan',
            'type' => 'BANK',
            'current_balance' => 10000000,
            'is_active' => true,
        ]);
        FinanceCategory::create([
            'code' => 'GAJI',
            'name' => 'Beban Gaji Pegawai',
            'type' => 'EXPENSE',
            'is_system' => true,
            'is_active' => true,
        ]);

        // Cannot pay DRAFT payroll
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/finance/payroll/runs/{$payrollId}/pay", [
                'account_id' => $account->id,
            ])
            ->assertStatus(409);

        // Approve DRAFT -> APPROVED
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/finance/payroll/runs/{$payrollId}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'APPROVED');

        // Pay APPROVED -> PAID
        $this->actingAs($user, 'api')
            ->postJson("/api/v1/finance/payroll/runs/{$payrollId}/pay", [
                'account_id' => $account->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'PAID')
            ->assertJsonPath('data.account_id', $account->id);

        $this->assertDatabaseHas('finance_transactions', [
            'account_id' => $account->id,
            'type' => 'EXPENSE',
            'amount' => '4870000.00',
            'reference_type' => 'PAYROLL',
            'reference_id' => $payrollId,
            'status' => 'POSTED',
        ]);

        $account->refresh();
        $this->assertSame('5130000.00', (string) $account->current_balance);
        $this->assertSame(1, FinanceTransaction::where('reference_id', $payrollId)->count());
    }
}
