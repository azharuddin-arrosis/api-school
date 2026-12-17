<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeExtracurricular;
use App\Models\Extracurricular;
use App\Models\ExtracurricularAttendance;
use App\Models\ExtracurricularSession;
use App\Models\StudentExtracurricular;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExtracurricularController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Extracurricular::with(['unit', 'coaches.employee'])
            ->withCount(['coaches', 'students', 'sessions'])
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN)))
            ->orderBy('name');

        $this->applyUnitScope($query, $request);

        $items = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name'],
            ['unit_id', 'is_active', 'schedule_day']
        );

        return $this->paginatedResponse($items);
    }

    public function show(string $id): JsonResponse
    {
        $extra = Extracurricular::with([
            'unit',
            'coaches.employee',
            'students.student',
            'sessions.employee',
            'sessions.attendances.student',
        ])->findOrFail($id);

        return $this->successResponse($extra);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'schedule_day' => ['nullable', 'integer', 'min:1', 'max:7'],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $extra = Extracurricular::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->successResponse(
            $extra->load(['unit']),
            'Ekstrakurikuler berhasil ditambahkan',
            201
        );
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $extra = Extracurricular::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'code' => ['sometimes', 'string', 'max:30'],
            'name' => ['sometimes', 'string', 'max:150'],
            'schedule_day' => ['nullable', 'integer', 'min:1', 'max:7'],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $extra->update($data);

        return $this->successResponse($extra->fresh(['unit']), 'Ekstrakurikuler berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $extra = Extracurricular::findOrFail($id);
        $extra->delete();

        return $this->successResponse(null, 'Ekstrakurikuler berhasil dihapus');
    }

    public function assignCoach(Request $request, string $id): JsonResponse
    {
        $extra = Extracurricular::findOrFail($id);

        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'role' => ['sometimes', 'string', 'in:PEMBINA,PELATIH'],
            'honor_type' => ['sometimes', 'string', 'in:MONTHLY_FIXED,PER_SESSION'],
            'honor_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $coach = EmployeeExtracurricular::create([
            'extracurricular_id' => $extra->id,
            'employee_id' => $data['employee_id'],
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'role' => $data['role'] ?? 'PEMBINA',
            'honor_type' => $data['honor_type'] ?? 'PER_SESSION',
            'honor_amount' => $data['honor_amount'] ?? 0,
        ]);

        return $this->successResponse(
            $coach->load(['employee', 'academicYear']),
            'Pembina/pelatih ekstrakurikuler berhasil ditambahkan',
            201
        );
    }

    public function enrollStudent(Request $request, string $id): JsonResponse
    {
        $extra = Extracurricular::findOrFail($id);

        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'grade' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string'],
        ]);

        $enrollment = StudentExtracurricular::create([
            'extracurricular_id' => $extra->id,
            'student_id' => $data['student_id'],
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'grade' => $data['grade'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return $this->successResponse(
            $enrollment->load(['student', 'academicYear']),
            'Peserta ekstrakurikuler berhasil didaftarkan',
            201
        );
    }

    public function storeSession(Request $request, string $id): JsonResponse
    {
        $extra = Extracurricular::findOrFail($id);

        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'session_date' => ['required', 'date'],
            'topic' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:HELD,CANCELLED'],
            'attendances' => ['nullable', 'array'],
            'attendances.*.student_id' => ['required_with:attendances', 'uuid', 'exists:students,id'],
            'attendances.*.status' => ['required_with:attendances', 'string', 'in:PRESENT,SICK,PERMIT,ALPHA'],
        ]);

        $session = DB::transaction(function () use ($extra, $data) {
            $session = ExtracurricularSession::create([
                'extracurricular_id' => $extra->id,
                'employee_id' => $data['employee_id'],
                'session_date' => $data['session_date'],
                'topic' => $data['topic'] ?? null,
                'status' => $data['status'] ?? 'HELD',
            ]);

            if (! empty($data['attendances'])) {
                foreach ($data['attendances'] as $row) {
                    ExtracurricularAttendance::create([
                        'session_id' => $session->id,
                        'student_id' => $row['student_id'],
                        'status' => $row['status'],
                    ]);
                }
            }

            return $session;
        });

        return $this->successResponse(
            $session->load(['employee', 'attendances.student']),
            'Sesi & presensi ekstrakurikuler berhasil dicatat',
            201
        );
    }
}
