<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeOvertime;
use App\Models\LeaveRequest;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeAttendanceController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = EmployeeAttendance::with(['employee', 'unit'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->string('employee_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('date', $request->string('date')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('date', '>=', $request->string('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('date', '<=', $request->string('date_to')))
            ->orderByDesc('date')
            ->orderByDesc('created_at');

        $this->applyUnitScope($query, $request);

        $attendances = $this->applyTableQuery(
            $query,
            $request,
            ['status', 'notes'],
            ['employee_id', 'unit_id', 'status', 'date']
        );

        return $this->paginatedResponse($attendances);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'date' => ['required', 'date'],
            'check_in' => ['nullable', 'date_format:H:i,H:i:s'],
            'check_out' => ['nullable', 'date_format:H:i,H:i:s'],
            'status' => ['sometimes', 'string', 'in:PRESENT,LATE,LEAVE,SICK,ALPHA'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($data['unit_id'])) {
            $employee = Employee::find($data['employee_id']);
            $data['unit_id'] = $employee?->unit_id;
        }

        $existing = EmployeeAttendance::where('employee_id', $data['employee_id'])
            ->whereDate('date', $data['date'])
            ->first();

        if ($existing) {
            $existing->update(collect($data)->except(['employee_id', 'date'])->toArray());

            return $this->successResponse(
                $existing->fresh(['employee', 'unit']),
                'Presensi harian berhasil diperbarui'
            );
        }

        $attendance = EmployeeAttendance::create([
            'employee_id' => $data['employee_id'],
            'unit_id' => $data['unit_id'],
            'date' => $data['date'],
            'check_in' => $data['check_in'] ?? null,
            'check_out' => $data['check_out'] ?? null,
            'status' => $data['status'] ?? 'PRESENT',
            'notes' => $data['notes'] ?? null,
        ]);

        return $this->successResponse(
            $attendance->load(['employee', 'unit']),
            'Presensi harian berhasil dicatat',
            201
        );
    }

    public function leaves(Request $request): JsonResponse
    {
        $query = LeaveRequest::with(['employee', 'approver'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->string('employee_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('created_at');

        $leaves = $this->applyTableQuery(
            $query,
            $request,
            ['type', 'status', 'reason'],
            ['employee_id', 'type', 'status']
        );

        return $this->paginatedResponse($leaves);
    }

    public function storeLeave(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'type' => ['required', 'string', 'in:ANNUAL,SICK,PERMIT'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string'],
        ]);

        $leave = LeaveRequest::create([
            ...$data,
            'status' => 'PENDING',
        ]);

        return $this->successResponse(
            $leave->load(['employee', 'approver']),
            'Pengajuan cuti berhasil dikirim',
            201
        );
    }

    public function approveLeave(Request $request, string $id): JsonResponse
    {
        $leave = LeaveRequest::with('employee')->findOrFail($id);

        if ($leave->status !== 'PENDING') {
            return $this->errorResponse(
                'Pengajuan cuti sudah diproses sebelumnya',
                'LEAVE_ALREADY_PROCESSED',
                [],
                409
            );
        }

        $data = $request->validate([
            'status' => ['sometimes', 'string', 'in:APPROVED,REJECTED'],
            'approved_by' => ['nullable', 'uuid', 'exists:employees,id'],
        ]);

        $targetStatus = $data['status'] ?? 'APPROVED';
        $approverId = $data['approved_by'] ?? null;

        DB::transaction(function () use ($leave, $targetStatus, $approverId) {
            $leave->update([
                'status' => $targetStatus,
                'approved_by' => $approverId,
                'approved_at' => now(),
            ]);

            if ($targetStatus === 'APPROVED') {
                $period = CarbonPeriod::create($leave->start_date, $leave->end_date);
                foreach ($period as $date) {
                    $dateStr = $date->toDateString();
                    $existing = EmployeeAttendance::where('employee_id', $leave->employee_id)
                        ->whereDate('date', $dateStr)
                        ->first();

                    if ($existing) {
                        $existing->update([
                            'status' => 'LEAVE',
                            'notes' => 'Cuti: '.$leave->type,
                        ]);
                    } else {
                        EmployeeAttendance::create([
                            'employee_id' => $leave->employee_id,
                            'unit_id' => $leave->employee?->unit_id,
                            'date' => $dateStr,
                            'status' => 'LEAVE',
                            'notes' => 'Cuti: '.$leave->type,
                        ]);
                    }
                }
            }
        });

        $msg = $targetStatus === 'APPROVED'
            ? 'Pengajuan cuti disetujui dan presensi diperbarui'
            : 'Pengajuan cuti ditolak';

        return $this->successResponse($leave->fresh(['employee', 'approver']), $msg);
    }

    public function overtimes(Request $request): JsonResponse
    {
        $query = EmployeeOvertime::with(['employee', 'unit', 'approver'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->string('employee_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('overtime_type'), fn ($q) => $q->where('overtime_type', $request->string('overtime_type')))
            ->orderByDesc('overtime_date')
            ->orderByDesc('created_at');

        $this->applyUnitScope($query, $request);

        $overtimes = $this->applyTableQuery(
            $query,
            $request,
            ['overtime_type', 'status', 'reason'],
            ['employee_id', 'unit_id', 'status', 'overtime_type', 'overtime_date']
        );

        return $this->paginatedResponse($overtimes);
    }

    public function storeOvertime(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'overtime_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
            'duration_hours' => ['nullable', 'numeric', 'min:0.25', 'max:24'],
            'overtime_type' => ['sometimes', 'string', 'in:WEEKDAY,WEEKEND_HOLIDAY'],
            'reason' => ['nullable', 'string'],
        ]);

        if (empty($data['unit_id'])) {
            $employee = Employee::find($data['employee_id']);
            $data['unit_id'] = $employee?->unit_id;
        }

        if (! isset($data['duration_hours'])) {
            $start = Carbon::parse($data['start_time']);
            $end = Carbon::parse($data['end_time']);
            if ($end->lessThanOrEqualTo($start)) {
                return $this->errorResponse(
                    'Jam selesai lembur harus lebih besar dari jam mulai',
                    'VALIDATION_ERROR',
                    ['end_time' => ['Jam selesai harus lebih besar dari jam mulai']],
                    400
                );
            }
            $data['duration_hours'] = round($start->diffInMinutes($end) / 60, 2);
        }

        $overtime = EmployeeOvertime::create([
            'employee_id' => $data['employee_id'],
            'unit_id' => $data['unit_id'],
            'overtime_date' => $data['overtime_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'duration_hours' => $data['duration_hours'],
            'overtime_type' => $data['overtime_type'] ?? 'WEEKDAY',
            'reason' => $data['reason'] ?? null,
            'status' => 'PENDING',
        ]);

        return $this->successResponse(
            $overtime->load(['employee', 'unit', 'approver']),
            'Pengajuan lembur berhasil disimpan',
            201
        );
    }

    public function approveOvertime(Request $request, string $id): JsonResponse
    {
        $overtime = EmployeeOvertime::findOrFail($id);

        if ($overtime->status !== 'PENDING') {
            return $this->errorResponse(
                'Pengajuan lembur sudah diproses sebelumnya',
                'OVERTIME_ALREADY_PROCESSED',
                [],
                409
            );
        }

        $data = $request->validate([
            'status' => ['sometimes', 'string', 'in:APPROVED,REJECTED'],
            'approved_by' => ['nullable', 'uuid', 'exists:employees,id'],
        ]);

        $targetStatus = $data['status'] ?? 'APPROVED';

        $overtime->update([
            'status' => $targetStatus,
            'approved_by' => $data['approved_by'] ?? null,
            'approved_at' => now(),
        ]);

        $msg = $targetStatus === 'APPROVED'
            ? 'Pengajuan lembur disetujui'
            : 'Pengajuan lembur ditolak';

        return $this->successResponse($overtime->fresh(['employee', 'unit', 'approver']), $msg);
    }
}
