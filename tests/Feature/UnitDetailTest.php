<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Unit;
use App\Models\UnitConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitDetailTest extends TestCase
{
    use RefreshDatabase;

    private function makeUnit(array $attributes = []): Unit
    {
        return Unit::create(array_merge([
            'code' => 'SMP-01',
            'name' => 'SMP Islam Terpadu',
            'level_type' => 'SMP',
            'principal_name' => 'Dr. Siti Rahmawati, M.Pd.',
            'npsn' => '20100003',
            'sk_operasional_number' => 'SK/SMP/2020/001',
            'sk_operasional_date' => '2020-01-15',
            'accreditation' => 'A',
            'accreditation_number' => 'BAN/SMP/2024/118',
            'accreditation_year' => 2024,
            'penyelenggara' => 'Yayasan Belajar Bareng',
            'address' => 'Jl. Pendidikan No. 1, Jakarta',
            'is_active' => true,
        ], $attributes));
    }

    public function test_unit_detail_returns_legalitas_configs_and_counts(): void
    {
        $user = User::factory()->create();
        $unit = $this->makeUnit();
        $year = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'semester' => 'GANJIL',
            'is_active' => true,
            'start_date' => '2026-07-13',
            'end_date' => '2027-06-18',
        ]);
        Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $year->id,
            'grade_level' => 7,
            'name' => 'Kelas 7A',
        ]);
        UnitConfig::create([
            'unit_id' => $unit->id,
            'config_key' => 'attendance_mode',
            'config_value' => 'PER_SUBJECT',
        ]);

        $this->actingAs($user, 'api')
            ->getJson("/api/v1/units/{$unit->id}")
            ->assertOk()
            ->assertJsonPath('data.code', 'SMP-01')
            ->assertJsonPath('data.principal_name', 'Dr. Siti Rahmawati, M.Pd.')
            ->assertJsonPath('data.npsn', '20100003')
            ->assertJsonPath('data.accreditation_number', 'BAN/SMP/2024/118')
            ->assertJsonPath('data.accreditation_year', 2024)
            ->assertJsonPath('data.active_academic_year.semester', 'GANJIL')
            ->assertJsonPath('data.classrooms_count', 1)
            ->assertJsonPath('data.students_count', 0)
            ->assertJsonPath('data.rooms_count', 0)
            ->assertJsonPath('data.configs.attendance_mode', 'PER_SUBJECT');
    }

    public function test_duplicate_npsn_is_rejected_on_create(): void
    {
        $user = User::factory()->create();
        $this->makeUnit();

        $this->actingAs($user, 'api')
            ->postJson('/api/v1/units', [
                'code' => 'SMA-01',
                'name' => 'SMA Islam Terpadu',
                'level_type' => 'SMA',
                'npsn' => '20100003',
            ])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['npsn']]]);
    }

    public function test_level_type_is_locked_once_unit_has_classrooms(): void
    {
        $user = User::factory()->create();
        $unit = $this->makeUnit();
        $year = AcademicYear::create([
            'unit_id' => $unit->id,
            'name' => '2026/2027',
            'semester' => 'GANJIL',
            'is_active' => true,
            'start_date' => '2026-07-13',
            'end_date' => '2027-06-18',
        ]);
        Classroom::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $year->id,
            'grade_level' => 7,
            'name' => 'Kelas 7A',
        ]);

        $this->actingAs($user, 'api')
            ->patchJson("/api/v1/units/{$unit->id}", ['level_type' => 'SMA'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'LEVEL_LOCKED');

        $this->assertSame('SMP', $unit->fresh()->level_type);
    }
}
