<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\PpdbRegistrationMail;
use App\Models\Invoice;
use App\Models\NotificationLog;
use App\Models\PpdbApplicant;
use App\Models\PpdbDocument;
use App\Models\PpdbRequirementTemplate;
use App\Models\PpdbWave;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PpdbController extends Controller
{
    use ApiResponse;

    public function waves(Request $request): JsonResponse
    {
        $query = PpdbWave::with(['unit', 'academicYear'])
            ->withCount('applicants')
            ->when($request->filled('wave_type'), fn ($q) => $q->where('wave_type', $request->string('wave_type')))
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->string('academic_year_id')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('updated_at');

        $this->applyUnitScope($query, $request);

        $waves = $this->applyTableQuery(
            $query,
            $request,
            ['name', 'slug', 'wave_type'],
            ['name', 'slug', 'wave_type', 'unit_id', 'academic_year_id', 'quota', 'is_active']
        );

        return $this->paginatedResponse($waves);
    }

    public function showWave(string $id): JsonResponse
    {
        $wave = PpdbWave::with(['unit', 'academicYear'])
            ->withCount('applicants')
            ->findOrFail($id);

        $payload = $wave->toArray();
        $payload['form_sections'] = $wave->effectiveFormSections();

        return $this->successResponse($payload, 'Detail gelombang PPDB');
    }

    public function storeWave(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['required', 'uuid', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:150', 'unique:ppdb_waves,slug'],
            'wave_type' => ['sometimes', 'string', 'in:INDEN,REGULAR'],
            'description' => ['nullable', 'string'],
            'quota' => ['required', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', Rule::when($request->filled('start_date'), ['after_or_equal:start_date'])],
            'registration_fee' => ['sometimes', 'numeric', 'min:0'],
            'enrollment_fee' => ['sometimes', 'numeric', 'min:0'],
            'requires_test' => ['sometimes', 'boolean'],
            'require_verification_for_exam_card' => ['sometimes', 'boolean'],
            'requirement_template_id' => ['nullable', 'uuid', 'exists:ppdb_requirement_templates,id'],
            'supporting_documents' => ['nullable', 'array'],
            'supporting_documents.*' => $this->supportingDocumentItemRule(),
            'custom_requirements' => ['nullable', 'array'],
            'custom_requirements.*.title' => ['required_with:custom_requirements', 'string', 'max:120'],
            'custom_requirements.*.items' => ['nullable', 'array'],
            'required_documents' => ['nullable', 'array'],
            ...$this->formSchemaRules(),
            'required_documents.*' => [
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value)) {
                        if (mb_strlen($value) > 100) {
                            $fail('Nama persyaratan maksimal 100 karakter.');
                        }

                        return;
                    }
                    if (! is_array($value) || empty($value['name']) || ! is_string($value['name'])) {
                        $fail('Setiap persyaratan harus berupa teks atau objek dengan field name.');

                        return;
                    }
                    $allowedTypes = ['file', 'text', 'number', 'date'];
                    if (isset($value['type']) && ! in_array($value['type'], $allowedTypes, true)) {
                        $fail('Tipe persyaratan harus salah satu dari: file, text, number, date.');
                    }
                },
            ],
            'default_role' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['requirement_template_id'])) {
            $tpl = PpdbRequirementTemplate::find($data['requirement_template_id']);
            if ($tpl) {
                if (! array_key_exists('form_sections', $data)) {
                    $data['form_sections'] = $tpl->form_sections;
                }
                if (! array_key_exists('required_documents', $data)) {
                    $data['required_documents'] = $tpl->required_documents;
                }
                if (! array_key_exists('supporting_documents', $data)) {
                    $data['supporting_documents'] = $tpl->supporting_documents;
                }
            }
        }

        if (isset($data['required_documents'])) {
            $data['required_documents'] = $this->normalizeRequiredDocuments($data['required_documents']);
        }
        if (isset($data['supporting_documents'])) {
            $data['supporting_documents'] = $this->normalizeSupportingDocuments($data['supporting_documents']);
        }
        if (isset($data['custom_requirements'])) {
            $data['custom_requirements'] = $this->normalizeCustomRequirements($data['custom_requirements']);
        }
        if (isset($data['supporting_documents'])) {
            $data['supporting_documents'] = $this->normalizeSupportingDocuments($data['supporting_documents']);
        }
        if (isset($data['custom_requirements'])) {
            $data['custom_requirements'] = $this->normalizeCustomRequirements($data['custom_requirements']);
        }

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']).'-'.strtolower(Str::random(4));
        }

        $data['wave_type'] = $data['wave_type'] ?? 'REGULAR';
        $data['is_active'] = $data['is_active'] ?? true;
        $data['registration_fee'] = $data['registration_fee'] ?? 0;
        $data['enrollment_fee'] = $data['enrollment_fee'] ?? 0;
        $data['requires_test'] = $data['requires_test'] ?? true;
        $data['require_verification_for_exam_card'] = $data['require_verification_for_exam_card'] ?? false;
        $data['default_role'] = $data['default_role'] ?? 'APPLICANT';

        $wave = PpdbWave::create($data);

        return $this->successResponse($wave->load(['unit', 'academicYear']), 'Gelombang PPDB dibuat', 201);
    }

    public function updateWave(Request $request, string $id): JsonResponse
    {
        $wave = PpdbWave::findOrFail($id);

        $endDateRules = ['nullable', 'date'];
        if ($request->filled('start_date')) {
            $endDateRules[] = 'after_or_equal:start_date';
        } elseif ($request->filled('end_date') && $wave->start_date) {
            $endDateRules[] = 'after_or_equal:'.$wave->start_date->toDateString();
        }

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['sometimes', 'uuid', 'exists:academic_years,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:150', Rule::unique('ppdb_waves', 'slug')->ignore($wave->id)],
            'wave_type' => ['sometimes', 'string', 'in:INDEN,REGULAR'],
            'description' => ['nullable', 'string'],
            'quota' => ['sometimes', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => $endDateRules,
            'registration_fee' => ['sometimes', 'numeric', 'min:0'],
            'enrollment_fee' => ['sometimes', 'numeric', 'min:0'],
            'requires_test' => ['sometimes', 'boolean'],
            'require_verification_for_exam_card' => ['sometimes', 'boolean'],
            'requirement_template_id' => ['nullable', 'uuid', 'exists:ppdb_requirement_templates,id'],
            'supporting_documents' => ['nullable', 'array'],
            'supporting_documents.*' => $this->supportingDocumentItemRule(),
            'custom_requirements' => ['nullable', 'array'],
            'custom_requirements.*.title' => ['required_with:custom_requirements', 'string', 'max:120'],
            'custom_requirements.*.items' => ['nullable', 'array'],
            'required_documents' => ['nullable', 'array'],
            ...$this->formSchemaRules(),
            'required_documents.*' => [
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value)) {
                        if (mb_strlen($value) > 100) {
                            $fail('Nama persyaratan maksimal 100 karakter.');
                        }

                        return;
                    }
                    if (! is_array($value) || empty($value['name']) || ! is_string($value['name'])) {
                        $fail('Setiap persyaratan harus berupa teks atau objek dengan field name.');

                        return;
                    }
                    $allowedTypes = ['file', 'text', 'number', 'date'];
                    if (isset($value['type']) && ! in_array($value['type'], $allowedTypes, true)) {
                        $fail('Tipe persyaratan harus salah satu dari: file, text, number, date.');
                    }
                },
            ],
            'default_role' => ['sometimes', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'unpublish_reason' => [
                Rule::requiredIf($wave->is_active && $request->has('is_active') && ! $request->boolean('is_active')),
                'nullable', 'string', 'max:1000',
            ],
        ]);

        if (isset($data['required_documents'])) {
            $data['required_documents'] = $this->normalizeRequiredDocuments($data['required_documents']);
        }
        if (isset($data['supporting_documents'])) {
            $data['supporting_documents'] = $this->normalizeSupportingDocuments($data['supporting_documents']);
        }
        if (isset($data['custom_requirements'])) {
            $data['custom_requirements'] = $this->normalizeCustomRequirements($data['custom_requirements']);
        }

        if (empty($data['slug']) && empty($wave->slug)) {
            $baseName = $data['name'] ?? $wave->name;
            $data['slug'] = Str::slug($baseName).'-'.strtolower(Str::random(4));
        }

        if (! array_key_exists('form_sections', $data) && ! empty($data['requirement_template_id']) && $data['requirement_template_id'] !== $wave->requirement_template_id) {
            $data['form_sections'] = PpdbRequirementTemplate::find($data['requirement_template_id'])?->form_sections;
        }

        if (array_key_exists('is_active', $data) && $wave->is_active && ! $request->boolean('is_active')) {
            $data['unpublished_at'] = now();
        } elseif (array_key_exists('is_active', $data) && ! $wave->is_active && $request->boolean('is_active')) {
            $data['unpublish_reason'] = null;
            $data['unpublished_at'] = null;
        } else {
            unset($data['unpublish_reason']);
        }

        $wave->update($data);

        return $this->successResponse($wave->load(['unit', 'academicYear']), 'Gelombang PPDB diperbarui');
    }

    public function destroyWave(string $id): JsonResponse
    {
        $wave = PpdbWave::findOrFail($id);
        $wave->delete();

        return $this->successResponse(null, 'Gelombang PPDB dihapus');
    }

    public function publicWave(string $slug): JsonResponse
    {
        $wave = PpdbWave::with(['unit', 'academicYear'])
            ->withCount('applicants')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $payload = $wave->toArray();
        $payload['form_sections'] = $wave->effectiveFormSections();
        $payload['remaining_quota'] = max(0, $wave->quota - $wave->applicants_count);
        $payload['is_full'] = $wave->applicants_count >= $wave->quota;

        return $this->successResponse($payload, 'Detail gelombang PPDB publik');
    }

    public function register(Request $request): JsonResponse
    {
        if ($request->has('email')) {
            $request->merge([
                'email' => strtolower(trim((string) $request->input('email'))),
            ]);
        }

        if ($request->has('phone')) {
            $cleanPhone = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $request->input('phone')));
            if (is_string($cleanPhone)) {
                if (str_starts_with($cleanPhone, '+62')) {
                    $cleanPhone = '0'.substr($cleanPhone, 3);
                } elseif (str_starts_with($cleanPhone, '62')) {
                    $cleanPhone = '0'.substr($cleanPhone, 2);
                }
                $request->merge(['phone' => $cleanPhone]);
            }
        }

        $data = $request->validate([
            'wave_id' => ['required_without:slug', 'nullable', 'uuid', 'exists:ppdb_waves,id'],
            'slug' => ['required_without:wave_id', 'nullable', 'string', 'exists:ppdb_waves,slug'],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^0[0-9]{8,14}$/'],
            'origin_school' => ['nullable', 'string', 'max:255'],
            'source' => ['sometimes', 'string', 'in:ONLINE,OFFLINE'],
            'documents' => ['nullable', 'array'],
            'documents.*.doc_name' => ['required_with:documents', 'string', 'max:150'],
            'documents.*.file_path' => ['nullable', 'string', 'max:255'],
            'document_files' => ['nullable', 'array'],
            'document_files.*' => ['nullable', 'file', 'max:5120'],
        ], [
            'email.required' => 'Alamat email wajib diisi untuk aktivasi akun dan bukti pendaftaran.',
            'email.email' => 'Format alamat email tidak valid.',
            'phone.required' => 'Nomor telepon / WhatsApp aktif wajib diisi.',
            'phone.regex' => 'Format nomor telepon tidak valid. Gunakan nomor Indonesia aktif 9–15 digit (contoh: 081234567890).',
        ]);

        $wave = ! empty($data['wave_id'])
            ? PpdbWave::with(['unit', 'academicYear'])->findOrFail($data['wave_id'])
            : PpdbWave::with(['unit', 'academicYear'])->where('slug', $data['slug'])->firstOrFail();

        if (! $wave->is_active) {
            return $this->errorResponse('Gelombang PPDB tidak aktif', 'WAVE_INACTIVE', [], 409);
        }

        if ($wave->applicants()->count() >= $wave->quota) {
            return $this->errorResponse('Kuota gelombang PPDB sudah penuh', 'QUOTA_FULL', [], 409);
        }

        $duplicateEmail = PpdbApplicant::where('wave_id', $wave->id)
            ->where('email', $data['email'])
            ->exists();
        if ($duplicateEmail) {
            return $this->errorResponse(
                'Alamat email sudah terdaftar pada gelombang ini.',
                'DUPLICATE_APPLICANT',
                ['email' => ['Alamat email ini sudah digunakan untuk mendaftar pada gelombang ini.']],
                409
            );
        }

        $duplicatePhone = PpdbApplicant::where('wave_id', $wave->id)
            ->where('phone', $data['phone'])
            ->exists();
        if ($duplicatePhone) {
            return $this->errorResponse(
                'Nomor telepon sudah terdaftar pada gelombang ini.',
                'DUPLICATE_APPLICANT',
                ['phone' => ['Nomor telepon ini sudah digunakan untuk mendaftar pada gelombang ini.']],
                409
            );
        }

        $formAnswers = $this->validateFormAnswers($request, $wave);

        $regNo = 'PPDB-'.date('Y').'-'.strtoupper(Str::random(6));
        $savedDocs = [];
        $temporaryPassword = null;

        $applicant = DB::transaction(function () use ($request, $data, $wave, $regNo, &$savedDocs, &$temporaryPassword, $formAnswers) {
            $userId = null;

            if (! empty($data['email'])) {
                $user = User::where('email', $data['email'])->first();
                if (! $user) {
                    $temporaryPassword = Str::random(12);
                    $user = User::create([
                        'name' => $data['full_name'],
                        'email' => $data['email'],
                        'password' => Hash::make($temporaryPassword),
                    ]);
                }
                $userId = $user->id;
            }

            $applicant = PpdbApplicant::create([
                'wave_id' => $wave->id,
                'user_id' => $userId,
                'reg_no' => $regNo,
                'full_name' => $data['full_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'origin_school' => $data['origin_school'] ?? null,
                'source' => $data['source'] ?? 'ONLINE',
                'status' => 'REGISTERED',
            ]);

            if ($userId) {
                $applicantRoleId = Role::where('code', 'APPLICANT')->value('id');
                if ($applicantRoleId && ! UserRoleAssignment::where('user_id', $userId)->where('role_id', $applicantRoleId)->where('scope_type', 'OWN_APPLICANT')->where('scope_id', $applicant->id)->exists()) {
                    UserRoleAssignment::create([
                        'user_id' => $userId,
                        'role_id' => $applicantRoleId,
                        'scope_type' => 'OWN_APPLICANT',
                        'scope_id' => $applicant->id,
                        'starts_at' => now(),
                        'is_active' => true,
                        'reason' => 'PPDB registration account',
                    ]);
                }
            }

            if (! empty($data['documents'])) {
                $requiredNames = collect($this->normalizeRequiredDocuments($wave->required_documents ?? []))
                    ->merge(collect($wave->custom_requirements ?? [])->flatMap(fn ($group) => $group['items'] ?? []))
                    ->map(fn ($item) => is_string($item) ? $item : ($item['name'] ?? ''));
                $supportingNames = collect($this->normalizeSupportingDocuments($wave->supporting_documents ?? []))->pluck('name');
                foreach ($data['documents'] as $idx => $doc) {
                    $filePath = $doc['file_path'] ?? null;
                    $uploadedFile = $request->file("document_files.{$idx}");
                    if ($uploadedFile) {
                        $stored = $uploadedFile->store("ppdb-documents/{$applicant->id}", 'public');
                        $filePath = Storage::url($stored);
                    }

                    PpdbDocument::create([
                        'applicant_id' => $applicant->id,
                        'doc_name' => $doc['doc_name'],
                        'category' => $supportingNames->contains($doc['doc_name']) && ! $requiredNames->contains($doc['doc_name']) ? 'SUPPORTING' : 'REQUIRED',
                        'file_path' => $filePath,
                        'verification_status' => 'PENDING',
                    ]);

                    $savedDocs[] = [
                        'doc_name' => $doc['doc_name'],
                        'file_path' => $filePath,
                    ];
                }
            }

            $applicant->update(['form_answers' => $this->storeFormAnswers($formAnswers, $applicant)]);

            return $applicant;
        });

        if (! empty($applicant->email)) {
            $uploadedDocs = collect($savedDocs)->keyBy('doc_name');
            $emailDocs = collect($wave->required_documents ?? [])
                ->map(function ($item) use ($uploadedDocs) {
                    $name = is_string($item) ? trim($item) : trim((string) ($item['name'] ?? ''));
                    if ($name === '') {
                        return null;
                    }

                    return [
                        'doc_name' => $name,
                        'file_path' => $uploadedDocs->get($name)['file_path'] ?? null,
                    ];
                })
                ->filter()
                ->values()
                ->all();

            $this->sendRegistrationEmail($applicant, $wave, $emailDocs ?: $savedDocs, $temporaryPassword);
        }

        return $this->successResponse(
            $applicant->load(['wave.unit', 'documents']),
            'Pendaftaran PPDB berhasil',
            201
        );
    }

    public function applicants(Request $request): JsonResponse
    {
        $query = PpdbApplicant::with(['wave.unit', 'documents'])
            ->when($request->filled('wave_id'), fn ($q) => $q->where('wave_id', $request->string('wave_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->orderByDesc('updated_at');

        $applicants = $this->applyTableQuery(
            $query,
            $request,
            ['reg_no', 'full_name', 'email', 'phone', 'status', 'origin_school', 'source'],
            ['wave_id', 'reg_no', 'full_name', 'email', 'phone', 'status', 'source', 'test_score']
        );

        return $this->paginatedResponse($applicants);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $applicant = PpdbApplicant::with(['wave.unit', 'wave.academicYear', 'documents', 'convertedStudent'])
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->first();

        if (! $applicant) {
            return $this->errorResponse('Data pendaftaran PPDB untuk akun ini tidak ditemukan.', 'APPLICANT_NOT_FOUND', [], 404);
        }

        $payload = $applicant->toArray();
        if ($applicant->wave) {
            $payload['wave']['form_sections'] = $applicant->wave->effectiveFormSections();
        }
        [$examCardStatus, $examCardReason] = $this->resolveExamCardState($applicant);
        $payload['exam_card_status'] = $examCardStatus;
        $payload['exam_card_reason'] = $examCardReason;

        return $this->successResponse($payload, 'Profil pendaftaran PPDB saya');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveExamCardState(PpdbApplicant $applicant): array
    {
        $hasInvalidDoc = $applicant->documents->contains(fn ($doc) => $doc->verification_status === 'INVALID');
        if ($applicant->status === 'NEED_REVISION' || $hasInvalidDoc) {
            return [
                'FROZEN',
                $applicant->revision_notes ?: 'Kartu ujian ditangguhkan karena terdapat berkas yang perlu diperbaiki.',
            ];
        }

        if (in_array($applicant->status, ['VERIFIED', 'ACCEPTED', 'WAITLIST', 'REJECTED', 'CONVERTED'], true)) {
            return ['VERIFIED', 'Berkas telah diverifikasi resmi oleh panitia PPDB.'];
        }

        $wave = $applicant->wave;
        $requireVerification = (bool) ($wave?->require_verification_for_exam_card ?? false);
        if ($requireVerification) {
            return ['LOCKED', 'Gelombang ini mewajibkan verifikasi panitia sebelum kartu ujian dapat dicetak.'];
        }

        $requiredNames = collect($wave?->required_documents ?? [])
            ->map(function ($item) {
                if (is_string($item)) {
                    return trim($item);
                }
                if (is_array($item) && ($item['required'] ?? true) !== false) {
                    return trim((string) ($item['name'] ?? ''));
                }

                return '';
            })
            ->merge(
                collect($wave?->custom_requirements ?? [])
                    ->flatMap(fn ($group) => is_array($group['items'] ?? null) ? $group['items'] : [])
                    ->filter(fn ($item) => is_array($item) && ($item['required'] ?? false) === true)
                    ->map(fn ($item) => trim((string) ($item['name'] ?? '')))
            )
            ->filter()
            ->unique()
            ->values();

        $uploadedNames = $applicant->documents->pluck('doc_name')->map(fn ($n) => trim((string) $n));
        $missing = $requiredNames->filter(fn ($name) => ! $uploadedNames->contains($name));

        if ($missing->isEmpty()) {
            return [
                'PROVISIONAL',
                'Seluruh dokumen wajib sudah lengkap. Kartu ujian sementara aktif dan wajib dicetak sebelum ujian (menunggu audit berkas panitia).',
            ];
        }

        return [
            'LOCKED',
            'Lengkapi seluruh dokumen wajib gelombang ('.$missing->implode(', ').') untuk membuka cetak kartu ujian.',
        ];
    }

    public function requirementTemplates(Request $request): JsonResponse
    {
        $query = PpdbRequirementTemplate::with('unit')
            ->when($request->filled('unit_id'), fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $request->string('unit_id'))->orWhereNull('unit_id')))
            ->orderByDesc('updated_at');

        if ($request->boolean('all')) {
            return $this->successResponse($query->get(), 'Daftar template persyaratan PPDB');
        }

        $templates = $this->applyTableQuery(
            $query,
            $request,
            ['name', 'description'],
            ['name', 'unit_id', 'is_active']
        );

        return $this->paginatedResponse($templates);
    }

    public function showRequirementTemplate(string $id): JsonResponse
    {
        $tpl = PpdbRequirementTemplate::with('unit')->findOrFail($id);

        return $this->successResponse($tpl, 'Detail template persyaratan PPDB');
    }

    public function storeRequirementTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'required_documents' => ['nullable', 'array'],
            ...$this->formSchemaRules(),
            'supporting_documents' => ['nullable', 'array'],
            'supporting_documents.*' => $this->supportingDocumentItemRule(),
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($request->has('form_sections')) {
            $data['form_sections'] = array_values($data['form_sections'] ?? []);
        }

        if (isset($data['required_documents'])) {
            $data['required_documents'] = $this->normalizeRequiredDocuments($data['required_documents']);
        }
        if (isset($data['supporting_documents'])) {
            $data['supporting_documents'] = $this->normalizeSupportingDocuments($data['supporting_documents']);
        }
        if (isset($data['custom_requirements'])) {
            $data['custom_requirements'] = $this->normalizeCustomRequirements($data['custom_requirements']);
        }

        $tpl = PpdbRequirementTemplate::create($data);

        return $this->successResponse($tpl->fresh()->load('unit'), 'Template persyaratan PPDB berhasil dibuat', 201);
    }

    public function updateRequirementTemplate(Request $request, string $id): JsonResponse
    {
        $tpl = PpdbRequirementTemplate::findOrFail($id);
        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'required_documents' => ['nullable', 'array'],
            ...$this->formSchemaRules(),
            'supporting_documents' => ['nullable', 'array'],
            'supporting_documents.*' => $this->supportingDocumentItemRule(),
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($request->has('form_sections')) {
            $data['form_sections'] = array_values($data['form_sections'] ?? []);
        }

        if (isset($data['required_documents'])) {
            $data['required_documents'] = $this->normalizeRequiredDocuments($data['required_documents']);
        }
        if (isset($data['supporting_documents'])) {
            $data['supporting_documents'] = $this->normalizeSupportingDocuments($data['supporting_documents']);
        }
        if (isset($data['custom_requirements'])) {
            $data['custom_requirements'] = $this->normalizeCustomRequirements($data['custom_requirements']);
        }

        $tpl->update($data);

        return $this->successResponse($tpl->fresh()->load('unit'), 'Template persyaratan PPDB diperbarui');
    }

    public function deleteRequirementTemplate(string $id): JsonResponse
    {
        $tpl = PpdbRequirementTemplate::findOrFail($id);
        $tpl->delete();

        return $this->successResponse(null, 'Template persyaratan PPDB dihapus');
    }

    public function updateMe(Request $request): JsonResponse
    {
        $user = $request->user();
        $applicant = PpdbApplicant::with(['wave', 'documents'])
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->first();

        if (! $applicant) {
            return $this->errorResponse('Data pendaftaran PPDB untuk akun ini tidak ditemukan.', 'APPLICANT_NOT_FOUND', [], 404);
        }

        if (! in_array($applicant->status, ['REGISTERED', 'NEED_REVISION'], true)) {
            return $this->errorResponse(
                'Profil dan berkas sudah dikunci karena sedang atau sudah diverifikasi panitia.',
                'APPLICANT_LOCKED',
                [],
                409
            );
        }

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'origin_school' => ['nullable', 'string', 'max:150'],
            'gender' => ['nullable', 'string', 'in:L,P'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:1000'],
            'parent_name' => ['nullable', 'string', 'max:150'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'documents' => ['nullable', 'array'],
            'documents.*.doc_name' => ['required_with:documents', 'string', 'max:100'],
            'documents.*.file_path' => ['nullable', 'string', 'max:500'],
            'document_files' => ['nullable', 'array'],
            'document_files.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'supporting_documents' => ['nullable', 'array'],
            'supporting_documents.*.id' => ['nullable', 'uuid'],
            'supporting_documents.*.doc_name' => ['required_with:supporting_documents', 'string', 'max:120'],
            'supporting_documents.*.file_path' => ['nullable', 'string', 'max:500'],
            'supporting_documents.*.notes' => ['nullable', 'string', 'max:255'],
            'supporting_files' => ['nullable', 'array'],
            'supporting_files.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'deleted_document_ids' => ['nullable', 'array'],
            'deleted_document_ids.*' => ['uuid'],
        ]);

        $formAnswers = $request->boolean('update_form_answers')
            ? $this->validateFormAnswers($request, $applicant->wave, $applicant->form_answers ?? [])
            : null;

        DB::transaction(function () use ($request, $applicant, $user, $data, $formAnswers) {
            if ($formAnswers !== null) {
                $applicant->update(['form_answers' => $this->storeFormAnswers($formAnswers, $applicant)]);
            }

            $applicant->update([
                'full_name' => trim($data['full_name']),
                'phone' => trim($data['phone']),
                'origin_school' => isset($data['origin_school']) ? trim((string) $data['origin_school']) : null,
                'gender' => $data['gender'] ?? null,
                'birth_place' => isset($data['birth_place']) ? trim((string) $data['birth_place']) : null,
                'birth_date' => $data['birth_date'] ?? null,
                'address' => isset($data['address']) ? trim((string) $data['address']) : null,
                'parent_name' => isset($data['parent_name']) ? trim((string) $data['parent_name']) : null,
                'parent_phone' => isset($data['parent_phone']) ? trim((string) $data['parent_phone']) : null,
            ]);

            $user->update([
                'name' => trim($data['full_name']),
            ]);

            if (! empty($data['deleted_document_ids'])) {
                PpdbDocument::where('applicant_id', $applicant->id)
                    ->where('category', 'SUPPORTING')
                    ->whereIn('id', $data['deleted_document_ids'])
                    ->delete();
            }

            foreach ($data['documents'] ?? [] as $index => $doc) {
                $docName = trim((string) ($doc['doc_name'] ?? ''));
                if ($docName === '') {
                    continue;
                }

                $filePath = $doc['file_path'] ?? null;
                if ($request->hasFile("document_files.{$index}")) {
                    $uploaded = $request->file("document_files.{$index}");
                    $storedPath = $uploaded->store("ppdb/documents/{$applicant->id}", 'public');
                    $filePath = Storage::disk('public')->url($storedPath);
                }

                if (! $filePath) {
                    continue;
                }

                PpdbDocument::updateOrCreate(
                    [
                        'applicant_id' => $applicant->id,
                        'doc_name' => $docName,
                    ],
                    [
                        'category' => 'REQUIRED',
                        'file_path' => $filePath,
                        'verification_status' => 'PENDING',
                        'notes' => null,
                    ]
                );
            }

            foreach ($data['supporting_documents'] ?? [] as $index => $doc) {
                $docName = trim((string) ($doc['doc_name'] ?? ''));
                if ($docName === '') {
                    continue;
                }

                $existing = ! empty($doc['id'])
                    ? PpdbDocument::where('applicant_id', $applicant->id)
                        ->where('category', 'SUPPORTING')
                        ->where('id', $doc['id'])
                        ->first()
                    : null;

                $filePath = $doc['file_path'] ?? $existing?->file_path;
                if ($request->hasFile("supporting_files.{$index}")) {
                    $uploaded = $request->file("supporting_files.{$index}");
                    $storedPath = $uploaded->store("ppdb/supporting/{$applicant->id}", 'public');
                    $filePath = Storage::disk('public')->url($storedPath);
                }

                if (! $filePath) {
                    continue;
                }

                if ($existing) {
                    $existing->update([
                        'doc_name' => $docName,
                        'file_path' => $filePath,
                        'notes' => isset($doc['notes']) ? trim((string) $doc['notes']) : $existing->notes,
                        'verification_status' => $request->hasFile("supporting_files.{$index}") ? 'PENDING' : $existing->verification_status,
                    ]);
                } else {
                    PpdbDocument::create([
                        'applicant_id' => $applicant->id,
                        'doc_name' => $docName,
                        'category' => 'SUPPORTING',
                        'file_path' => $filePath,
                        'verification_status' => 'PENDING',
                        'notes' => isset($doc['notes']) ? trim((string) $doc['notes']) : null,
                    ]);
                }
            }
        });

        $fresh = $applicant->fresh()->load(['wave.unit', 'wave.academicYear', 'documents', 'convertedStudent']);
        $payload = $fresh->toArray();
        if ($fresh->wave) {
            $payload['wave']['form_sections'] = $fresh->wave->effectiveFormSections();
        }
        [$examCardStatus, $examCardReason] = $this->resolveExamCardState($fresh);
        $payload['exam_card_status'] = $examCardStatus;
        $payload['exam_card_reason'] = $examCardReason;

        return $this->successResponse(
            $payload,
            'Profil dan berkas pendaftaran berhasil diperbarui'
        );
    }

    public function showApplicant(string $id): JsonResponse
    {
        $applicant = PpdbApplicant::with(['wave.unit', 'documents', 'convertedStudent'])->findOrFail($id);

        $payload = $applicant->toArray();
        if ($applicant->wave) {
            $payload['wave']['form_sections'] = $applicant->wave->effectiveFormSections();
        }

        return $this->successResponse($payload, 'Detail pendaftar PPDB');
    }

    public function resendRegistrationEmail(string $id): JsonResponse
    {
        $applicant = PpdbApplicant::with(['wave.unit', 'wave.academicYear', 'documents'])->findOrFail($id);

        if (! $applicant->email) {
            return $this->errorResponse('Pendaftar belum memiliki alamat email.', 'EMAIL_NOT_AVAILABLE', [], 422);
        }

        $temporaryPassword = Str::random(12);
        $applicant->user?->update(['password' => Hash::make($temporaryPassword)]);

        $uploadedDocs = $applicant->documents->keyBy('doc_name');
        $documents = collect($applicant->wave?->required_documents ?? [])
            ->map(function ($item) use ($uploadedDocs) {
                $name = is_string($item) ? trim($item) : trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    return null;
                }

                return [
                    'doc_name' => $name,
                    'file_path' => $uploadedDocs->get($name)?->file_path,
                ];
            })
            ->filter()
            ->values()
            ->all();

        if (! $this->sendRegistrationEmail($applicant, $applicant->wave, $documents, $temporaryPassword)) {
            return $this->errorResponse('Email registrasi gagal dikirim. Periksa konfigurasi email lalu coba lagi.', 'EMAIL_SEND_FAILED', [], 503);
        }

        return $this->successResponse(null, 'Email registrasi berhasil dikirim ulang');
    }

    public function verify(Request $request, string $id): JsonResponse
    {
        $applicant = PpdbApplicant::findOrFail($id);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:VERIFIED,NEED_REVISION,ACCEPTED,WAITLIST,REJECTED'],
            'test_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'test_number' => ['nullable', 'string', 'max:60'],
            'test_schedule' => ['nullable', 'date'],
            'test_location' => ['nullable', 'string', 'max:150'],
            'revision_notes' => ['nullable', 'string'],
            'document_updates' => ['nullable', 'array'],
            'document_updates.*.id' => ['required', 'uuid', 'exists:ppdb_documents,id'],
            'document_updates.*.verification_status' => ['required', 'string', 'in:PENDING,VALID,INVALID'],
            'document_updates.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($applicant, $data) {
            $updatePayload = [
                'status' => $data['status'],
            ];

            if (array_key_exists('test_score', $data)) {
                $updatePayload['test_score'] = $data['test_score'];
            }

            if (array_key_exists('test_number', $data)) {
                $updatePayload['test_number'] = $data['test_number'];
            } elseif ($data['status'] === 'VERIFIED' && empty($applicant->test_number)) {
                $updatePayload['test_number'] = 'UJN-'.$applicant->reg_no;
            }

            if (array_key_exists('test_schedule', $data)) {
                $updatePayload['test_schedule'] = $data['test_schedule'];
            }

            if (array_key_exists('test_location', $data)) {
                $updatePayload['test_location'] = $data['test_location'];
            }

            if (array_key_exists('revision_notes', $data)) {
                $updatePayload['revision_notes'] = $data['revision_notes'];
            }

            $applicant->update($updatePayload);

            if (! empty($data['document_updates'])) {
                foreach ($data['document_updates'] as $docUpdate) {
                    $document = PpdbDocument::where('applicant_id', $applicant->id)
                        ->where('id', $docUpdate['id'])
                        ->first();

                    if ($document) {
                        $document->update([
                            'verification_status' => $docUpdate['verification_status'],
                            'notes' => $docUpdate['notes'] ?? $document->notes,
                        ]);
                    }
                }
            }
        });

        return $this->successResponse(
            $applicant->fresh()->load(['wave.unit', 'documents']),
            'Status pendaftar diperbarui'
        );
    }

    public function convert(string $id): JsonResponse
    {
        $applicant = PpdbApplicant::with('wave')->findOrFail($id);

        if ($applicant->converted_student_id || $applicant->status === 'CONVERTED') {
            return $this->errorResponse('Pendaftar sudah dikonversi menjadi siswa', 'ALREADY_CONVERTED', [], 409);
        }

        if ($applicant->status !== 'ACCEPTED') {
            return $this->errorResponse('Hanya pendaftar berstatus ACCEPTED yang dapat dikonversi', 'INVALID_STATE', [], 422);
        }

        $student = DB::transaction(function () use ($applicant) {
            $wave = $applicant->wave;
            $entryType = $wave?->wave_type === 'INDEN' ? 'PPDB_INDEN' : 'PPDB_REGULAR';

            $student = Student::create([
                'unit_id' => $wave->unit_id,
                'nis' => null,
                'full_name' => $applicant->full_name,
                'origin_school' => $applicant->origin_school,
                'parent_phone' => $applicant->phone,
                'parent_email' => $applicant->email,
                'status' => 'PROSPECTIVE',
                'entry_type' => $entryType,
            ]);

            if ((float) ($wave->enrollment_fee ?? 0) > 0) {
                Invoice::create([
                    'student_id' => $student->id,
                    'invoice_no' => 'INV-PPDB-'.date('Y').'-'.strtoupper(Str::random(6)),
                    'title' => 'Biaya Daftar Ulang PPDB - '.$wave->name,
                    'due_date' => now()->addDays(14)->toDateString(),
                    'total_amount' => $wave->enrollment_fee,
                    'paid_amount' => 0,
                    'status' => 'UNPAID',
                ]);
            }

            $applicant->update([
                'status' => 'CONVERTED',
                'converted_student_id' => $student->id,
            ]);

            return $student;
        });

        return $this->successResponse($student, 'Pendaftar berhasil dikonversi menjadi siswa prospektif', 201);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, string|array{name: string, type: string, required: bool, notes: string|null}>
     */
    private function normalizeRequiredDocuments(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (is_string($item)) {
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $normalized[] = $trimmed;
                }

                continue;
            }

            if (is_array($item) && ! empty($item['name'])) {
                $type = in_array($item['type'] ?? 'file', ['file', 'text', 'number', 'date'], true)
                    ? (string) $item['type']
                    : 'file';

                $normalized[] = [
                    ...(in_array($item['source'] ?? null, ['template', 'custom'], true) ? ['source' => $item['source']] : []),
                    'name' => trim((string) $item['name']),
                    'type' => $type,
                    'required' => filter_var($item['required'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'notes' => isset($item['notes']) && trim((string) $item['notes']) !== ''
                        ? trim((string) $item['notes'])
                        : null,
                ];
            }
        }

        return $normalized;
    }

    /**
     * @param  array<int, mixed>  $groups
     * @return array<int, array{title: string, items: array<int, mixed>}>
     */
    private function normalizeCustomRequirements(array $groups): array
    {
        $normalized = [];

        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $items = is_array($group['items'] ?? null)
                ? $this->normalizeRequiredDocuments($group['items'])
                : [];

            $normalized[] = [
                'title' => $title,
                'items' => $items,
            ];
        }

        return $normalized;
    }

    private function formSchemaRules(): array
    {
        return [
            'form_sections' => ['nullable', 'array', 'max:30'],
            'form_sections.*.id' => ['required', 'uuid', 'distinct'],
            'form_sections.*.title' => ['required', 'string', 'max:150'],
            'form_sections.*.source' => ['nullable', 'in:template,custom'],
            'form_sections.*.description' => ['nullable', 'string', 'max:1000'],
            'form_sections.*.fields' => ['present', 'array', 'max:100'],
            'form_sections.*.fields.*.id' => ['required', 'uuid', 'distinct'],
            'form_sections.*.fields.*.label' => ['required', 'string', 'max:150'],
            'form_sections.*.fields.*.type' => ['required', 'in:text,textarea,email,tel,url,number,currency,date,time,datetime-local,select,multiselect,radio,checkbox,switch,file,files,image,heading,description,divider'],
            'form_sections.*.fields.*.required' => ['required', 'boolean'],
            'form_sections.*.fields.*.placeholder' => ['nullable', 'string', 'max:255'],
            'form_sections.*.fields.*.notes' => ['nullable', 'string', 'max:1000'],
            'form_sections.*.fields.*.default_value' => ['nullable', 'string', 'max:5000'],
            'form_sections.*.fields.*.visible_when.field_id' => ['nullable', 'uuid'],
            'form_sections.*.fields.*.visible_when.value' => ['nullable', 'string', 'max:150'],
            'form_sections.*.fields.*.options' => ['required_if:form_sections.*.fields.*.type,select,multiselect,radio', 'nullable', 'array', 'max:100'],
            'form_sections.*.fields.*.options.*' => ['required', 'string', 'max:150'],
        ];
    }

    private function validateFormAnswers(Request $request, PpdbWave $wave, array $existing = []): array
    {
        $rules = [];
        $retained = [];
        foreach ($wave->effectiveFormSections() as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                $type = $field['type'];
                if (in_array($type, ['heading', 'description', 'divider'], true)) {
                    continue;
                }
                $condition = $field['visible_when'] ?? null;
                if (! empty($condition['field_id']) && $request->input('form_answers.'.$condition['field_id']) !== ($condition['value'] ?? '')) {
                    continue;
                }
                $key = 'form_answers.'.$field['id'];
                if (in_array($type, ['file', 'files', 'image'], true) && ! $request->hasFile($key) && ! empty($existing[$field['id']])) {
                    $retained[$field['id']] = $existing[$field['id']];

                    continue;
                }
                $required = $field['required'] ? 'required' : 'nullable';
                $choices = Rule::in($field['options'] ?? []);
                $rules[$key] = match ($type) {
                    'file', 'files', 'image' => [$required, 'array', $type === 'files' ? 'max:10' : 'max:1'],
                    'multiselect' => [$required, 'array', 'max:100'],
                    'select', 'radio' => [$required, $choices],
                    'checkbox', 'switch' => $field['required'] ? ['accepted'] : ['nullable', 'boolean'],
                    'number', 'currency' => [$required, 'numeric'],
                    'email' => [$required, 'email', 'max:255'],
                    'url' => [$required, 'url', 'max:1000'],
                    'date' => [$required, 'date_format:Y-m-d'],
                    'time' => [$required, 'date_format:H:i'],
                    'datetime-local' => [$required, 'date_format:Y-m-d\TH:i'],
                    default => [$required, 'string', 'max:5000'],
                };
                if (in_array($type, ['file', 'files', 'image'], true)) {
                    $rules[$key.'.*'] = ['required', 'file', $type === 'image' ? 'mimes:jpg,jpeg,png,webp' : 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'];
                } elseif ($type === 'multiselect') {
                    $rules[$key.'.*'] = ['required', $choices];
                }
            }
        }

        return array_merge($retained, $request->validate($rules)['form_answers'] ?? []);
    }

    private function storeFormAnswers(array $answers, PpdbApplicant $applicant): array
    {
        foreach ($answers as $key => $value) {
            if (is_array($value) && isset($value[0]) && $value[0] instanceof UploadedFile) {
                $answers[$key] = array_map(fn ($file) => Storage::disk('public')->url($file->store("ppdb-documents/{$applicant->id}", 'public')), $value);
            }
        }

        return $answers;
    }

    private function supportingDocumentItemRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value)) {
                if (mb_strlen($value) > 120) {
                    $fail('Nama berkas pendukung maksimal 120 karakter.');
                }

                return;
            }
            if (! is_array($value) || empty($value['name']) || ! is_string($value['name'])) {
                $fail('Setiap berkas pendukung harus berupa teks atau objek dengan field name.');

                return;
            }
            $allowedTypes = ['file', 'text', 'number', 'date'];
            if (isset($value['type']) && ! in_array($value['type'], $allowedTypes, true)) {
                $fail('Tipe berkas pendukung harus salah satu dari: file, text, number, date.');
            }
        };
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array{name: string, type: string, required: bool, notes: ?string}>
     */
    private function normalizeSupportingDocuments(array $items): array
    {
        $normalized = [];
        $seen = [];

        foreach ($items as $item) {
            if (is_string($item)) {
                $name = trim($item);
                $type = 'file';
                $required = false;
                $notes = null;
            } elseif (is_array($item) && ! empty($item['name'])) {
                $name = trim((string) $item['name']);
                $type = in_array($item['type'] ?? 'file', ['file', 'text', 'number', 'date'], true)
                    ? (string) $item['type']
                    : 'file';
                $required = filter_var($item['required'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $notes = isset($item['notes']) && trim((string) $item['notes']) !== ''
                    ? trim((string) $item['notes'])
                    : null;
            } else {
                continue;
            }

            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $normalized[] = [
                ...(is_array($item) && in_array($item['source'] ?? null, ['template', 'custom'], true) ? ['source' => $item['source']] : []),
                'name' => $name,
                'type' => $type,
                'required' => $required,
                'notes' => $notes,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int, array{doc_name: string, file_path: ?string}>  $savedDocs
     */
    private function sendRegistrationEmail(PpdbApplicant $applicant, PpdbWave $wave, array $savedDocs, ?string $temporaryPassword = null): bool
    {
        try {
            Mail::to($applicant->email)->send(new PpdbRegistrationMail($applicant, $wave, $savedDocs, $temporaryPassword));

            NotificationLog::create([
                'recipient' => (string) $applicant->email,
                'event_key' => 'PPDB_REGISTERED',
                'channel' => 'EMAIL',
                'message' => "Bukti pendaftaran PPDB {$applicant->reg_no} dikirim ke {$applicant->email}",
                'status' => 'SENT',
                'retry_count' => 0,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email konfirmasi PPDB', [
                'applicant_id' => $applicant->id,
                'email' => $applicant->email,
                'error' => $e->getMessage(),
            ]);

            try {
                NotificationLog::create([
                    'recipient' => (string) $applicant->email,
                    'event_key' => 'PPDB_REGISTERED',
                    'channel' => 'EMAIL',
                    'message' => "Gagal kirim bukti pendaftaran PPDB {$applicant->reg_no}: {$e->getMessage()}",
                    'status' => 'FAILED',
                    'retry_count' => 0,
                ]);
            } catch (\Throwable) {
                // Ignore logging failure so registration itself still succeeds
            }

            return false;
        }
    }
}
