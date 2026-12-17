<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeTeachingAssignment;
use App\Models\StudentAttendance;
use App\Models\TeachingSession;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeachingSessionController extends Controller
{
    use ApiResponse;

    public function assignments(Request $request): JsonResponse
    {
        $query = EmployeeTeachingAssignment::with(['employee', 'unit', 'academicYear', 'subject', 'classroom'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->string('employee_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->string('subject_id')))
            ->when($request->filled('classroom_id'), fn ($q) => $q->where('classroom_id', $request->string('classroom_id')))
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->string('academic_year_id')))
            ->orderByDesc('created_at');

        $this->applyUnitScope($query, $request);

        $assignments = $this->applyTableQuery(
            $query,
            $request,
            ['notes'],
            ['employee_id', 'unit_id', 'subject_id', 'classroom_id', 'academic_year_id']
        );

        return $this->paginatedResponse($assignments);
    }

    public function storeAssignment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'classroom_id' => ['nullable', 'uuid', 'exists:classrooms,id'],
            'hours_per_week' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $assignment = EmployeeTeachingAssignment::create([
            'employee_id' => $data['employee_id'],
            'unit_id' => $data['unit_id'],
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'subject_id' => $data['subject_id'],
            'classroom_id' => $data['classroom_id'] ?? null,
            'hours_per_week' => $data['hours_per_week'] ?? 2,
            'notes' => $data['notes'] ?? null,
        ]);

        return $this->successResponse(
            $assignment->load(['employee', 'unit', 'academicYear', 'subject', 'classroom']),
            'Beban mengajar berhasil disimpan',
            201
        );
    }

    public function sessions(Request $request): JsonResponse
    {
        $query = TeachingSession::with(['schedule', 'employee', 'classroom', 'subject'])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->string('employee_id')))
            ->when($request->filled('classroom_id'), fn ($q) => $q->where('classroom_id', $request->string('classroom_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->string('subject_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('session_date'), fn ($q) => $q->whereDate('session_date', $request->string('session_date')))
            ->orderByDesc('session_date')
            ->orderByDesc('created_at');

        $sessions = $this->applyTableQuery(
            $query,
            $request,
            ['topic', 'status'],
            ['employee_id', 'classroom_id', 'subject_id', 'status', 'session_date']
        );

        return $this->paginatedResponse($sessions);
    }

    public function storeSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'schedule_id' => ['nullable', 'uuid', 'exists:schedules,id'],
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'session_date' => ['required', 'date'],
            'jp_count' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'topic' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:TAUGHT,SUBSTITUTE,CANCELLED'],
            'student_attendances' => ['nullable', 'array'],
            'student_attendances.*.student_id' => ['required_with:student_attendances', 'uuid', 'exists:students,id'],
            'student_attendances.*.status' => ['required_with:student_attendances', 'string', 'in:PRESENT,SICK,PERMIT,ALPHA'],
        ]);

        $session = DB::transaction(function () use ($data) {
            $session = TeachingSession::create([
                'schedule_id' => $data['schedule_id'] ?? null,
                'employee_id' => $data['employee_id'],
                'classroom_id' => $data['classroom_id'],
                'subject_id' => $data['subject_id'],
                'session_date' => $data['session_date'],
                'jp_count' => $data['jp_count'] ?? 2,
                'topic' => $data['topic'] ?? null,
                'status' => $data['status'] ?? 'TAUGHT',
            ]);

            if (! empty($data['student_attendances'])) {
                foreach ($data['student_attendances'] as $row) {
                    $existing = StudentAttendance::where('student_id', $row['student_id'])
                        ->where('classroom_id', $data['classroom_id'])
                        ->whereDate('date', $data['session_date'])
                        ->when(
                            ! empty($data['schedule_id']),
                            fn ($q) => $q->where('schedule_id', $data['schedule_id']),
                            fn ($q) => $q->whereNull('schedule_id')
                        )
                        ->first();

                    if ($existing) {
                        $existing->update(['status' => $row['status']]);
                    } else {
                        StudentAttendance::create([
                            'student_id' => $row['student_id'],
                            'classroom_id' => $data['classroom_id'],
                            'schedule_id' => $data['schedule_id'] ?? null,
                            'date' => $data['session_date'],
                            'status' => $row['status'],
                        ]);
                    }
                }
            }

            return $session;
        });

        return $this->successResponse(
            $session->load(['schedule', 'employee', 'classroom', 'subject']),
            'Jurnal & presensi mengajar berhasil dicatat',
            201
        );
    }
}
