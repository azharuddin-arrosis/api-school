<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinanceController extends Controller
{
    use ApiResponse;

    public function invoices(Request $request): JsonResponse
    {
        $query = Invoice::with('student')
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->string('student_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')));

        $invoices = $this->applyTableQuery(
            $query,
            $request,
            ['invoice_no', 'title', 'status'],
            ['student_id', 'invoice_no', 'title', 'status', 'total_amount', 'paid_amount', 'due_date']
        );

        return $this->paginatedResponse($invoices);
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'title' => ['required', 'string', 'max:255'],
            'due_date' => ['nullable', 'date'],
            'total_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $data['invoice_no'] = 'INV-'.date('Ymd').'-'.strtoupper(Str::random(5));
        $data['paid_amount'] = 0;
        $data['status'] = 'UNPAID';

        $invoice = Invoice::create($data);

        return $this->successResponse($invoice, 'Tagihan berhasil dibuat', 201);
    }

    public function storePayment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid', 'exists:invoices,id'],
            'account_id' => ['nullable', 'uuid', 'exists:finance_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['sometimes', 'string', 'in:CASH,TRANSFER,VA,QRIS'],
            'payment_date' => ['nullable', 'date'],
        ]);

        $payment = DB::transaction(function () use ($data) {
            $invoice = Invoice::with('student')->findOrFail($data['invoice_id']);

            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'amount' => $data['amount'],
                'method' => $data['method'] ?? 'TRANSFER',
                'payment_date' => $data['payment_date'] ?? now(),
                'receipt_no' => 'RCP-'.date('Ymd').'-'.strtoupper(Str::random(5)),
            ]);

            $newPaid = $invoice->paid_amount + $data['amount'];
            $status = $newPaid >= $invoice->total_amount ? 'PAID' : 'PARTIAL';
            $invoice->update([
                'paid_amount' => $newPaid,
                'status' => $status,
            ]);

            $account = ! empty($data['account_id'])
                ? FinanceAccount::lockForUpdate()->find($data['account_id'])
                : FinanceAccount::where('is_active', true)->orderBy('created_at')->lockForUpdate()->first();

            $category = FinanceCategory::where('code', 'SPP')->where('type', 'INCOME')->first()
                ?? FinanceCategory::where('type', 'INCOME')->where('is_active', true)->orderBy('created_at')->first();

            if ($account && $category) {
                FinanceTransaction::create([
                    'transaction_no' => 'TRX-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                    'unit_id' => $invoice->student?->unit_id ?? $account->unit_id,
                    'account_id' => $account->id,
                    'category_id' => $category->id,
                    'type' => 'INCOME',
                    'amount' => $payment->amount,
                    'transaction_date' => $payment->payment_date->toDateString(),
                    'description' => "Pembayaran {$invoice->title} ({$invoice->invoice_no}) - {$payment->receipt_no}",
                    'reference_type' => 'PAYMENT',
                    'reference_id' => $payment->id,
                    'status' => 'POSTED',
                ]);

                $account->update([
                    'current_balance' => (float) $account->current_balance + (float) $payment->amount,
                ]);
            }

            return $payment;
        });

        return $this->successResponse($payment, 'Pembayaran berhasil dicatat', 201);
    }
}
