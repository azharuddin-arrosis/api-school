<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\PpdbController;
use App\Mail\PpdbRegistrationMail;
use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PpdbEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $getRoutes = collect(Route::getRoutes()->getRoutesByMethod()['GET'] ?? []);

        if (! $getRoutes->has('api/v1/ppdb/public/waves/{slug}')) {
            Route::prefix('api/v1')->group(function () {
                Route::get('/ppdb/public/waves/{slug}', [PpdbController::class, 'publicWave']);
            });
        }

        if (! $getRoutes->has('api/v1/ppdb/applicants/{id}')) {
            Route::prefix('api/v1')->middleware('auth:api')->group(function () {
                Route::get('/ppdb/applicants/{id}', [PpdbController::class, 'showApplicant']);
            });
        }
    }

    private function createAdmin(): User
    {
        $this->seed([RbacSeeder::class, MenuSeeder::class]);
        $admin = User::factory()->create();
        $roleId = Role::where('code', 'SUPER_ADMIN')->value('id');
        DB::table('user_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'role_id' => $roleId,
            'scope_type' => 'YAYASAN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $admin;
    }

    public function test_wave_setup_validation_and_creation(): void
    {
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMP-PPDB', 'name' => 'SMP PPDB', 'level_type' => 'SMP', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        // end_date < start_date returns 400 VALIDATION_ERROR
        $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Invalid',
                'quota' => 50,
                'start_date' => '2026-05-10',
                'end_date' => '2026-05-01',
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // Valid wave creation with slug, required_documents, default_role
        $response = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang 1 2026',
                'slug' => 'gelombang-1-2026',
                'wave_type' => 'REGULAR',
                'quota' => 30,
                'start_date' => '2026-01-01',
                'end_date' => '2026-03-31',
                'registration_fee' => 150000,
                'enrollment_fee' => 2500000,
                'requires_test' => true,
                'required_documents' => ['Kartu Keluarga', 'Akta Kelahiran'],
                'default_role' => 'APPLICANT',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'gelombang-1-2026')
            ->assertJsonPath('data.default_role', 'APPLICANT')
            ->assertJsonPath('data.required_documents.0', 'Kartu Keluarga')
            ->assertJsonPath('data.required_documents.1', 'Akta Kelahiran');
    }

    public function test_public_wave_register_and_quota_full(): void
    {
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SD-PPDB', 'name' => 'SD PPDB', 'level_type' => 'SD', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $waveRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Terbatas',
                'slug' => 'gelombang-terbatas',
                'quota' => 1,
                'enrollment_fee' => 1000000,
            ])
            ->assertStatus(201);

        $waveId = $waveRes->json('data.id');

        // Public wave detail
        $this->getJson('/api/v1/ppdb/public/waves/gelombang-terbatas')
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_quota', 1)
            ->assertJsonPath('data.is_full', false);

        // Public register with slug + documents
        $regRes = $this->postJson('/api/v1/ppdb/public/register', [
            'slug' => 'gelombang-terbatas',
            'full_name' => 'Budi Santoso',
            'email' => 'budi.ppdb@example.com',
            'phone' => '081234567890',
            'origin_school' => 'TK Harapan',
            'source' => 'ONLINE',
            'documents' => [
                ['doc_name' => 'Kartu Keluarga', 'file_path' => 'ppdb/kk-budi.pdf'],
                ['doc_name' => 'Akta Kelahiran', 'file_path' => 'ppdb/akta-budi.pdf'],
            ],
        ]);

        $regRes->assertStatus(201)
            ->assertJsonPath('data.status', 'REGISTERED')
            ->assertJsonPath('data.source', 'ONLINE')
            ->assertJsonPath('data.origin_school', 'TK Harapan');

        $this->assertStringStartsWith('PPDB-', $regRes->json('data.reg_no'));
        $this->assertNotNull($regRes->json('data.user_id'));
        $this->assertDatabaseHas('users', ['email' => 'budi.ppdb@example.com']);
        $this->assertDatabaseHas('ppdb_documents', [
            'applicant_id' => $regRes->json('data.id'),
            'doc_name' => 'Kartu Keluarga',
            'verification_status' => 'PENDING',
        ]);

        // Public wave now full
        $this->getJson('/api/v1/ppdb/public/waves/gelombang-terbatas')
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_quota', 0)
            ->assertJsonPath('data.is_full', true);

        // Next registration hits 409 QUOTA_FULL
        $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Siti Aminah',
            'email' => 'siti.ppdb@example.com',
            'phone' => '081234567891',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'QUOTA_FULL');
    }

    public function test_verify_lifecycle_and_convert_with_invoice_and_idempotency(): void
    {
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMA-PPDB', 'name' => 'SMA PPDB', 'level_type' => 'SMA', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $waveRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Inden',
                'wave_type' => 'INDEN',
                'quota' => 20,
                'enrollment_fee' => 3500000,
            ])
            ->assertStatus(201);

        $waveId = $waveRes->json('data.id');

        $regRes = $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Andi Wijaya',
            'email' => 'andi.ppdb@example.com',
            'phone' => '081999888777',
            'origin_school' => 'SMPN 1 Jakarta',
            'documents' => [
                ['doc_name' => 'Rapor', 'file_path' => 'ppdb/rapor-andi.pdf'],
            ],
        ])->assertStatus(201);

        $applicantId = $regRes->json('data.id');
        $docId = $regRes->json('data.documents.0.id');

        // NEED_REVISION
        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/ppdb/applicants/{$applicantId}/verify", [
                'status' => 'NEED_REVISION',
                'revision_notes' => 'Scan rapor buram, mohon unggah ulang',
                'document_updates' => [
                    ['id' => $docId, 'verification_status' => 'INVALID', 'notes' => 'Buram'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'NEED_REVISION')
            ->assertJsonPath('data.revision_notes', 'Scan rapor buram, mohon unggah ulang')
            ->assertJsonPath('data.documents.0.verification_status', 'INVALID');

        // VERIFIED
        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/ppdb/applicants/{$applicantId}/verify", [
                'status' => 'VERIFIED',
                'revision_notes' => null,
                'document_updates' => [
                    ['id' => $docId, 'verification_status' => 'VALID', 'notes' => 'Jelas'],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED')
            ->assertJsonPath('data.documents.0.verification_status', 'VALID');

        // ACCEPTED with test_score
        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/ppdb/applicants/{$applicantId}/verify", [
                'status' => 'ACCEPTED',
                'test_score' => 88.5,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ACCEPTED');

        // Convert -> creates PROSPECTIVE student + Invoice
        $convertRes = $this->actingAs($admin, 'api')
            ->postJson("/api/v1/ppdb/applicants/{$applicantId}/convert");

        $convertRes->assertStatus(201)
            ->assertJsonPath('data.status', 'PROSPECTIVE')
            ->assertJsonPath('data.entry_type', 'PPDB_INDEN')
            ->assertJsonPath('data.origin_school', 'SMPN 1 Jakarta')
            ->assertJsonPath('data.nis', null);

        $studentId = $convertRes->json('data.id');

        $this->assertDatabaseHas('invoices', [
            'student_id' => $studentId,
            'total_amount' => 3500000,
            'status' => 'UNPAID',
        ]);

        // Show applicant reflects CONVERTED + convertedStudent
        $this->actingAs($admin, 'api')
            ->getJson("/api/v1/ppdb/applicants/{$applicantId}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'CONVERTED')
            ->assertJsonPath('data.converted_student.id', $studentId);

        // Idempotent convert -> 409 ALREADY_CONVERTED
        $this->actingAs($admin, 'api')
            ->postJson("/api/v1/ppdb/applicants/{$applicantId}/convert")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ALREADY_CONVERTED');
    }

    public function test_structured_required_documents_file_upload_and_email_notification(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMK-PPDB', 'name' => 'SMK Nusantara', 'level_type' => 'SMK', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $waveRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Custom Form',
                'slug' => 'gelombang-custom-form',
                'quota' => 25,
                'required_documents' => [
                    ['name' => 'Kartu Keluarga', 'type' => 'file', 'required' => true, 'notes' => 'PDF/JPG maks 2MB'],
                    ['name' => 'NISN', 'type' => 'number', 'required' => false, 'notes' => '10 digit'],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.required_documents.0.name', 'Kartu Keluarga')
            ->assertJsonPath('data.required_documents.0.type', 'file')
            ->assertJsonPath('data.required_documents.0.required', true)
            ->assertJsonPath('data.required_documents.1.type', 'number')
            ->assertJsonPath('data.required_documents.1.required', false);

        $kkFile = UploadedFile::fake()->create('kk.pdf', 120, 'application/pdf');

        $regRes = $this->post('/api/v1/ppdb/public/register', [
            'wave_id' => $waveRes->json('data.id'),
            'slug' => 'gelombang-custom-form',
            'full_name' => 'Rina Kartika',
            'email' => 'rina.ppdb@example.com',
            'phone' => '081234000111',
            'origin_school' => 'SMPN 5 Bandung',
            'documents' => [
                ['doc_name' => 'Kartu Keluarga'],
                ['doc_name' => 'NISN', 'file_path' => '0091234567'],
            ],
            'document_files' => [
                0 => $kkFile,
            ],
        ], ['Accept' => 'application/json']);

        $regRes->assertStatus(201)
            ->assertJsonPath('data.full_name', 'Rina Kartika');

        $applicantId = $regRes->json('data.id');

        $this->assertDatabaseHas('ppdb_documents', [
            'applicant_id' => $applicantId,
            'doc_name' => 'NISN',
            'file_path' => '0091234567',
        ]);

        Mail::assertSent(PpdbRegistrationMail::class, function (PpdbRegistrationMail $mail) {
            return $mail->hasTo('rina.ppdb@example.com')
                && $mail->applicant->full_name === 'Rina Kartika';
        });

        $this->assertDatabaseHas('notification_logs', [
            'recipient' => 'rina.ppdb@example.com',
            'event_key' => 'PPDB_REGISTERED',
            'channel' => 'EMAIL',
            'status' => 'SENT',
        ]);
    }

    public function test_register_validates_email_phone_and_prevents_duplicate_in_same_wave(): void
    {
        Mail::fake();

        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMP-VAL', 'name' => 'SMP Validasi', 'level_type' => 'SMP', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $waveRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Validasi',
                'slug' => 'gelombang-validasi',
                'quota' => 10,
            ])
            ->assertStatus(201);

        $waveId = $waveRes->json('data.id');

        // Invalid email & phone -> 400 VALIDATION_ERROR
        $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Calon Invalid',
            'email' => 'bukan-email',
            'phone' => '123',
        ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // +62 phone & uppercase email normalized -> 201
        $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Dewi Lestari',
            'email' => 'DEWI@Example.COM',
            'phone' => '+62 812-3456-7899',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'dewi@example.com')
            ->assertJsonPath('data.phone', '081234567899');

        // Duplicate email in same wave -> 409 DUPLICATE_APPLICANT
        $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Dewi Duplikat Email',
            'email' => 'dewi@example.com',
            'phone' => '081299990000',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DUPLICATE_APPLICANT');

        // Duplicate phone in same wave -> 409 DUPLICATE_APPLICANT
        $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Dewi Duplikat Phone',
            'email' => 'dewi2@example.com',
            'phone' => '081234567899',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DUPLICATE_APPLICANT');
    }

    public function test_user_without_ppdb_permission_cannot_access_ppdb_applicants(): void
    {
        $unit = Unit::create(['code' => 'TK-NO', 'name' => 'TK Tanpa Akses', 'level_type' => 'TK', 'is_active' => true]);
        $staff = User::factory()->create();
        DB::table('user_units')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $staff->id,
            'unit_id' => $unit->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($staff, 'api')
            ->getJson('/api/v1/ppdb/applicants')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_applicant_self_service_profile_and_isolation(): void
    {
        Mail::fake();
        Storage::fake('public');
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMP-SELF', 'name' => 'SMP Self Service', 'level_type' => 'SMP', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $waveId = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'name' => 'Gelombang Self',
                'slug' => 'gelombang-self',
                'quota' => 10,
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'requires_test' => true,
            ])
            ->assertStatus(201)
            ->json('data.id');

        $regRes = $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Calon Mandiri',
            'email' => 'mandiri@example.com',
            'phone' => '081234560011',
        ])->assertStatus(201);

        $applicantId = $regRes->json('data.id');
        $applicantUser = User::where('email', 'mandiri@example.com')->firstOrFail();

        // APPLICANT cannot view admin applicant list
        $this->actingAs($applicantUser, 'api')
            ->getJson('/api/v1/ppdb/applicants')
            ->assertStatus(403);

        // APPLICANT can view and update own profile via /ppdb/me
        $this->actingAs($applicantUser, 'api')
            ->getJson('/api/v1/ppdb/me')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $applicantId);

        $updateRes = $this->actingAs($applicantUser, 'api')
            ->post('/api/v1/ppdb/me', [
                'full_name' => 'Calon Mandiri Updated',
                'phone' => '081234560011',
                'gender' => 'L',
                'birth_place' => 'Jakarta',
                'birth_date' => '2014-05-10',
                'address' => 'Jl. Merdeka No. 10',
                'parent_name' => 'Budi Santoso',
                'parent_phone' => '081234569999',
                'supporting_documents' => [
                    ['doc_name' => 'Ijazah / SKL', 'notes' => 'SKL SMP'],
                ],
                'supporting_files' => [
                    UploadedFile::fake()->image('ijazah.jpg'),
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.full_name', 'Calon Mandiri Updated')
            ->assertJsonPath('data.parent_name', 'Budi Santoso')
            ->assertJsonPath('data.documents.0.category', 'SUPPORTING')
            ->assertJsonPath('data.documents.0.doc_name', 'Ijazah / SKL');

        $supportingId = $updateRes->json('data.documents.0.id');
        $this->assertNotEmpty($supportingId);

        // Admin verifies applicant -> auto-generates test_number, applicant locked from editing
        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/ppdb/applicants/{$applicantId}/verify", [
                'status' => 'VERIFIED',
                'test_location' => 'Ruang Ujian A1',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VERIFIED');

        $this->actingAs($applicantUser, 'api')
            ->postJson('/api/v1/ppdb/me', [
                'full_name' => 'Tidak Boleh Ubah',
                'phone' => '081234560011',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'APPLICANT_LOCKED');
    }

    public function test_custom_requirement_template_update_persists_sections_after_reload(): void
    {
        $admin = $this->createAdmin();
        $templateId = $this->actingAs($admin, 'api')->postJson('/api/v1/ppdb/requirement-templates', [
            'name' => 'Template lama',
            'required_documents' => ['Kartu Keluarga'],
            'supporting_documents' => ['Ijazah'],
        ])->assertStatus(201)->json('data.id');

        $sectionId = (string) Str::uuid();
        $fieldId = (string) Str::uuid();
        $this->actingAs($admin, 'api')->patchJson('/api/v1/ppdb/requirement-templates/'.$templateId, [
            'name' => 'Template custom',
            'required_documents' => [],
            'supporting_documents' => [],
            'form_sections' => [[
                'id' => $sectionId,
                'title' => 'Identitas',
                'description' => '',
                'fields' => [[
                    'id' => $fieldId,
                    'label' => 'Nama Wali',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => '',
                    'notes' => '',
                    'options' => [],
                ]],
            ]],
        ])->assertStatus(200)->assertJsonPath('data.form_sections.0.fields.0.id', $fieldId);

        $this->actingAs($admin, 'api')->getJson('/api/v1/ppdb/requirement-templates/'.$templateId)
            ->assertStatus(200)
            ->assertJsonPath('data.form_sections.0.id', $sectionId)
            ->assertJsonPath('data.form_sections.0.fields.0.label', 'Nama Wali')
            ->assertJsonPath('data.required_documents', [])
            ->assertJsonPath('data.supporting_documents', []);
    }

    public function test_wave_combines_template_and_custom_sections_and_can_be_unpublished(): void
    {
        Mail::fake();
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'BOTH', 'name' => 'Unit kedua form', 'level_type' => 'SMA', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $templateField = (string) Str::uuid();
        $customField = (string) Str::uuid();
        $templateSection = [
            'id' => (string) Str::uuid(), 'title' => 'Dokumen dari template',
            'fields' => [['id' => $templateField, 'label' => 'NISN', 'type' => 'text', 'required' => true, 'options' => []]],
        ];
        $customSection = [
            'id' => (string) Str::uuid(), 'title' => 'Tambahan khusus',
            'fields' => [['id' => $customField, 'label' => 'Nama wali', 'type' => 'text', 'required' => true, 'options' => []]],
        ];
        $templateId = $this->actingAs($admin, 'api')->postJson('/api/v1/ppdb/requirement-templates', [
            'name' => 'Template gabungan',
            'form_sections' => [$templateSection],
        ])->assertStatus(201)->json('data.id');
        $waveId = $this->actingAs($admin, 'api')->postJson('/api/v1/ppdb/waves', [
            'unit_id' => $unit->id,
            'academic_year_id' => $year->id,
            'name' => 'Gelombang gabungan',
            'slug' => 'gabungan-form',
            'quota' => 10,
            'requirement_template_id' => $templateId,
            'form_sections' => [
                [...$templateSection, 'source' => 'template'],
                [...$customSection, 'source' => 'custom'],
            ],
        ])->assertStatus(201)->json('data.id');

        $this->getJson('/api/v1/ppdb/public/waves/gabungan-form')
            ->assertStatus(200)
            ->assertJsonPath('data.form_sections.0.source', 'template')
            ->assertJsonPath('data.form_sections.1.source', 'custom')
            ->assertJsonPath('data.form_sections.1.fields.0.id', $customField);
        // Recover template fields on older waves whose saved snapshot contains only custom fields.
        $this->actingAs($admin, 'api')->patchJson('/api/v1/ppdb/waves/'.$waveId, [
            'form_sections' => [[...$customSection, 'source' => 'custom']],
        ])->assertStatus(200);
        $this->getJson('/api/v1/ppdb/public/waves/gabungan-form')
            ->assertStatus(200)
            ->assertJsonPath('data.form_sections.0.fields.0.id', $templateField)
            ->assertJsonPath('data.form_sections.1.fields.0.id', $customField);

        $registration = [
            'wave_id' => $waveId,
            'full_name' => 'Calon siswa gabungan',
            'email' => 'gabungan@example.com',
            'phone' => '081234567899',
        ];
        $this->postJson('/api/v1/ppdb/public/register', $registration + [
            'form_answers' => [$templateField => '1234567890'],
        ])->assertStatus(400);
        $this->postJson('/api/v1/ppdb/public/register', $registration + [
            'form_answers' => [$templateField => '1234567890', $customField => 'Wali'],
        ])->assertStatus(201)->assertJsonPath('data.form_answers.'.$customField, 'Wali');

        $this->actingAs($admin, 'api')->patchJson('/api/v1/ppdb/waves/'.$waveId, ['is_active' => false])
            ->assertStatus(400);
        $this->actingAs($admin, 'api')->patchJson('/api/v1/ppdb/waves/'.$waveId, [
            'is_active' => false,
            'unpublish_reason' => 'Penutupan dipercepat',
        ])->assertStatus(200)->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.unpublish_reason', 'Penutupan dipercepat');
        $this->getJson('/api/v1/ppdb/public/waves/gabungan-form')->assertStatus(404);
        $this->actingAs($admin, 'api')->getJson('/api/v1/ppdb/applicants?wave_id='.$waveId)
            ->assertStatus(200)->assertJsonPath('pagination.total_items', 1);
    }

    public function test_dynamic_form_template_snapshot_and_registration(): void
    {
        Mail::fake();
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'DYNAMIC', 'name' => 'Dynamic Form', 'level_type' => 'SMA', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        $fieldId = (string) Str::uuid();
        $sections = [[
            'id' => (string) Str::uuid(),
            'title' => 'Data tambahan',
            'fields' => [[
                'id' => $fieldId,
                'label' => 'Jalur',
                'type' => 'select',
                'required' => true,
                'options' => ['Reguler', 'Prestasi'],
            ]],
        ]];
        $templateId = $this->actingAs($admin, 'api')->postJson('/api/v1/ppdb/requirement-templates', [
            'unit_id' => $unit->id,
            'name' => 'Form dinamis',
            'form_sections' => $sections,
        ])->assertStatus(201)->json('data.id');
        $waveId = $this->actingAs($admin, 'api')->postJson('/api/v1/ppdb/waves', [
            'unit_id' => $unit->id,
            'academic_year_id' => $year->id,
            'requirement_template_id' => $templateId,
            'name' => 'Gelombang dinamis',
            'quota' => 10,
        ])->assertStatus(201)->assertJsonPath('data.form_sections.0.fields.0.id', $fieldId)->json('data.id');

        $this->actingAs($admin, 'api')->patchJson('/api/v1/ppdb/requirement-templates/'.$templateId, [
            'form_sections' => [],
        ])->assertStatus(200);

        $registration = [
            'wave_id' => $waveId,
            'full_name' => 'Calon siswa',
            'email' => 'dynamic@example.com',
            'phone' => '081234567890',
        ];
        $this->postJson('/api/v1/ppdb/public/register', $registration + [
            'form_answers' => [$fieldId => 'Tidak valid'],
        ])->assertStatus(400);
        $this->postJson('/api/v1/ppdb/public/register', $registration + [
            'form_answers' => [$fieldId => 'Prestasi'],
        ])->assertStatus(201)->assertJsonPath('data.form_answers.'.$fieldId, 'Prestasi');
    }

    public function test_requirement_templates_and_hybrid_exam_card_status(): void
    {
        Mail::fake();
        Storage::fake('public');
        $admin = $this->createAdmin();
        $unit = Unit::create(['code' => 'SMA-TPL', 'name' => 'SMA Template', 'level_type' => 'SMA', 'is_active' => true]);
        $year = AcademicYear::create(['unit_id' => $unit->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $tplId = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/requirement-templates', [
                'unit_id' => $unit->id,
                'name' => 'Template Reguler SMA',
                'required_documents' => [
                    ['name' => 'Kartu Keluarga', 'type' => 'file', 'required' => true],
                ],
                'supporting_documents' => ['Ijazah / SKL', 'Sertifikat Olimpiade'],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $waveRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/ppdb/waves', [
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'requirement_template_id' => $tplId,
                'name' => 'Gelombang Hybrid',
                'slug' => 'gelombang-hybrid',
                'quota' => 20,
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'requires_test' => true,
                'require_verification_for_exam_card' => false,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.supporting_documents.1.name', 'Sertifikat Olimpiade')
            ->assertJsonPath('data.supporting_documents.1.type', 'file');

        $waveId = $waveRes->json('data.id');

        $regRes = $this->postJson('/api/v1/ppdb/public/register', [
            'wave_id' => $waveId,
            'full_name' => 'Peserta Hybrid',
            'email' => 'hybrid@example.com',
            'phone' => '081234567788',
        ])->assertStatus(201);

        $applicantId = $regRes->json('data.id');
        $user = User::where('email', 'hybrid@example.com')->firstOrFail();

        // Missing required KK -> LOCKED
        $this->actingAs($user, 'api')
            ->getJson('/api/v1/ppdb/me')
            ->assertStatus(200)
            ->assertJsonPath('data.exam_card_status', 'LOCKED');

        // Upload required KK -> PROVISIONAL (hybrid auto-issued)
        $this->actingAs($user, 'api')
            ->post('/api/v1/ppdb/me', [
                'full_name' => 'Peserta Hybrid',
                'phone' => '081234567788',
                'documents' => [
                    ['doc_name' => 'Kartu Keluarga'],
                ],
                'document_files' => [
                    UploadedFile::fake()->image('kk.jpg'),
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.exam_card_status', 'PROVISIONAL');

        // Admin marks NEED_REVISION -> FROZEN
        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/ppdb/applicants/{$applicantId}/verify", [
                'status' => 'NEED_REVISION',
                'revision_notes' => 'KK buram, mohon upload ulang.',
            ])
            ->assertStatus(200);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/ppdb/me')
            ->assertStatus(200)
            ->assertJsonPath('data.exam_card_status', 'FROZEN');
    }
}
