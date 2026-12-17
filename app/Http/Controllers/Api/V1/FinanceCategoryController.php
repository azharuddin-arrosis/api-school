<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinanceCategory;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceCategoryController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = FinanceCategory::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('type')
            ->orderBy('code');

        $categories = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name'],
            ['type', 'is_system', 'is_active']
        );

        return $this->paginatedResponse($categories);
    }

    public function show(string $id): JsonResponse
    {
        $category = FinanceCategory::findOrFail($id);

        return $this->successResponse($category, 'Detail kategori keuangan');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:finance_categories,code'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', 'in:INCOME,EXPENSE'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = FinanceCategory::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => $data['type'],
            'is_system' => false,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->successResponse($category, 'Kategori keuangan berhasil dibuat', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $category = FinanceCategory::findOrFail($id);

        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:40', Rule::unique('finance_categories', 'code')->ignore($category->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'type' => ['sometimes', 'string', 'in:INCOME,EXPENSE'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['type']) && $data['type'] !== $category->type && ($category->is_system || $category->transactions()->exists())) {
            return $this->errorResponse(
                'Tipe kategori tidak dapat diubah karena sudah digunakan atau merupakan kategori sistem.',
                'CATEGORY_IN_USE',
                [],
                409
            );
        }

        $category->update($data);

        return $this->successResponse($category->fresh(), 'Kategori keuangan berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $category = FinanceCategory::findOrFail($id);

        if ($category->is_system) {
            return $this->errorResponse(
                'Kategori sistem tidak dapat dihapus.',
                'CATEGORY_SYSTEM_LOCKED',
                [],
                409
            );
        }

        if ($category->transactions()->exists()) {
            return $this->errorResponse(
                'Kategori tidak dapat dihapus karena sudah digunakan dalam transaksi.',
                'CATEGORY_IN_USE',
                [],
                409
            );
        }

        $category->delete();

        return $this->successResponse(null, 'Kategori keuangan berhasil dihapus');
    }
}
