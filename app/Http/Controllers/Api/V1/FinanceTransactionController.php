<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinanceTransactionController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = FinanceTransaction::with(['account', 'category', 'unit'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('created_at');

        $this->applyTransactionFilters($query, $request);

        $transactions = $this->applyTableQuery(
            $query,
            $request,
            ['transaction_no', 'description'],
            ['type', 'account_id', 'category_id', 'status', 'unit_id']
        );

        return $this->paginatedResponse($transactions);
    }

    public function show(string $id): JsonResponse
    {
        $transaction = FinanceTransaction::with(['account', 'category', 'unit'])->findOrFail($id);

        return $this->successResponse($transaction, 'Detail transaksi keuangan');
    }

    public function summary(Request $request): JsonResponse
    {
        $baseQuery = FinanceTransaction::query()->where('status', 'POSTED');
        $this->applyTransactionFilters($baseQuery, $request);

        $income = (float) (clone $baseQuery)->where('type', 'INCOME')->sum('amount');
        $expense = (float) (clone $baseQuery)->where('type', 'EXPENSE')->sum('amount');

        $accountsQuery = FinanceAccount::query()
            ->where('is_active', true)
            ->when($request->filled('account_id'), fn ($q) => $q->where('id', $request->string('account_id')));
        $this->applyUnitScope($accountsQuery, $request, 'unit_id', true);
        $accountsBalance = (float) $accountsQuery->sum('current_balance');

        return $this->successResponse([
            'income' => $income,
            'expense' => $expense,
            'net_cashflow' => $income - $expense,
            'accounts_balance' => $accountsBalance,
        ], 'Ringkasan kas');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'uuid', 'exists:finance_accounts,id'],
            'category_id' => ['required', 'uuid', 'exists:finance_categories,id'],
            'unit_id' => ['nullable', 'uuid', 'exists:units,id'],
            'type' => ['required', 'string', 'in:INCOME,EXPENSE'],
            'amount' => ['required', 'numeric', 'min:1'],
            'transaction_date' => ['required', 'date'],
            'description' => ['nullable', 'string'],
        ]);

        $category = FinanceCategory::findOrFail($data['category_id']);
        if ($category->type !== $data['type']) {
            return $this->errorResponse(
                'Tipe kategori tidak sesuai dengan tipe transaksi.',
                'CATEGORY_TYPE_MISMATCH',
                ['category_id' => ['Kategori harus bertipe '.$data['type']]],
                422
            );
        }

        $transaction = DB::transaction(function () use ($data) {
            $account = FinanceAccount::lockForUpdate()->findOrFail($data['account_id']);

            $trx = FinanceTransaction::create([
                'transaction_no' => 'TRX-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'unit_id' => $data['unit_id'] ?? $account->unit_id,
                'account_id' => $account->id,
                'category_id' => $data['category_id'],
                'type' => $data['type'],
                'amount' => $data['amount'],
                'transaction_date' => $data['transaction_date'],
                'description' => $data['description'] ?? null,
                'reference_type' => 'MANUAL',
                'status' => 'POSTED',
            ]);

            $delta = $data['type'] === 'INCOME' ? (float) $data['amount'] : -(float) $data['amount'];
            $account->update([
                'current_balance' => (float) $account->current_balance + $delta,
            ]);

            return $trx;
        });

        return $this->successResponse(
            $transaction->load(['account', 'category', 'unit']),
            'Transaksi keuangan berhasil dicatat',
            201
        );
    }

    public function void(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'void_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $result = DB::transaction(function () use ($id, $data) {
            $transaction = FinanceTransaction::lockForUpdate()->findOrFail($id);

            if ($transaction->status === 'VOID') {
                return null;
            }

            $account = FinanceAccount::lockForUpdate()->findOrFail($transaction->account_id);
            $reverseDelta = $transaction->type === 'INCOME'
                ? -(float) $transaction->amount
                : (float) $transaction->amount;

            $account->update([
                'current_balance' => (float) $account->current_balance + $reverseDelta,
            ]);

            $transaction->update([
                'status' => 'VOID',
                'void_reason' => $data['void_reason'] ?? null,
            ]);

            return $transaction->fresh(['account', 'category', 'unit']);
        });

        if ($result === null) {
            return $this->errorResponse(
                'Transaksi sudah dibatalkan (VOID).',
                'ALREADY_VOID',
                [],
                409
            );
        }

        return $this->successResponse($result, 'Transaksi berhasil dibatalkan (VOID)');
    }

    private function applyTransactionFilters(Builder $query, Request $request): void
    {
        $query
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('account_id'), fn ($q) => $q->where('account_id', $request->string('account_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->string('category_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('transaction_date', '>=', $request->string('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('transaction_date', '<=', $request->string('date_to')));

        $this->applyUnitScope($query, $request, 'unit_id', true);
    }
}
