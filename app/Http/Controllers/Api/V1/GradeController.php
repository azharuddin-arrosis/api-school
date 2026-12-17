<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReportCard;
use App\Models\StudentAttendance;
use App\Models\StudentGrade;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GradeController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = StudentGrade::query()
            ->when($request->filled('classroom_id'), fn ($q) => $q->where('classroom_id', $request->string('classroom_id')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->string('student_id')));

        $grades = $this->applyTableQuery(
            $query,
            $request,
            ['component_name', 'description', 'teacher_summary'],
            ['student_id', 'classroom_id', 'subject_id', 'component_name', 'score']
        );

        return $this->paginatedResponse($grades);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'component_name' => ['sometimes', 'string', 'max:50'],
            'score' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'teacher_summary' => ['nullable', 'string'],
        ]);

        $grade = StudentGrade::create($data);

        return $this->successResponse($grade, 'Nilai berhasil disimpan', 201);
    }

    public function reportCards(Request $request): JsonResponse
    {
        $query = ReportCard::with(['student', 'classroom', 'academicYear'])
            ->when($request->filled('classroom_id'), fn ($q) => $q->where('classroom_id', $request->string('classroom_id')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->string('student_id')));

        $reportCards = $this->applyTableQuery(
            $query,
            $request,
            ['status', 'homeroom_summary'],
            ['student_id', 'classroom_id', 'academic_year_id', 'status']
        );

        return $this->paginatedResponse($reportCards);
    }

    public function generateReportCard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'academic_year_id' => ['required', 'uuid', 'exists:academic_years,id'],
            'homeroom_summary' => ['nullable', 'string'],
            'extracurricular_summary' => ['nullable', 'array'],
        ]);

        $existing = ReportCard::query()
            ->where('student_id', $data['student_id'])
            ->where('classroom_id', $data['classroom_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->first();

        if ($existing && $existing->status === 'FINAL') {
            return $this->errorResponse(
                'Rapor berstatus FINAL tidak dapat diubah ulang.',
                'REPORT_CARD_LOCKED',
                [],
                409
            );
        }

        $attendanceCounts = StudentAttendance::query()
            ->where('student_id', $data['student_id'])
            ->where('classroom_id', $data['classroom_id'])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendanceSummary = [
            'PRESENT' => (int) ($attendanceCounts['PRESENT'] ?? 0),
            'SICK' => (int) ($attendanceCounts['SICK'] ?? 0),
            'PERMIT' => (int) ($attendanceCounts['PERMIT'] ?? 0),
            'ALPHA' => (int) ($attendanceCounts['ALPHA'] ?? 0),
        ];

        $grades = StudentGrade::with('subject')
            ->where('student_id', $data['student_id'])
            ->where('classroom_id', $data['classroom_id'])
            ->get();

        $reportCard = ReportCard::updateOrCreate(
            [
                'student_id' => $data['student_id'],
                'classroom_id' => $data['classroom_id'],
                'academic_year_id' => $data['academic_year_id'],
            ],
            [
                'status' => 'DRAFT',
                'attendance_summary' => $attendanceSummary,
                'extracurricular_summary' => $data['extracurricular_summary'] ?? ($existing?->extracurricular_summary ?? []),
                'homeroom_summary' => $data['homeroom_summary'] ?? $existing?->homeroom_summary,
            ]
        );

        $payload = array_merge($reportCard->load(['student', 'classroom', 'academicYear'])->toArray(), [
            'grades' => $grades,
        ]);

        return $this->successResponse(
            $payload,
            'Rapor berhasil digenerate',
            $reportCard->wasRecentlyCreated ? 201 : 200
        );
    }

    public function approveReportCard(string $id): JsonResponse
    {
        $reportCard = ReportCard::findOrFail($id);
        $reportCard->update([
            'status' => 'FINAL',
            'approved_by' => Auth::guard('api')->id(),
        ]);

        return $this->successResponse($reportCard, 'Rapor berhasil divalidasi');
    }
}
