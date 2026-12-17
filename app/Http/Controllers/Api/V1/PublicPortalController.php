<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InstitutionProfile;
use App\Models\LandingSetting;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\PublicPost;
use App\Models\PublicPostComment;
use App\Models\Unit;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PublicPortalController extends Controller
{
    use ApiResponse;

    public function home(): JsonResponse
    {
        $institution = InstitutionProfile::query()->first();
        $landingSettings = LandingSetting::query()->first();

        $units = Unit::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'level_type', 'accreditation', 'address'])
            ->map(function (Unit $unit) {
                return [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'code' => $unit->code,
                    'level' => $unit->level_type,
                    'level_type' => $unit->level_type,
                    'accreditation' => $unit->accreditation,
                    'address' => $unit->address,
                ];
            });

        $today = Carbon::today()->toDateString();
        $activeWaves = PpdbWave::query()
            ->with([
                'unit:id,name,code,level_type',
                'academicYear:id,name',
            ])
            ->withCount('applicants')
            ->where('is_active', true)
            ->where(function ($query) use ($today) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today);
            })
            ->orderBy('start_date')
            ->orderBy('name')
            ->get()
            ->map(function (PpdbWave $wave) {
                $item = $wave->toArray();
                $item['remaining_quota'] = max(0, (int) $wave->quota - (int) $wave->applicants_count);
                $item['is_full'] = (int) $wave->applicants_count >= (int) $wave->quota;

                return $item;
            });

        $latestPosts = PublicPost::query()
            ->with('unit:id,name,code')
            ->where('status', 'published')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        return $this->successResponse([
            'institution' => $institution,
            'landing_settings' => $landingSettings,
            'units' => $units,
            'active_waves' => $activeWaves,
            'latest_posts' => $latestPosts,
        ], 'OK');
    }

    public function posts(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);

        $query = PublicPost::query()
            ->with('unit:id,name,code')
            ->where('status', 'published');

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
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

    public function showPost(string $slug): JsonResponse
    {
        $post = PublicPost::query()
            ->with('unit:id,name,code')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        $post->increment('views_count');
        $post->refresh();

        $relatedPosts = PublicPost::query()
            ->with('unit:id,name,code')
            ->where('status', 'published')
            ->where('id', '!=', $post->id)
            ->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$post->category])
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(4)
            ->get();

        $comments = $post->comments()
            ->where('is_approved', true)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return $this->successResponse(array_merge($post->toArray(), [
            'related_posts' => $relatedPosts,
            'comments' => $comments,
        ]), 'OK');
    }

    public function likePost(Request $request, string $slug): JsonResponse
    {
        $post = PublicPost::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        if ($request->input('action') === 'unlike') {
            DB::table('public_posts')
                ->where('id', $post->id)
                ->where('likes_count', '>', 0)
                ->decrement('likes_count');
        } else {
            DB::table('public_posts')
                ->where('id', $post->id)
                ->increment('likes_count');
        }

        $post->refresh();

        return $this->successResponse([
            'likes_count' => (int) $post->likes_count,
        ], 'OK');
    }

    public function storeComment(Request $request, string $slug): JsonResponse
    {
        $post = PublicPost::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (! $post) {
            return $this->errorResponse('Artikel tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        $data = $request->validate([
            'author_name' => ['required', 'string', 'max:120'],
            'author_role' => ['nullable', 'string', 'max:60'],
            'content' => ['required', 'string', 'min:2', 'max:1500'],
        ], [
            'author_name.required' => 'Nama pengirim wajib diisi.',
            'author_name.max' => 'Nama pengirim maksimal 120 karakter.',
            'author_role.max' => 'Peran pengirim maksimal 60 karakter.',
            'content.required' => 'Komentar wajib diisi.',
            'content.min' => 'Komentar minimal 2 karakter.',
            'content.max' => 'Komentar maksimal 1500 karakter.',
        ]);

        $comment = PublicPostComment::create([
            'public_post_id' => $post->id,
            'author_name' => trim($data['author_name']),
            'author_role' => isset($data['author_role']) && trim((string) $data['author_role']) !== ''
                ? trim((string) $data['author_role'])
                : null,
            'content' => trim($data['content']),
            'is_approved' => true,
        ]);

        return $this->successResponse($comment, 'Komentar berhasil dikirim.', 201);
    }

    public function checkPpdbStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reg_no' => ['required', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
        ], [
            'reg_no.required' => 'Nomor pendaftaran wajib diisi.',
            'birth_date.date' => 'Format tanggal lahir tidak valid.',
        ]);

        $applicant = PpdbApplicant::query()
            ->with(['wave.unit'])
            ->withCount('documents')
            ->where('reg_no', trim($data['reg_no']))
            ->first();

        if (! $applicant) {
            return $this->errorResponse('Nomor pendaftaran tidak ditemukan.', 'NOT_FOUND', [], 404);
        }

        if (! empty($data['birth_date']) && ! empty($applicant->birth_date)) {
            $inputDate = Carbon::parse($data['birth_date'])->toDateString();
            $storedDate = Carbon::parse($applicant->birth_date)->toDateString();
            if ($inputDate !== $storedDate) {
                return $this->errorResponse('Data pendaftar tidak cocok.', 'NOT_FOUND', [], 404);
            }
        }

        return $this->successResponse([
            'reg_no' => $applicant->reg_no,
            'full_name' => $applicant->full_name,
            'status' => $applicant->status,
            'wave_name' => $applicant->wave?->name,
            'unit_name' => $applicant->wave?->unit?->name,
            'requires_test' => (bool) ($applicant->wave?->requires_test ?? false),
            'test_number' => $applicant->test_number,
            'test_schedule' => $applicant->test_schedule,
            'test_location' => $applicant->test_location,
            'documents_count' => (int) ($applicant->documents_count ?? 0),
        ], 'Status pendaftaran ditemukan');
    }
}
