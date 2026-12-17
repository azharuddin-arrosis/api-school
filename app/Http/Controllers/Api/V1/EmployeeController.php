<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Employee::with(['position', 'unit'])
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->filled('position_id'), fn ($q) => $q->where('position_id', $request->string('position_id')));

        $this->applyUnitScope($query, $request, 'unit_id', true);

        $employees = $this->applyTableQuery(
            $query,
            $request,
            ['nip', 'nuptk', 'full_name', 'category', 'employment_status', 'phone', 'email'],
            ['nip', 'nuptk', 'full_name', 'category', 'employment_status', 'position_id', 'unit_id', 'is_active']
        );

        return $this->paginatedResponse($employees);
    }

    public function show(string $id): JsonResponse
    {
        $employee = Employee::with(['position.parent', 'unit', 'assignments.unit', 'assignments.position'])
            ->findOrFail($id);

        return $this->successResponse($employee);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nip' => ['nullable', 'string', 'max:50', 'unique:employees,nip'],
            'nuptk' => ['nullable', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'in:TEACHER,STAFF'],
            'employment_status' => ['sometimes', 'string', 'in:PERMANENT,CONTRACT,HONORARY'],
            'position_id' => ['nullable', 'uuid', 'exists:positions,id'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'join_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $employee = Employee::create($data);

        return $this->successResponse($employee->load(['position', 'unit']), 'Data pegawai berhasil disimpan', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);
        $data = $request->validate([
            'nip' => ['nullable', 'string', 'max:50', 'unique:employees,nip,'.$employee->id],
            'nuptk' => ['nullable', 'string', 'max:50'],
            'full_name' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'in:TEACHER,STAFF'],
            'employment_status' => ['sometimes', 'string', 'in:PERMANENT,CONTRACT,HONORARY'],
            'position_id' => ['nullable', 'uuid', 'exists:positions,id'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'join_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $employee->update($data);

        return $this->successResponse($employee->fresh(['position', 'unit']), 'Data pegawai berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $employee = Employee::findOrFail($id);
        $employee->delete();

        return $this->successResponse(null, 'Data pegawai berhasil dihapus');
    }
}
