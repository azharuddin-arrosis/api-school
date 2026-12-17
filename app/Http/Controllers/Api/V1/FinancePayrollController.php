<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeExtracurricular;
use App\Models\EmployeeOvertime;
use App\Models\EmployeeSalary;
use App\Models\ExtracurricularSession;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\SalaryComponent;
use App\Models\TeachingSession;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinancePayrollController extends Controller
{
    use ApiResponse;

    public function components(Request $request): JsonResponse
    {
        $query = SalaryComponent::query()->orderBy('type')->orderBy('code');

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $components = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name'],
            ['type', 'calculation_type', 'is_active']
        );

        return $this->paginatedResponse($components);
    }

    public function storeComponent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:salary_components,code'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', 'in:EARNING,DEDUCTION'],
            'calculation_type' => ['nullable', 'string', 'in:FIXED,PER_HOUR,PER_DAY'],
            'default_amount' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $component = SalaryComponent::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => $data['type'],
            'calculation_type' => $data['calculation_type'] ?? 'FIXED',
            'default_amount' => $data['default_amount'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->successResponse($component, 'Komponen gaji berhasil dibuat', 201);
    }

    public function destroyComponent(string $id): JsonResponse
    {
        $component = SalaryComponent::findOrFail($id);
        $component->delete();

        return $this->successResponse(null, 'Komponen gaji berhasil dihapus');
    }

    public function salaries(Request $request): JsonResponse
    {
        $query = Employee::with(['position', 'unit', 'salary'])
            ->where('is_active', true)
            ->orderBy('full_name');

        $this->applyUnitScope($query, $request, 'unit_id', true);

        if ($request->filled('employee_id')) {
            $query->where('id', $request->string('employee_id'));
        }

        $employees = $this->applyTableQuery(
            $query,
            $request,
            ['full_name', 'nip', 'nik'],
            ['unit_id', 'employment_type']
        );

        return $this->paginatedResponse($employees);
    }

    public function upsertSalary(Request $request, string $employeeId): JsonResponse
    {
        $employee = Employee::findOrFail($employeeId);

        $data = $request->validate([
            'base_salary' => ['required', 'numeric', 'min:0'],
            'standard_teaching_hours' => ['nullable', 'integer', 'min:0'],
            'excess_hour_rate' => ['nullable', 'numeric', 'min:0'],
            'overtime_hour_rate' => ['nullable', 'numeric', 'min:0'],
            'alpha_deduction_rate' => ['nullable', 'numeric', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:60'],
            'effective_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $salary = DB::transaction(function () use ($employee, $data) {
            $existing = EmployeeSalary::where('employee_id', $employee->id)
                ->where('is_active', true)
                ->latest()
                ->first();

            $payload = [
                'employee_id' => $employee->id,
                'base_salary' => $data['base_salary'],
                'standard_teaching_hours' => $data['standard_teaching_hours'] ?? 24,
                'excess_hour_rate' => $data['excess_hour_rate'] ?? 0,
                'overtime_hour_rate' => $data['overtime_hour_rate'] ?? 0,
                'alpha_deduction_rate' => $data['alpha_deduction_rate'] ?? 0,
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'effective_date' => $data['effective_date'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ];

            if ($existing) {
                $existing->update($payload);

                return $existing->fresh('employee');
            }

            return EmployeeSalary::create($payload)->load('employee');
        });

        return $this->successResponse($salary, 'Pengaturan gaji pegawai berhasil disimpan');
    }

    public function runs(Request $request): JsonResponse
    {
        $query = Payroll::with(['employee.position', 'unit', 'account', 'items'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('created_at');

        foreach (['month', 'year', 'status', 'employee_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        $this->applyUnitScope($query, $request, 'unit_id', true);

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->whereHas('employee', function ($q) use ($search) {
                $q->where('full_name', 'LIKE', '%'.$search.'%')
                    ->orWhere('nip', 'LIKE', '%'.$search.'%');
            });
        }

        $payrolls = $this->applyTableQuery(
            $query,
            $request,
            [],
            ['month', 'year', 'status', 'unit_id']
        );

        return $this->paginatedResponse($payrolls);
    }

    public function showRun(string $id): JsonResponse
    {
        $payroll = Payroll::with(['employee.position', 'employee.salary', 'unit', 'account', 'items'])->findOrFail($id);

        return $this->successResponse($payroll, 'Detail payroll');
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
        ]);

        $month = (int) $data['month'];
        $year = (int) $data['year'];
        $unitId = $data['unit_id'] ?? null;

        $employees = Employee::with(['position', 'salary'])
            ->where('is_active', true)
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->get();

        $generated = DB::transaction(function () use ($employees, $month, $year) {
            $created = [];

            foreach ($employees as $employee) {
                $exists = Payroll::where('employee_id', $employee->id)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $salary = $employee->salary;
                $baseSalary = (float) ($salary?->base_salary ?? 0);
                $items = [];

                // 1. Tunjangan Jabatan
                $positionAllowance = (float) ($employee->position?->default_allowance ?? 0);
                if ($positionAllowance > 0) {
                    $items[] = [
                        'component_name' => 'Tunjangan Jabatan ('.($employee->position?->name ?? 'Jabatan').')',
                        'type' => 'EARNING',
                        'amount' => $positionAllowance,
                        'notes' => 'Tunjangan tetap jabatan',
                    ];
                }

                // 2. Honor Kelebihan Jam Mengajar (JP)
                $totalJp = (int) TeachingSession::where('employee_id', $employee->id)
                    ->where('status', 'TAUGHT')
                    ->whereYear('session_date', $year)
                    ->whereMonth('session_date', $month)
                    ->sum('jp_count');
                $standardHours = (int) ($salary?->standard_teaching_hours ?? 24);
                $excessHours = max(0, $totalJp - $standardHours);
                $excessRate = (float) ($salary?->excess_hour_rate ?? 0);
                $excessHonor = round($excessHours * $excessRate, 2);
                if ($excessHonor > 0) {
                    $items[] = [
                        'component_name' => 'Honor Kelebihan Jam Mengajar',
                        'type' => 'EARNING',
                        'amount' => $excessHonor,
                        'notes' => "{$excessHours} JP (Total {$totalJp} JP - Standar {$standardHours} JP)",
                    ];
                }

                // 3. Honor Pembina Ekstrakurikuler
                $ekskulAssignments = EmployeeExtracurricular::with('extracurricular')
                    ->where('employee_id', $employee->id)
                    ->get();
                foreach ($ekskulAssignments as $assignment) {
                    $ekskulName = $assignment->extracurricular?->name ?? 'Ekstrakurikuler';
                    $rate = (float) $assignment->honor_amount;
                    if ($rate <= 0) {
                        continue;
                    }

                    if ($assignment->honor_type === 'MONTHLY_FIXED') {
                        $items[] = [
                            'component_name' => "Honor Ekstrakurikuler: {$ekskulName}",
                            'type' => 'EARNING',
                            'amount' => $rate,
                            'notes' => 'Honor tetap bulanan',
                        ];
                    } else {
                        $heldCount = ExtracurricularSession::where('extracurricular_id', $assignment->extracurricular_id)
                            ->where('employee_id', $employee->id)
                            ->where('status', 'HELD')
                            ->whereYear('session_date', $year)
                            ->whereMonth('session_date', $month)
                            ->count();
                        $ekskulHonor = round($heldCount * $rate, 2);
                        if ($ekskulHonor > 0) {
                            $items[] = [
                                'component_name' => "Honor Ekstrakurikuler: {$ekskulName}",
                                'type' => 'EARNING',
                                'amount' => $ekskulHonor,
                                'notes' => "{$heldCount} pertemuan",
                            ];
                        }
                    }
                }

                // 4. Uang Lembur (Approved Overtime)
                $overtimeHours = (float) EmployeeOvertime::where('employee_id', $employee->id)
                    ->where('status', 'APPROVED')
                    ->whereYear('overtime_date', $year)
                    ->whereMonth('overtime_date', $month)
                    ->sum('duration_hours');
                $overtimeRate = (float) ($salary?->overtime_hour_rate ?? 0);
                $overtimePay = round($overtimeHours * $overtimeRate, 2);
                if ($overtimePay > 0) {
                    $items[] = [
                        'component_name' => 'Uang Lembur',
                        'type' => 'EARNING',
                        'amount' => $overtimePay,
                        'notes' => "{$overtimeHours} jam disetujui",
                    ];
                }

                // 5. Potongan Alpha (Attendance Deductions)
                $alphaCount = EmployeeAttendance::where('employee_id', $employee->id)
                    ->where('status', 'ALPHA')
                    ->whereYear('date', $year)
                    ->whereMonth('date', $month)
                    ->count();
                $alphaRate = (float) ($salary?->alpha_deduction_rate ?? 0);
                $alphaDeduction = round($alphaCount * $alphaRate, 2);
                if ($alphaDeduction > 0) {
                    $items[] = [
                        'component_name' => 'Potongan Ketidakhadiran (Alpha)',
                        'type' => 'DEDUCTION',
                        'amount' => $alphaDeduction,
                        'notes' => "{$alphaCount} hari alpha",
                    ];
                }

                $totalAllowances = round(collect($items)->where('type', 'EARNING')->sum('amount'), 2);
                $totalDeductions = round(collect($items)->where('type', 'DEDUCTION')->sum('amount'), 2);
                $netSalary = round($baseSalary + $totalAllowances - $totalDeductions, 2);

                $payroll = Payroll::create([
                    'unit_id' => $employee->unit_id,
                    'employee_id' => $employee->id,
                    'month' => $month,
                    'year' => $year,
                    'base_salary' => $baseSalary,
                    'total_allowances' => $totalAllowances,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                    'status' => 'DRAFT',
                ]);

                foreach ($items as $item) {
                    PayrollItem::create([
                        'payroll_id' => $payroll->id,
                        'component_name' => $item['component_name'],
                        'type' => $item['type'],
                        'amount' => $item['amount'],
                        'notes' => $item['notes'],
                    ]);
                }

                $created[] = $payroll->load(['employee.position', 'unit', 'items']);
            }

            return $created;
        });

        return $this->successResponse([
            'generated_count' => count($generated),
            'payrolls' => $generated,
        ], 'Payroll berhasil digenerate', 201);
    }

    public function approve(string $id): JsonResponse
    {
        $payroll = Payroll::findOrFail($id);

        if ($payroll->status !== 'DRAFT') {
            return $this->errorResponse(
                'Payroll hanya bisa disetujui jika berstatus DRAFT.',
                'INVALID_PAYROLL_STATUS',
                [],
                409
            );
        }

        $payroll->update(['status' => 'APPROVED']);

        return $this->successResponse(
            $payroll->fresh(['employee.position', 'unit', 'account', 'items']),
            'Payroll berhasil disetujui'
        );
    }

    public function pay(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'uuid', 'exists:finance_accounts,id'],
        ]);

        $result = DB::transaction(function () use ($id, $data) {
            $payroll = Payroll::lockForUpdate()->findOrFail($id);

            if ($payroll->status !== 'APPROVED') {
                return ['error' => 'INVALID_STATUS'];
            }

            $account = FinanceAccount::lockForUpdate()->findOrFail($data['account_id']);

            $category = FinanceCategory::where('code', 'GAJI')
                ->where('type', 'EXPENSE')
                ->first()
                ?? FinanceCategory::where('type', 'EXPENSE')->first();

            if (! $category) {
                return ['error' => 'CATEGORY_NOT_FOUND'];
            }

            $employeeName = $payroll->employee?->full_name ?? 'Pegawai';
            $period = sprintf('%02d/%04d', $payroll->month, $payroll->year);

            FinanceTransaction::create([
                'transaction_no' => 'TRX-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'unit_id' => $payroll->unit_id ?? $account->unit_id,
                'account_id' => $account->id,
                'category_id' => $category->id,
                'type' => 'EXPENSE',
                'amount' => $payroll->net_salary,
                'transaction_date' => now()->toDateString(),
                'description' => "Pembayaran gaji {$employeeName} periode {$period}",
                'reference_type' => 'PAYROLL',
                'reference_id' => $payroll->id,
                'status' => 'POSTED',
            ]);

            $account->update([
                'current_balance' => (float) $account->current_balance - (float) $payroll->net_salary,
            ]);

            $payroll->update([
                'status' => 'PAID',
                'account_id' => $account->id,
                'paid_at' => now(),
            ]);

            return ['payroll' => $payroll->fresh(['employee.position', 'unit', 'account', 'items'])];
        });

        if (isset($result['error']) && $result['error'] === 'INVALID_STATUS') {
            return $this->errorResponse(
                'Payroll hanya bisa dibayar jika berstatus APPROVED.',
                'INVALID_PAYROLL_STATUS',
                [],
                409
            );
        }

        if (isset($result['error']) && $result['error'] === 'CATEGORY_NOT_FOUND') {
            return $this->errorResponse(
                'Kategori pengeluaran GAJI atau kategori EXPENSE belum tersedia.',
                'FINANCE_CATEGORY_NOT_FOUND',
                [],
                409
            );
        }

        return $this->successResponse($result['payroll'], 'Payroll berhasil dibayar');
    }
}
