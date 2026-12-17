<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceAccountController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = FinanceAccount::with('unit')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('code');

        $this->applyUnitScope($query, $request, 'unit_id', true);

        $accounts = $this->applyTableQuery(
            $query,
            $request,
            ['code', 'name', 'account_number', 'bank_name'],
            ['type', 'unit_id', 'is_active']
        );

        return $this->paginatedResponse($accounts);
    }

    public function show(string $id): JsonResponse
    {
        $account = FinanceAccount::with('unit')->findOrFail($id);

        return $this->successResponse($account, 'Detail akun kas/bank');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'code' => ['required', 'string', 'max:30', 'unique:finance_accounts,code'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['sometimes', 'string', 'in:CASH,BANK'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'current_balance' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $account = FinanceAccount::create([
            'unit_id' => $data['unit_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => $data['type'] ?? 'CASH',
            'account_number' => $data['account_number'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'current_balance' => $data['current_balance'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->successResponse($account->load('unit'), 'Akun kas/bank berhasil dibuat', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $account = FinanceAccount::findOrFail($id);

        $data = $request->validate([
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'code' => ['sometimes', 'string', 'max:30', Rule::unique('finance_accounts', 'code')->ignore($account->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'type' => ['sometimes', 'string', 'in:CASH,BANK'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $account->update($data);

        return $this->successResponse($account->fresh('unit'), 'Akun kas/bank berhasil diperbarui');
    }

    public function destroy(string $id): JsonResponse
    {
        $account = FinanceAccount::findOrFail($id);

        if ($account->transactions()->exists()) {
            return $this->errorResponse(
                'Akun tidak dapat dihapus karena sudah memiliki riwayat transaksi.',
                'ACCOUNT_IN_USE',
                [],
                409
            );
        }

        $account->delete();

        return $this->successResponse(null, 'Akun kas/bank berhasil dihapus');
    }
}
