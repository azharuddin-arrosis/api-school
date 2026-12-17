<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GradeMajor;
use App\Services\AuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GradeMajorController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $requestedUnitId = $request->query('unit_id') ?: $request->header('X-Unit-Id');
        $user = Auth::guard('api')->user();
        $scopedUnitIds = $user
            ? app(AuthorizationService::class)->resolveScopedUnitFilter($user, $requestedUnitId ? (string) $requestedUnitId : null)
            : ($requestedUnitId ? [(string) $requestedUnitId] : null);

        $query = GradeMajor::with('unit')
            ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']))
            ->orderByDesc('updated_at');

        $items = $this->applyTableQuery(
            $query,
            $request,
            ['grade_label', 'major_code', 'major_name'],
            ['unit_id', 'grade_level', 'grade_label', 'major_code', 'major_name', 'is_active']
        );

        return $this->paginatedResponse($items);
    }

    public function show(string $id): JsonResponse
    {
        $item = GradeMajor::with('unit')->findOrFail($id);

        return $this->successResponse($item, 'Detail tingkat & jurusan');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'grade_level' => ['required', 'integer', 'between:1,13'],
            'grade_label' => ['required', 'string', 'max:30'],
            'major_code' => ['nullable', 'string', 'max:30'],
            'major_name' => ['nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $item = GradeMajor::create($data);

        return $this->successResponse($item->load('unit'), 'Tingkat & jurusan berhasil ditambahkan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $item = GradeMajor::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'grade_level' => ['sometimes', 'integer', 'between:1,13'],
            'grade_label' => ['sometimes', 'string', 'max:30'],
            'major_code' => ['nullable', 'string', 'max:30'],
            'major_name' => ['nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $item->update($data);

        return $this->successResponse($item->load('unit'), 'Tingkat & jurusan berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $item = GradeMajor::findOrFail($id);
        $item->delete();

        return $this->successResponse(null, 'Tingkat & jurusan berhasil dihapus');
    }
}
