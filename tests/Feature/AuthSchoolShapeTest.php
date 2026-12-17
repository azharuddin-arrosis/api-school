<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Unit;
use App\Models\UnitConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthSchoolShapeTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_school_shape_without_company_mapping(): void
    {
        $user = User::factory()->create(['email' => 'admin@sekolah.id', 'password' => bcrypt('password')]);
        $unit = Unit::create([
            'code' => 'SMP-01',
            'name' => 'SMP Islam Terpadu',
            'level_type' => 'SMP',
            'principal_name' => 'Dr. Siti Rahmawati, M.Pd.',
            'npsn' => '20100003',
            'sk_operasional_number' => 'SK/SMP/2020/001',
            'sk_operasional_date' => '2020-01-15',
            'accreditation' => 'A',
            'penyelenggara' => 'Yayasan Belajar Bareng',
            'address' => 'Jl. Pendidikan No. 1, Jakarta',
            'is_active' => true,
        ]);
        AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'semester' => 'GANJIL',
            'is_active' => true,
            'start_date' => '2026-07-13',
            'end_date' => '2027-06-18',
        ]);
        UnitConfig::create([
            'unit_id' => $unit->id,
            'config_key' => 'attendance_mode',
            'config_value' => 'PER_SUBJECT',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@sekolah.id',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.email', 'admin@sekolah.id')
            ->assertJsonPath('data.active_unit.name', 'SMP Islam Terpadu')
            ->assertJsonPath('data.units.0.code', 'SMP-01')
            ->assertJsonPath('data.units.0.principal_name', 'Dr. Siti Rahmawati, M.Pd.')
            ->assertJsonPath('data.units.0.npsn', '20100003')
            ->assertJsonPath('data.units.0.sk_operasional_number', 'SK/SMP/2020/001')
            ->assertJsonPath('data.units.0.accreditation', 'A')
            ->assertJsonPath('data.units.0.active_academic_year.name', '2026/2027')
            ->assertJsonPath('data.units.0.active_academic_year.semester', 'GANJIL')
            ->assertJsonPath('data.units.0.configs.attendance_mode', 'PER_SUBJECT')
            ->assertJsonPath('data.unit_configs.attendance_mode', 'PER_SUBJECT')
            ->assertJsonStructure(['data' => ['access_token', 'token_type', 'expires_in']])
            ->assertJsonMissingPath('data.active_tenant')
            ->assertJsonMissingPath('data.user.available_companies');

        $this->assertNotEmpty($response->json('data.access_token'));
        $this->assertInstanceOf(User::class, $user);
    }

    public function test_me_respects_x_unit_id_header(): void
    {
        $user = User::factory()->create();
        $smp = Unit::create(['code' => 'SMP-01', 'name' => 'SMP Islam Terpadu', 'level_type' => 'SMP', 'is_active' => true]);
        $sd = Unit::create(['code' => 'SD-01', 'name' => 'SD Islam Terpadu', 'level_type' => 'SD', 'is_active' => true]);
        UnitConfig::create(['unit_id' => $sd->id, 'config_key' => 'attendance_mode', 'config_value' => 'DAILY']);

        $this->actingAs($user, 'api')
            ->withHeader('X-Unit-Id', $sd->id)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.active_unit.code', 'SD-01')
            ->assertJsonPath('data.unit_configs.attendance_mode', 'DAILY');

        $this->assertSame('SMP-01', $smp->code);
    }
}
