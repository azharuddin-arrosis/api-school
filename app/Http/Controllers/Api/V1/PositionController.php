<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Position;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PositionController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Position::with('parent')
            ->when($request->filled('scope'), fn ($q) => $q->where('scope', $request->string('scope')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->orderBy('level')
            ->orderBy('name');

        $positions = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name', 'scope', 'category'],
            ['code', 'name', 'scope', 'category', 'level', 'is_active']
        );

        return $this->paginatedResponse($positions);
    }

    public function tree(): JsonResponse
    {
        $positions = Position::query()
            ->where('is_active', true)
            ->orderBy('level')
            ->orderBy('name')
            ->get();

        $nodes = [];
        foreach ($positions as $position) {
            $item = $position->toArray();
            $item['children'] = [];
            $nodes[$position->id] = $item;
        }

        $tree = [];
        foreach ($nodes as $id => &$node) {
            $parentId = $node['parent_id'] ?? null;
            if ($parentId && isset($nodes[$parentId])) {
                $nodes[$parentId]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);

        return $this->successResponse($tree);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:positions,code'],
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'uuid', 'exists:positions,id'],
            'level' => ['sometimes', 'integer', 'min:1', 'max:255'],
            'scope' => ['sometimes', 'string', 'in:YAYASAN,UNIT'],
            'category' => ['sometimes', 'string', 'in:TEACHER,STAFF,STRUCTURAL'],
            'default_allowance' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['parent_id']) && ! $request->filled('level')) {
            $parent = Position::find($data['parent_id']);
            $data['level'] = $parent ? $parent->level + 1 : 1;
        } elseif (! $request->filled('level')) {
            $data['level'] = 1;
        }

        $position = Position::create($data);

        return $this->successResponse($position->load('parent'), 'Jabatan berhasil ditambahkan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $position = Position::findOrFail($id);

        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:50', 'unique:positions,code,'.$position->id],
            'name' => ['sometimes', 'string', 'max:150'],
            'parent_id' => ['nullable', 'uuid', 'exists:positions,id'],
            'level' => ['sometimes', 'integer', 'min:1', 'max:255'],
            'scope' => ['sometimes', 'string', 'in:YAYASAN,UNIT'],
            'category' => ['sometimes', 'string', 'in:TEACHER,STAFF,STRUCTURAL'],
            'default_allowance' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            if ($this->wouldCreateCycle($position->id, $data['parent_id'])) {
                return $this->errorResponse(
                    'Atasan jabatan tidak boleh dirinya sendiri atau bawahannya.',
                    'CIRCULAR_HIERARCHY',
                    [],
                    409
                );
            }

            if (! $request->filled('level')) {
                $parent = Position::find($data['parent_id']);
                $data['level'] = $parent ? $parent->level + 1 : 1;
            }
        } elseif (array_key_exists('parent_id', $data) && $data['parent_id'] === null && ! $request->filled('level')) {
            $data['level'] = 1;
        }

        $position->update($data);

        return $this->successResponse($position->fresh('parent'), 'Jabatan berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $position = Position::findOrFail($id);

        if ($position->children()->exists() || $position->employees()->exists()) {
            return $this->errorResponse(
                'Jabatan tidak dapat dihapus karena masih memiliki sub-jabatan atau pegawai.',
                'POSITION_IN_USE',
                [],
                409
            );
        }

        $position->delete();

        return $this->successResponse(null, 'Jabatan berhasil dihapus');
    }

    private function wouldCreateCycle(string $positionId, string $candidateParentId): bool
    {
        if ($positionId === $candidateParentId) {
            return true;
        }

        $visited = [$positionId => true];
        $currentId = $candidateParentId;

        while ($currentId !== null) {
            if (isset($visited[$currentId])) {
                return true;
            }
            $visited[$currentId] = true;
            $currentId = Position::where('id', $currentId)->value('parent_id');
        }

        return false;
    }
}
