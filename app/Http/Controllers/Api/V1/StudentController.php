<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ClassroomStudent;
use App\Models\Invoice;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentExtracurricular;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    use ApiResponse;

    public function summary(Request $request): JsonResponse
    {
        $base = Student::query();
        $this->applyUnitScope($base, $request);

        $counts = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = (int) $counts->sum();

        return $this->successResponse([
            'total' => $total,
            'active' => (int) ($counts['ACTIVE'] ?? 0),
            'prospective' => (int) ($counts['PROSPECTIVE'] ?? 0),
            'inactive' => (int) ($counts['INACTIVE'] ?? 0),
            'transferred_out' => (int) ($counts['TRANSFERRED_OUT'] ?? 0),
            'graduated' => (int) ($counts['GRADUATED'] ?? 0),
            'dropped' => (int) ($counts['DROPPED'] ?? 0),
        ], 'Ringkasan status siswa');
    }

    public function index(Request $request): JsonResponse
    {
        $query = Student::with([
            'unit',
            'classroomPlacements' => fn ($q) => $q->where('status', 'ACTIVE')->with('classroom.homeroomTeacher'),
        ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('entry_type'), fn ($q) => $q->where('entry_type', $request->string('entry_type')))
            ->when($request->filled('classroom_id'), function ($q) use ($request) {
                $q->whereHas('classroomPlacements', fn ($sub) => $sub->where('status', 'ACTIVE')->where('classroom_id', $request->string('classroom_id')));
            })
            ->orderByDesc('updated_at');

        $this->applyUnitScope($query, $request);

        $students = $this->applyTableQuery(
            $query,
            $request,
            ['nis', 'nisn', 'full_name', 'status', 'entry_type', 'origin_school', 'parent_phone', 'parent_email'],
            ['unit_id', 'nis', 'nisn', 'full_name', 'status', 'entry_type', 'parent_phone', 'parent_email']
        );

        return $this->paginatedResponse($students);
    }

    public function show(string $id): JsonResponse
    {
        $student = Student::with([
            'unit',
            'classroomPlacements' => fn ($q) => $q->orderByDesc('created_at')->with([
                'classroom.homeroomTeacher',
                'academicYear',
            ]),
            'reportCards' => fn ($q) => $q->orderByDesc('created_at')->with(['classroom', 'academicYear']),
        ])->findOrFail($id);

        $activePlacement = $student->classroomPlacements->firstWhere('status', 'ACTIVE');
        $activeClassroom = $activePlacement?->classroom;

        $schedules = $activeClassroom
            ? Schedule::with(['subject', 'teacher', 'room'])
                ->where('classroom_id', $activeClassroom->id)
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get()
            : collect();

        $attendanceCounts = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->when($activeClassroom, fn ($q) => $q->where('classroom_id', $activeClassroom->id))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendanceSummary = [
            'PRESENT' => (int) ($attendanceCounts['PRESENT'] ?? 0),
            'SICK' => (int) ($attendanceCounts['SICK'] ?? 0),
            'PERMIT' => (int) ($attendanceCounts['PERMIT'] ?? 0),
            'ALPHA' => (int) ($attendanceCounts['ALPHA'] ?? 0),
        ];

        $latestReportCard = $student->reportCards->first();
        $invoices = Invoice::where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->get();
        $extracurricularEnrollments = StudentExtracurricular::with(['extracurricular', 'academicYear'])
            ->where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->get();

        $payload = array_merge($student->toArray(), [
            'active_classroom' => $activeClassroom,
            'active_placement' => $activePlacement,
            'schedules' => $schedules,
            'attendance_summary' => $attendanceSummary,
            'extracurriculars' => $latestReportCard?->extracurricular_summary ?? [],
            'extracurricular_enrollments' => $extracurricularEnrollments,
            'invoices' => $invoices,
        ]);

        return $this->successResponse($payload, 'Detail profil siswa');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'nis' => ['nullable', 'string', 'max:30', 'unique:students,nis'],
            'nisn' => ['nullable', 'string', 'max:30'],
            'full_name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:PROSPECTIVE,ACTIVE,INACTIVE,TRANSFERRED_OUT,GRADUATED,DROPPED'],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'status_changed_at' => ['nullable', 'date'],
            'entry_type' => ['sometimes', 'string', 'in:PPDB_INDEN,PPDB_REGULAR,MUTATION_IN'],
            'origin_school' => ['nullable', 'string', 'max:255'],
            'mutation_letter_no' => ['nullable', 'string', 'max:100'],
            'mutation_date' => ['nullable', 'date'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'parent_email' => ['nullable', 'email'],
        ]);

        $data['entry_type'] = $data['entry_type'] ?? 'PPDB_REGULAR';
        $data['status'] = $data['status'] ?? 'ACTIVE';

        if ($data['status'] !== 'PROSPECTIVE' && empty($data['nis'])) {
            $data['nis'] = 'NIS-'.date('Y').'-'.strtoupper(substr(uniqid(), -5));
        }

        $student = Student::create($data);

        return $this->successResponse($student->load('unit'), 'Data siswa berhasil disimpan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'nis' => ['nullable', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($student->id)],
            'nisn' => ['nullable', 'string', 'max:30'],
            'full_name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:PROSPECTIVE,ACTIVE,INACTIVE,TRANSFERRED_OUT,GRADUATED,DROPPED'],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'status_changed_at' => ['nullable', 'date'],
            'entry_type' => ['sometimes', 'string', 'in:PPDB_INDEN,PPDB_REGULAR,MUTATION_IN'],
            'origin_school' => ['nullable', 'string', 'max:255'],
            'mutation_letter_no' => ['nullable', 'string', 'max:100'],
            'mutation_date' => ['nullable', 'date'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'parent_email' => ['nullable', 'email'],
        ]);

        DB::transaction(function () use ($student, $data) {
            $student->update($data);
            if (isset($data['status']) && in_array($data['status'], ['INACTIVE', 'TRANSFERRED_OUT', 'GRADUATED', 'DROPPED'], true)) {
                $placementStatus = match ($data['status']) {
                    'TRANSFERRED_OUT' => 'TRANSFERRED',
                    'GRADUATED' => 'GRADUATED',
                    default => 'INACTIVE',
                };
                ClassroomStudent::where('student_id', $student->id)
                    ->where('status', 'ACTIVE')
                    ->update(['status' => $placementStatus]);
            }
        });

        return $this->successResponse($student->load('unit'), 'Data siswa berhasil diperbarui');
    }

    public function changeStatus(Request $request, string $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:PROSPECTIVE,ACTIVE,INACTIVE,TRANSFERRED_OUT,GRADUATED,DROPPED'],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'status_changed_at' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($student, $data) {
            $student->update([
                'status' => $data['status'],
                'status_reason' => $data['status_reason'] ?? null,
                'status_changed_at' => $data['status_changed_at'] ?? now()->toDateString(),
            ]);

            if (in_array($data['status'], ['INACTIVE', 'TRANSFERRED_OUT', 'GRADUATED', 'DROPPED'], true)) {
                $placementStatus = match ($data['status']) {
                    'TRANSFERRED_OUT' => 'TRANSFERRED',
                    'GRADUATED' => 'GRADUATED',
                    default => 'INACTIVE',
                };
                ClassroomStudent::where('student_id', $student->id)
                    ->where('status', 'ACTIVE')
                    ->update(['status' => $placementStatus]);
            }
        });

        return $this->successResponse($student->fresh('unit'), 'Status siswa berhasil diperbarui');
    }

    public function assignClassroom(Request $request, string $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        $data = $request->validate([
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'max:20'],
            'status' => ['sometimes', 'string', 'in:ACTIVE,PROMOTED,GRADUATED,TRANSFERRED'],
        ]);

        $classroom = Classroom::findOrFail($data['classroom_id']);
        if ($classroom->unit_id !== $student->unit_id) {
            return $this->errorResponse(
                'Kelas yang dipilih harus sesuai dengan unit pendidikan siswa.',
                'UNIT_MISMATCH',
                [],
                409
            );
        }
        $academicYearId = $data['academic_year_id'] ?? $classroom->academic_year_id;
        $status = $data['status'] ?? 'ACTIVE';

        if ($status === 'ACTIVE') {
            ClassroomStudent::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $academicYearId)
                ->where('status', 'ACTIVE')
                ->when(! empty($data['semester']), fn ($q) => $q->where('semester', $data['semester']))
                ->update(['status' => 'TRANSFERRED']);
        }

        $placement = ClassroomStudent::create([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'academic_year_id' => $academicYearId,
            'semester' => $data['semester'] ?? null,
            'status' => $status,
        ]);

        return $this->successResponse(
            $placement->load(['classroom.homeroomTeacher', 'student', 'academicYear']),
            'Penempatan kelas siswa berhasil disimpan',
            201
        );
    }

    public function bulkPlacement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['uuid', 'exists:students,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'max:20'],
        ]);

        return DB::transaction(function () use ($data) {
            $classroom = Classroom::findOrFail($data['classroom_id']);
            $students = Student::whereIn('id', $data['student_ids'])->get();

            foreach ($students as $student) {
                if ($student->unit_id !== $classroom->unit_id) {
                    return $this->errorResponse(
                        'Semua siswa harus berasal dari unit yang sama dengan kelas tujuan.',
                        'UNIT_MISMATCH',
                        ['student_id' => [$student->id]],
                        409
                    );
                }
            }

            $academicYearId = $data['academic_year_id'] ?? $classroom->academic_year_id;

            foreach ($students as $student) {
                if ($student->status === 'PROSPECTIVE') {
                    $student->update([
                        'status' => 'ACTIVE',
                        'nis' => $student->nis ?: ('NIS-'.date('Y').'-'.strtoupper(substr(uniqid(), -5))),
                    ]);
                }

                ClassroomStudent::query()
                    ->where('student_id', $student->id)
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', 'ACTIVE')
                    ->when(! empty($data['semester']), fn ($q) => $q->where('semester', $data['semester']))
                    ->update(['status' => 'TRANSFERRED']);

                ClassroomStudent::create([
                    'classroom_id' => $classroom->id,
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYearId,
                    'semester' => $data['semester'] ?? null,
                    'status' => 'ACTIVE',
                ]);
            }

            return $this->successResponse(
                ['placed_count' => $students->count(), 'classroom' => $classroom],
                'Penempatan kelas massal berhasil'
            );
        });
    }

    public function bulkDistribute(Request $request): JsonResponse
    {
        $data = $request->validate([
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.student_id' => ['required', 'uuid', 'exists:students,id'],
            'assignments.*.classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
        ]);

        $studentIds = collect($data['assignments'])->pluck('student_id')->unique()->values();
        $classroomIds = collect($data['assignments'])->pluck('classroom_id')->unique()->values();

        $students = Student::whereIn('id', $studentIds)->get()->keyBy('id');
        $classrooms = Classroom::whereIn('id', $classroomIds)->get()->keyBy('id');

        foreach ($data['assignments'] as $item) {
            $stu = $students->get($item['student_id']);
            $cls = $classrooms->get($item['classroom_id']);
            if (! $stu || ! $cls || $stu->unit_id !== $cls->unit_id) {
                return $this->errorResponse(
                    'Semua siswa harus ditempatkan ke kelas pada unit pendidikan yang sama.',
                    'UNIT_MISMATCH',
                    [],
                    409
                );
            }
        }

        DB::transaction(function () use ($data, $students, $classrooms) {
            foreach ($data['assignments'] as $item) {
                $stu = $students->get($item['student_id']);
                $cls = $classrooms->get($item['classroom_id']);

                if ($stu->status === 'PROSPECTIVE') {
                    $stu->update([
                        'status' => 'ACTIVE',
                        'nis' => $stu->nis ?: ('NIS-'.date('Y').'-'.strtoupper(substr(uniqid(), -5))),
                        'status_reason' => null,
                        'status_changed_at' => now()->toDateString(),
                    ]);
                }

                ClassroomStudent::where('student_id', $stu->id)
                    ->where('academic_year_id', $cls->academic_year_id)
                    ->where('status', 'ACTIVE')
                    ->update(['status' => 'TRANSFERRED']);

                ClassroomStudent::create([
                    'classroom_id' => $cls->id,
                    'student_id' => $stu->id,
                    'academic_year_id' => $cls->academic_year_id,
                    'status' => 'ACTIVE',
                ]);
            }
        });

        return $this->successResponse([
            'placed_count' => count($data['assignments']),
        ], 'Distribusi & aktivasi kelas berhasil disimpan');
    }
}
