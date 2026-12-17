<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FeeTariff;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeeTariffController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = FeeTariff::with(['unit', 'academicYear', 'ppdbWave'])
            ->when($request->filled('grade_level'), fn ($q) => $q->where('grade_level', $request->integer('grade_level')))
            ->when($request->filled('fee_type'), fn ($q) => $q->where('fee_type', $request->string('fee_type')))
            ->when($request->filled('ppdb_wave_id'), fn ($q) => $q->where('ppdb_wave_id', $request->string('ppdb_wave_id')))
            ->when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->string('academic_year_id')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('code');

        $this->applyUnitScope($query, $request);

        $tariffs = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name', 'fee_type'],
            ['unit_id', 'grade_level', 'fee_type', 'ppdb_wave_id', 'academic_year_id', 'billing_cycle', 'is_active']
        );

        return $this->paginatedResponse($tariffs);
    }

    public function show(string $id): JsonResponse
    {
        $tariff = FeeTariff::with(['unit', 'academicYear', 'ppdbWave'])->findOrFail($id);

        return $this->successResponse($tariff, 'Detail tarif keuangan');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'grade_level' => ['nullable', 'integer', 'min:1', 'max:12'],
            'ppdb_wave_id' => ['nullable', 'uuid', 'exists:ppdb_waves,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'fee_type' => ['required', 'string', 'in:REGISTRATION,ENROLLMENT,SPP_MONTHLY,BOOK,UNIFORM,OTHER'],
            'amount' => ['required', 'numeric', 'min:0'],
            'billing_cycle' => ['sometimes', 'string', 'in:ONCE,MONTHLY,SEMESTERLY,YEARLY'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $tariff = FeeTariff::create([
            'unit_id' => $data['unit_id'],
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'grade_level' => $data['grade_level'] ?? null,
            'ppdb_wave_id' => $data['ppdb_wave_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'fee_type' => $data['fee_type'],
            'amount' => $data['amount'],
            'billing_cycle' => $data['billing_cycle'] ?? 'MONTHLY',
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->successResponse(
            $tariff->load(['unit', 'academicYear', 'ppdbWave']),
            'Tarif keuangan berhasil dibuat',
            201
        );
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $tariff = FeeTariff::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['sometimes', 'uuid', 'exists:units,id'],
            'academic_year_id' => ['nullable', 'uuid', 'exists:academic_years,id'],
            'grade_level' => ['nullable', 'integer', 'min:1', 'max:12'],
            'ppdb_wave_id' => ['nullable', 'uuid', 'exists:ppdb_waves,id'],
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:150'],
            'fee_type' => ['sometimes', 'string', 'in:REGISTRATION,ENROLLMENT,SPP_MONTHLY,BOOK,UNIFORM,OTHER'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'billing_cycle' => ['sometimes', 'string', 'in:ONCE,MONTHLY,SEMESTERLY,YEARLY'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $tariff->update($data);

        return $this->successResponse(
            $tariff->fresh(['unit', 'academicYear', 'ppdbWave']),
            'Tarif keuangan berhasil diperbarui'
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $tariff = FeeTariff::findOrFail($id);
        $tariff->delete();

        return $this->successResponse(null, 'Tarif keuangan berhasil dihapus');
    }
}
