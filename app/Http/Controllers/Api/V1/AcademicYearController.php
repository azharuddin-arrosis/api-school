<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\AuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AcademicYearController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $requestedUnitId = $request->query('unit_id') ?: $request->header('X-Unit-Id');
        $user = Auth::guard('api')->user();
        $scopedUnitIds = $user
            ? app(AuthorizationService::class)->resolveScopedUnitFilter($user, $requestedUnitId ? (string) $requestedUnitId : null)
            : ($requestedUnitId ? [(string) $requestedUnitId] : null);

        $query = AcademicYear::with('unit')
            ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']))
            ->orderByDesc('is_active')
            ->orderByDesc('name');

        $items = $this->applyTableQuery(
            $query,
            $request,
            ['name', 'semester'],
            ['unit_id', 'name', 'semester', 'is_active']
        );

        return $this->paginatedResponse($items);
    }

    public function show(string $id): JsonResponse
    {
        $item = AcademicYear::with('unit')->findOrFail($id);

        return $this->successResponse($item, 'Detail tahun ajaran');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'name' => ['required', 'string', 'max:50'],
            'semester' => ['required', 'string', 'in:GANJIL,GENAP'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $item = DB::transaction(function () use ($data) {
            if (! empty($data['is_active'])) {
                AcademicYear::where('unit_id', $data['unit_id'])->update(['is_active' => false]);
            }

            return AcademicYear::create($data);
        });

        return $this->successResponse($item->load('unit'), 'Tahun ajaran berhasil ditambahkan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = AcademicYear::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'name' => ['sometimes', 'string', 'max:50'],
            'semester' => ['sometimes', 'string', 'in:GANJIL,GENAP'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($item, $data) {
            $targetUnitId = $data['unit_id'] ?? $item->unit_id;
            if (! empty($data['is_active'])) {
                AcademicYear::where('unit_id', $targetUnitId)
                    ->where('id', '!=', $item->id)
                    ->update(['is_active' => false]);
            }
            $item->update($data);
        });

        return $this->successResponse($item->load('unit'), 'Tahun ajaran berhasil diperbarui');
    }

    public function activate(string $id): JsonResponse
    {
        $item = AcademicYear::findOrFail($id);

        DB::transaction(function () use ($item) {
            AcademicYear::where('unit_id', $item->unit_id)->update(['is_active' => false]);
            $item->update(['is_active' => true]);
        });

        return $this->successResponse($item->fresh('unit'), 'Tahun ajaran berhasil diaktifkan');
    }

    public function destroy(string $id): JsonResponse
    {
        $item = AcademicYear::findOrFail($id);
        $item->delete();

        return $this->successResponse(null, 'Tahun ajaran berhasil dihapus');
    }
}
