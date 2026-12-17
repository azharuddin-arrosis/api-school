<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassroomStudent;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentLeave;
use App\Traits\ApiResponse;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentLeaveController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = StudentLeave::with(['student', 'unit'])
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->string('student_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByDesc('created_at');

        $this->applyUnitScope($query, $request);

        $leaves = $this->applyTableQuery(
            $query,
            $request,
            ['type', 'status', 'reason'],
            ['student_id', 'unit_id', 'type', 'status']
        );

        return $this->paginatedResponse($leaves);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'type' => ['required', 'string', 'in:PERMIT,LEAVE'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string'],
        ]);

        $student = Student::findOrFail($data['student_id']);

        $leave = StudentLeave::create([
            'student_id' => $student->id,
            'unit_id' => $student->unit_id,
            'type' => $data['type'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reason' => $data['reason'] ?? null,
            'status' => 'PENDING',
        ]);

        return $this->successResponse(
            $leave->load(['student', 'unit']),
            'Pengajuan izin/cuti siswa berhasil dikirim',
            201
        );
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', 'in:APPROVED,REJECTED'],
        ]);

        $targetStatus = $data['status'] ?? 'APPROVED';

        return DB::transaction(function () use ($id, $targetStatus) {
            $leave = StudentLeave::with('student')->findOrFail($id);

            if ($leave->status !== 'PENDING') {
                return $this->errorResponse(
                    'Pengajuan izin/cuti sudah diproses sebelumnya',
                    'ALREADY_PROCESSED',
                    [],
                    409
                );
            }

            $leave->update([
                'status' => $targetStatus,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            if ($targetStatus === 'APPROVED') {
                $activePlacement = ClassroomStudent::query()
                    ->where('student_id', $leave->student_id)
                    ->where('status', 'ACTIVE')
                    ->first();

                if ($activePlacement) {
                    $period = CarbonPeriod::create($leave->start_date, $leave->end_date);
                    foreach ($period as $date) {
                        StudentAttendance::updateOrCreate(
                            [
                                'student_id' => $leave->student_id,
                                'classroom_id' => $activePlacement->classroom_id,
                                'schedule_id' => null,
                                'date' => $date->toDateString(),
                            ],
                            [
                                'status' => 'PERMIT',
                            ]
                        );
                    }
                }

                if ($leave->type === 'LEAVE' && $leave->student) {
                    $leave->student->update([
                        'status' => 'INACTIVE',
                        'status_reason' => 'Cuti: '.($leave->reason ?: '-'),
                        'status_changed_at' => $leave->start_date->toDateString(),
                    ]);
                }
            }

            return $this->successResponse(
                $leave->fresh(['student', 'unit', 'approver']),
                'Status pengajuan izin/cuti siswa berhasil diperbarui'
            );
        });
    }
}
