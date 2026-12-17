<?php

namespace Tests\Feature;

use App\Models\InstitutionProfile;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstitutionProfileTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        $this->seed([RbacSeeder::class, MenuSeeder::class]);
        $user = User::factory()->create();
        $roleId = Role::where('code', 'SUPER_ADMIN')->value('id');
        DB::table('user_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'role_id' => $roleId,
            'scope_type' => 'YAYASAN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_institution_profile_can_be_viewed_and_updated(): void
    {
        $user = $this->createSuperAdmin();
        InstitutionProfile::create(['name' => 'SMP Islam Terpadu']);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/institution')
            ->assertOk()
            ->assertJsonPath('data.name', 'SMP Islam Terpadu');

        $this->actingAs($user, 'api')
            ->putJson('/api/v1/institution', [
                'name' => 'Yayasan Belajar Bareng',
                'npsn' => '20100001',
                'npy' => '001/YAYASAN/2020',
                'website' => 'https://sekolah.sch.id',
                'address' => 'Jl. Pendidikan No. 1, Jakarta',
                'phone' => '021-5550123',
                'email' => 'info@sekolah.sch.id',
                'letterhead_json' => ['lines' => ['Yayasan Belajar Bareng', 'Jl. Pendidikan No. 1, Jakarta']],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Yayasan Belajar Bareng');

        $this->assertDatabaseHas('institution_profiles', [
            'name' => 'Yayasan Belajar Bareng',
            'npsn' => '20100001',
        ]);
        $this->assertSame(1, InstitutionProfile::count());
    }

    public function test_institution_profile_is_created_when_missing_on_update(): void
    {
        $user = $this->createSuperAdmin();

        $this->actingAs($user, 'api')
            ->putJson('/api/v1/institution', ['name' => 'Yayasan Belajar Bareng'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Yayasan Belajar Bareng');

        $this->assertDatabaseHas('institution_profiles', ['name' => 'Yayasan Belajar Bareng']);
    }

    public function test_institution_profile_is_publicly_readable_for_login_display(): void
    {
        InstitutionProfile::create(['name' => 'Yayasan Belajar Bareng']);

        $this->getJson('/api/v1/institution')
            ->assertOk()
            ->assertJsonPath('data.name', 'Yayasan Belajar Bareng');
    }

    public function test_logo_upload_accepts_png_and_rejects_non_image(): void
    {
        Storage::fake('public');
        $user = $this->createSuperAdmin();
        InstitutionProfile::create(['name' => 'Yayasan Belajar Bareng']);

        $this->actingAs($user, 'api')
            ->post('/api/v1/institution/logo', [
                'logo' => UploadedFile::fake()->image('logo.png', 120, 120),
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Yayasan Belajar Bareng');

        $logoUrl = InstitutionProfile::query()->first()->logo_url;
        $this->assertNotEmpty($logoUrl);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', parse_url($logoUrl, PHP_URL_PATH)));

        $this->actingAs($user, 'api')
            ->post('/api/v1/institution/logo', [
                'logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('message', 'Format logo harus PNG atau JPG.');
    }

    public function test_read_only_user_cannot_update_or_delete_institution_profile(): void
    {
        $this->seed([RbacSeeder::class, MenuSeeder::class]);
        $user = User::factory()->create();
        $readPermId = Permission::where('code', 'master.profile.read')->value('id');
        DB::table('user_privileges')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'permission_id' => $readPermId,
            'effect' => 'ALLOW',
            'scope_type' => 'YAYASAN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        InstitutionProfile::create(['name' => 'Yayasan Belajar Bareng']);

        $this->actingAs($user, 'api')
            ->putJson('/api/v1/institution', ['name' => 'Diubah Tanpa Izin'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($user, 'api')
            ->deleteJson('/api/v1/institution/logo')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }
}
