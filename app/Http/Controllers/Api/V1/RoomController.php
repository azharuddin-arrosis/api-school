<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Room::with('unit')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->orderByDesc('updated_at');

        $this->applyUnitScope($query, $request);

        $rooms = $this->applyTableQuery(
            $query,
            $request,
            ['building', 'code', 'name', 'type'],
            ['unit_id', 'building', 'code', 'name', 'type']
        );

        return $this->paginatedResponse($rooms);
    }

    public function show(string $id): JsonResponse
    {
        $room = Room::with('unit')->findOrFail($id);

        return $this->successResponse($room, 'Detail ruangan');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'building' => ['nullable', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'max:30'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
        ]);

        $room = Room::create($data);

        return $this->successResponse($room->load('unit'), 'Ruangan berhasil ditambahkan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $room = Room::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'building' => ['nullable', 'string', 'max:100'],
            'code' => ['sometimes', 'string', 'max:30'],
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'max:30'],
            'capacity' => ['sometimes', 'integer', 'min:1'],
        ]);

        $room->update($data);

        return $this->successResponse($room->load('unit'), 'Ruangan berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $room = Room::findOrFail($id);
        $room->delete();

        return $this->successResponse(null, 'Ruangan berhasil dihapus');
    }
}
