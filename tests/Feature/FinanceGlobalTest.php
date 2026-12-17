<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\FinanceAccountController;
use App\Http\Controllers\Api\V1\FinanceCategoryController;
use App\Http\Controllers\Api\V1\FinanceTransactionController;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FinanceGlobalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1')->middleware('auth:api')->group(function () {
            Route::get('/finance/accounts', [FinanceAccountController::class, 'index']);
            Route::get('/finance/accounts/{id}', [FinanceAccountController::class, 'show']);
            Route::post('/finance/accounts', [FinanceAccountController::class, 'store']);
            Route::put('/finance/accounts/{id}', [FinanceAccountController::class, 'update']);
            Route::delete('/finance/accounts/{id}', [FinanceAccountController::class, 'destroy']);

            Route::get('/finance/categories', [FinanceCategoryController::class, 'index']);
            Route::get('/finance/categories/{id}', [FinanceCategoryController::class, 'show']);
            Route::post('/finance/categories', [FinanceCategoryController::class, 'store']);
            Route::put('/finance/categories/{id}', [FinanceCategoryController::class, 'update']);
            Route::delete('/finance/categories/{id}', [FinanceCategoryController::class, 'destroy']);

            Route::get('/finance/transactions/summary', [FinanceTransactionController::class, 'summary']);
            Route::get('/finance/transactions', [FinanceTransactionController::class, 'index']);
            Route::get('/finance/transactions/{id}', [FinanceTransactionController::class, 'show']);
            Route::post('/finance/transactions', [FinanceTransactionController::class, 'store']);
            Route::post('/finance/transactions/{id}/void', [FinanceTransactionController::class, 'void']);
        });
    }

    public function test_create_finance_account_and_category(): void
    {
        $user = User::factory()->create();

        $accountRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/accounts', [
                'code' => 'KAS-YYS',
                'name' => 'Kas Utama Yayasan',
                'type' => 'CASH',
                'current_balance' => 1000000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'KAS-YYS')
            ->assertJsonPath('data.current_balance', '1000000.00');

        $this->assertDatabaseHas('finance_accounts', [
            'id' => $accountRes->json('data.id'),
            'code' => 'KAS-YYS',
        ]);

        $catRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/categories', [
                'code' => 'OPS-ATK',
                'name' => 'Belanja ATK',
                'type' => 'EXPENSE',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'OPS-ATK')
            ->assertJsonPath('data.type', 'EXPENSE');

        $this->assertDatabaseHas('finance_categories', [
            'id' => $catRes->json('data.id'),
            'code' => 'OPS-ATK',
        ]);
    }

    public function test_income_and_expense_transactions_update_account_balance(): void
    {
        $user = User::factory()->create();

        $account = FinanceAccount::create([
            'code' => 'BANK-BSI',
            'name' => 'Bank Syariah Indonesia',
            'type' => 'BANK',
            'bank_name' => 'BSI',
            'account_number' => '700123456',
            'current_balance' => 500000,
            'is_active' => true,
        ]);

        $incomeCategory = FinanceCategory::create([
            'code' => 'BOS',
            'name' => 'Dana BOS',
            'type' => 'INCOME',
            'is_active' => true,
        ]);

        $expenseCategory = FinanceCategory::create([
            'code' => 'LISTRIK',
            'name' => 'Listrik & Internet',
            'type' => 'EXPENSE',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/transactions', [
                'account_id' => $account->id,
                'category_id' => $incomeCategory->id,
                'type' => 'INCOME',
                'amount' => 2000000,
                'transaction_date' => '2026-12-17',
                'description' => 'Dana BOS Tahap 1',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'POSTED');

        $this->assertSame('2500000.00', (string) $account->fresh()->current_balance);

        $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/transactions', [
                'account_id' => $account->id,
                'category_id' => $expenseCategory->id,
                'type' => 'EXPENSE',
                'amount' => 350000,
                'transaction_date' => '2026-12-17',
                'description' => 'Bayar listrik bulan Desember',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'POSTED');

        $this->assertSame('2150000.00', (string) $account->fresh()->current_balance);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/finance/transactions/summary')
            ->assertOk()
            ->assertJsonPath('data.income', 2000000)
            ->assertJsonPath('data.expense', 350000)
            ->assertJsonPath('data.net_cashflow', 1650000)
            ->assertJsonPath('data.accounts_balance', 2150000);
    }

    public function test_void_transaction_reverses_balance_and_double_void_returns_409(): void
    {
        $user = User::factory()->create();

        $account = FinanceAccount::create([
            'code' => 'KAS-01',
            'name' => 'Kas Operasional',
            'type' => 'CASH',
            'current_balance' => 1000000,
            'is_active' => true,
        ]);

        $expenseCategory = FinanceCategory::create([
            'code' => 'ATK',
            'name' => 'Pembelian ATK',
            'type' => 'EXPENSE',
            'is_active' => true,
        ]);

        $txRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/transactions', [
                'account_id' => $account->id,
                'category_id' => $expenseCategory->id,
                'type' => 'EXPENSE',
                'amount' => 250000,
                'transaction_date' => '2026-12-17',
                'description' => 'Beli kertas HVS',
            ])
            ->assertStatus(201);

        $txId = $txRes->json('data.id');
        $this->assertSame('750000.00', (string) $account->fresh()->current_balance);

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/finance/transactions/{$txId}/void", [
                'void_reason' => 'Salah input nominal',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'VOID')
            ->assertJsonPath('data.void_reason', 'Salah input nominal');

        $this->assertSame('1000000.00', (string) $account->fresh()->current_balance);

        $this->actingAs($user, 'api')
            ->postJson("/api/v1/finance/transactions/{$txId}/void", [
                'void_reason' => 'Double void',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ALREADY_VOID');
    }

    public function test_store_payment_auto_posts_income_to_finance_transactions(): void
    {
        $user = User::factory()->create();

        $unit = Unit::create([
            'code' => 'SD-01',
            'name' => 'SD Islam Terpadu',
            'level_type' => 'SD',
            'is_active' => true,
        ]);

        $student = Student::create([
            'unit_id' => $unit->id,
            'nis' => '20260001',
            'full_name' => 'Ahmad Fauzi',
            'status' => 'ACTIVE',
        ]);

        $invoice = Invoice::create([
            'student_id' => $student->id,
            'invoice_no' => 'INV-20261217-001',
            'title' => 'SPP Desember 2026',
            'total_amount' => 500000,
            'paid_amount' => 0,
            'status' => 'UNPAID',
        ]);

        $account = FinanceAccount::create([
            'unit_id' => $unit->id,
            'code' => 'KAS-SD',
            'name' => 'Kas SD',
            'type' => 'CASH',
            'current_balance' => 100000,
            'is_active' => true,
        ]);

        $sppCategory = FinanceCategory::create([
            'code' => 'SPP',
            'name' => 'Pembayaran SPP',
            'type' => 'INCOME',
            'is_system' => true,
            'is_active' => true,
        ]);

        $payRes = $this->actingAs($user, 'api')
            ->postJson('/api/v1/finance/payments', [
                'invoice_id' => $invoice->id,
                'account_id' => $account->id,
                'amount' => 500000,
                'method' => 'CASH',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $paymentId = $payRes->json('data.id');

        $this->assertSame('600000.00', (string) $account->fresh()->current_balance);
        $this->assertSame('PAID', $invoice->fresh()->status);

        $trx = FinanceTransaction::where('reference_type', 'PAYMENT')
            ->where('reference_id', $paymentId)
            ->first();

        $this->assertNotNull($trx);
        $this->assertSame('INCOME', $trx->type);
        $this->assertSame('POSTED', $trx->status);
        $this->assertSame($account->id, $trx->account_id);
        $this->assertSame($sppCategory->id, $trx->category_id);
        $this->assertSame('500000.00', (string) $trx->amount);
    }
}
