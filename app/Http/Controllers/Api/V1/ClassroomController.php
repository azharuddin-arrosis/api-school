<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ConfigHelper;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Room;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Classroom::with(['unit', 'academicYear', 'homeroomTeacher', 'room'])
            ->withCount(['classroomStudents as active_students_count' => fn ($q) => $q->where('status', 'ACTIVE')])
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->string('academic_year_id')))
            ->orderByDesc('updated_at');

        $this->applyUnitScope($query, $request);

        $classrooms = $this->applyTableQuery(
            $query,
            $request,
            ['name', 'grade_level'],
            ['unit_id', 'academic_year_id', 'grade_level', 'name', 'homeroom_teacher_id']
        );

        return $this->paginatedResponse($classrooms);
    }

    public function show(string $id): JsonResponse
    {
        $classroom = Classroom::with([
            'unit',
            'academicYear',
            'homeroomTeacher',
            'room',
            'classroomStudents' => fn ($q) => $q->where('status', 'ACTIVE')->with('student'),
        ])->findOrFail($id);

        return $this->successResponse($classroom, 'Detail rombongan belajar');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['required', 'uuid', 'exists:academic_years,id'],
            'grade_level' => ['required', 'integer', 'between:1,13'],
            'name' => ['required', 'string', 'max:100'],
            'homeroom_teacher_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'room_id' => ['nullable', 'uuid', 'exists:rooms,id'],
        ]);

        if (! empty($data['room_id'])) {
            $room = Room::findOrFail($data['room_id']);
            if ($room->unit_id !== $data['unit_id']) {
                return $this->errorResponse('Ruangan harus berasal dari unit pendidikan yang sama.', 'UNIT_MISMATCH', [], 409);
            }
            $usedBy = Classroom::where('academic_year_id', $data['academic_year_id'])
                ->where('room_id', $data['room_id'])
                ->first();
            if ($usedBy) {
                return $this->errorResponse(
                    "Ruangan sudah digunakan oleh rombel {$usedBy->name} pada tahun ajaran yang sama.",
                    'ROOM_ALREADY_USED',
                    [],
                    409
                );
            }
        }

        if (! empty($data['homeroom_teacher_id'])) {
            $maxHomeroom = max(1, (int) ConfigHelper::get($data['unit_id'], 'max_homeroom_per_teacher', '1'));
            $currentCount = Classroom::where('academic_year_id', $data['academic_year_id'])
                ->where('homeroom_teacher_id', $data['homeroom_teacher_id'])
                ->count();
            if ($currentCount >= $maxHomeroom) {
                return $this->errorResponse(
                    "Pegawai ini sudah mencapai batas maksimal {$maxHomeroom} rombel sebagai wali kelas (konfigurasi unit).",
                    'HOMEROOM_LIMIT_EXCEEDED',
                    [],
                    409
                );
            }
        }

        $classroom = Classroom::create($data);

        return $this->successResponse($classroom->load(['unit', 'academicYear', 'homeroomTeacher', 'room']), 'Rombongan belajar berhasil ditambahkan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['sometimes', 'uuid', 'exists:academic_years,id'],
            'grade_level' => ['sometimes', 'integer', 'between:1,13'],
            'name' => ['sometimes', 'string', 'max:100'],
            'homeroom_teacher_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'room_id' => ['nullable', 'uuid', 'exists:rooms,id'],
        ]);

        $targetUnitId = $data['unit_id'] ?? $classroom->unit_id;
        $targetAcademicYearId = $data['academic_year_id'] ?? $classroom->academic_year_id;

        if (! empty($data['room_id'])) {
            $room = Room::findOrFail($data['room_id']);
            if ($room->unit_id !== $targetUnitId) {
                return $this->errorResponse('Ruangan harus berasal dari unit pendidikan yang sama.', 'UNIT_MISMATCH', [], 409);
            }
            $usedBy = Classroom::where('academic_year_id', $targetAcademicYearId)
                ->where('room_id', $data['room_id'])
                ->where('id', '!=', $classroom->id)
                ->first();
            if ($usedBy) {
                return $this->errorResponse(
                    "Ruangan sudah digunakan oleh rombel {$usedBy->name} pada tahun ajaran yang sama.",
                    'ROOM_ALREADY_USED',
                    [],
                    409
                );
            }
        }

        if (! empty($data['homeroom_teacher_id'])) {
            $maxHomeroom = max(1, (int) ConfigHelper::get($targetUnitId, 'max_homeroom_per_teacher', '1'));
            $currentCount = Classroom::where('academic_year_id', $targetAcademicYearId)
                ->where('homeroom_teacher_id', $data['homeroom_teacher_id'])
                ->where('id', '!=', $classroom->id)
                ->count();
            if ($currentCount >= $maxHomeroom) {
                return $this->errorResponse(
                    "Pegawai ini sudah mencapai batas maksimal {$maxHomeroom} rombel sebagai wali kelas (konfigurasi unit).",
                    'HOMEROOM_LIMIT_EXCEEDED',
                    [],
                    409
                );
            }
        }

        $classroom->update($data);

        return $this->successResponse($classroom->load(['unit', 'academicYear', 'homeroomTeacher', 'room']), 'Rombongan belajar berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);
        $classroom->delete();

        return $this->successResponse(null, 'Rombongan belajar berhasil dihapus');
    }
}
