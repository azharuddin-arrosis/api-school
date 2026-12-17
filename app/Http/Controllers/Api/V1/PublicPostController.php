<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PublicPost;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PublicPostController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        $query = PublicPost::query()->with('unit:id,name,code');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('unit_id')) {
            $query->where('unit_id', (string) $request->query('unit_id'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'LIKE', "%{$search}%")
                    ->orWhere('excerpt', 'LIKE', "%{$search}%");
            });
        }

        $paginator = $query
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->paginatedResponse($paginator, 'OK');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'excerpt' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'cover_image_url' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:draft,published'],
            'published_at' => ['nullable', 'date'],
        ]);

        $data['category'] = $data['category'] ?? 'berita';
        $data['status'] = $data['status'] ?? 'draft';
        $data['slug'] = $this->generateUniqueSlug($data['slug'] ?: $data['title']);
        $data['created_by'] = Auth::guard('api')->id();

        if ($data['status'] === 'published' && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $post = PublicPost::create($data);
        $post->load('unit:id,name,code');

        return $this->successResponse($post, 'Artikel berhasil dibuat', 201);
    }

    public function show(string $id): JsonResponse
    {
        $post = PublicPost::query()->with('unit:id,name,code')->find($id);
        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        return $this->successResponse($post, 'OK');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $post = PublicPost::query()->find($id);
        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'excerpt' => ['nullable', 'string'],
            'content' => ['sometimes', 'required', 'string'],
            'cover_image_url' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:draft,published'],
            'published_at' => ['nullable', 'date'],
        ]);

        $titleForSlug = $data['title'] ?? $post->title;
        if (array_key_exists('slug', $data)) {
            $rawSlug = trim((string) $data['slug']);
            $data['slug'] = $this->generateUniqueSlug($rawSlug !== '' ? $rawSlug : $titleForSlug, $post->id);
        }

        $targetStatus = $data['status'] ?? $post->status;
        if ($targetStatus === 'published' && empty($data['published_at']) && empty($post->published_at)) {
            $data['published_at'] = now();
        }

        $post->update($data);
        $post->load('unit:id,name,code');

        return $this->successResponse($post, 'Artikel berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $post = PublicPost::query()->find($id);
        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        $post->delete();

        return $this->successResponse(null, 'Artikel berhasil dihapus');
    }

    private function generateUniqueSlug(string $source, ?string $ignoreId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'artikel';
        }

        $slug = $base;
        $counter = 1;

        while (
            PublicPost::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
