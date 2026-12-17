<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ConfigHelper;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\UnitConfig;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $units = $this->applyTableQuery(
            Unit::with(['activeAcademicYear', 'principal']),
            $request,
            ['code', 'name', 'level_type', 'principal_name'],
            ['code', 'name', 'level_type', 'principal_id', 'is_active']
        );

        return $this->paginatedResponse($units);
    }

    public function show(string $id): JsonResponse
    {
        $unit = Unit::with(['activeAcademicYear', 'principal'])
            ->withCount(['students', 'classrooms', 'rooms'])
            ->findOrFail($id);

        $data = $unit->toArray();
        $data['configs'] = UnitConfig::where('unit_id', $unit->id)
            ->pluck('config_value', 'config_key');

        return $this->successResponse($data, 'Detail unit');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:units,code'],
            'name' => ['required', 'string', 'max:255'],
            'level_type' => ['required', 'string', 'in:TK,SD,SMP,SMA,SMK'],
            'principal_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'principal_name' => ['nullable', 'string', 'max:255'],
            'npsn' => ['nullable', 'string', 'max:30', 'unique:units,npsn'],
            'sk_operasional_number' => ['nullable', 'string', 'max:100'],
            'sk_operasional_date' => ['nullable', 'date'],
            'accreditation' => ['nullable', 'string', 'in:A,B,C,BELUM'],
            'accreditation_number' => ['nullable', 'string', 'max:100'],
            'accreditation_year' => ['nullable', 'integer', 'between:1900,2100'],
            'penyelenggara' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['principal_id'])) {
            $data['principal_name'] = Employee::find($data['principal_id'])?->full_name ?? ($data['principal_name'] ?? null);
        }

        $unit = Unit::create($data);

        return $this->successResponse($unit, 'Unit berhasil dibuat', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $unit = Unit::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'level_type' => ['sometimes', 'string', 'in:TK,SD,SMP,SMA,SMK'],
            'principal_id' => ['nullable', 'uuid', 'exists:employees,id'],
            'principal_name' => ['nullable', 'string', 'max:255'],
            'npsn' => ['nullable', 'string', 'max:30', Rule::unique('units', 'npsn')->ignore($unit->id)],
            'sk_operasional_number' => ['nullable', 'string', 'max:100'],
            'sk_operasional_date' => ['nullable', 'date'],
            'accreditation' => ['nullable', 'string', 'in:A,B,C,BELUM'],
            'accreditation_number' => ['nullable', 'string', 'max:100'],
            'accreditation_year' => ['nullable', 'integer', 'between:1900,2100'],
            'penyelenggara' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['level_type']) && $data['level_type'] !== $unit->level_type) {
            $inUse = $unit->students()->exists() || $unit->classrooms()->exists();
            if ($inUse) {
                return $this->errorResponse(
                    'Jenjang tidak dapat diubah karena unit sudah memiliki siswa atau rombel.',
                    'LEVEL_LOCKED',
                    [],
                    409
                );
            }
        }

        if (array_key_exists('principal_id', $data)) {
            $data['principal_name'] = $data['principal_id']
                ? (Employee::find($data['principal_id'])?->full_name ?? $unit->principal_name)
                : null;
        }

        $unit->update($data);

        return $this->successResponse($unit, 'Unit berhasil diperbarui');
    }

    public function configs(string $unitId): JsonResponse
    {
        $configs = UnitConfig::where('unit_id', $unitId)->get();

        return $this->successResponse($configs);
    }

    public function updateConfigs(Request $request, string $unitId): JsonResponse
    {
        Unit::findOrFail($unitId);
        $data = $request->validate([
            'configs' => ['required', 'array'],
            'configs.*.config_key' => ['required', 'string', 'max:100'],
            'configs.*.config_value' => ['nullable', 'string'],
        ]);

        $updated = [];
        foreach ($data['configs'] as $item) {
            $updated[] = UnitConfig::updateOrCreate(
                ['unit_id' => $unitId, 'config_key' => $item['config_key']],
                ['config_value' => $item['config_value'] ?? null]
            );
        }

        ConfigHelper::clearCache($unitId);

        return $this->successResponse($updated, 'Konfigurasi unit diperbarui');
    }
}
