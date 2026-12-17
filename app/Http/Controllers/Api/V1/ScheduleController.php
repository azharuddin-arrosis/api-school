<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Schedule::with(['classroom', 'subject', 'teacher', 'room'])
            ->when($request->filled('classroom_id'), fn ($q) => $q->where('classroom_id', $request->string('classroom_id')))
            ->when($request->filled('teacher_id'), fn ($q) => $q->where('teacher_id', $request->string('teacher_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->string('subject_id')))
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->string('academic_year_id')));

        $schedules = $this->applyTableQuery(
            $query,
            $request,
            ['day_of_week', 'start_time', 'end_time'],
            ['classroom_id', 'subject_id', 'teacher_id', 'room_id', 'academic_year_id', 'semester', 'day_of_week', 'start_time', 'end_time']
        );

        return $this->paginatedResponse($schedules);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'classroom_id' => ['required', 'uuid', 'exists:classrooms,id'],
            'subject_id' => ['required', 'uuid', 'exists:subjects,id'],
            'teacher_id' => ['required', 'uuid', 'exists:employees,id'],
            'room_id' => ['nullable', 'uuid', 'exists:rooms,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'semester' => ['nullable', 'string', 'max:20'],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);

        // 1 teacher can teach multiple subjects & 1 subject can be taught by different teachers per classroom,
        // as long as there is no time overlap for the same teacher, classroom, or room.
        $conflict = Schedule::query()
            ->where('day_of_week', $data['day_of_week'])
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when(! empty($data['academic_year_id']), fn ($q) => $q->where('academic_year_id', $data['academic_year_id']))
            ->where(function ($q) use ($data) {
                $q->where('teacher_id', $data['teacher_id'])
                    ->orWhere('classroom_id', $data['classroom_id']);
                if (! empty($data['room_id'])) {
                    $q->orWhere('room_id', $data['room_id']);
                }
            })
            ->first();

        if ($conflict) {
            return $this->errorResponse(
                'Jadwal bentrok dengan jadwal lain',
                'SCHEDULE_CONFLICT',
                [['field' => 'time', 'issue' => 'Guru, kelas, atau ruangan sudah terpakai pada jam tersebut']],
                409
            );
        }

        $schedule = Schedule::create($data);

        return $this->successResponse(
            $schedule->load(['classroom', 'subject', 'teacher', 'room']),
            'Jadwal berhasil dibuat',
            201
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $schedule = Schedule::findOrFail($id);
        $schedule->delete();

        return $this->successResponse(null, 'Jadwal berhasil dihapus');
    }
}
