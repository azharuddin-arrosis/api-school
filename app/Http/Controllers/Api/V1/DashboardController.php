<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\FinanceTransaction;
use App\Models\Invoice;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Student;
use App\Models\Unit;
use App\Services\AuthorizationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    use ApiResponse;

    public function summary(Request $request, AuthorizationService $authorization): JsonResponse
    {
        $user = Auth::guard('api')->user();
        $requestedUnitId = $request->query('unit_id') ?: $request->header('X-Unit-Id');
        $requestedUnitStr = $requestedUnitId ? (string) $requestedUnitId : null;
        $scopedUnitIds = $user ? $authorization->resolveScopedUnitFilter($user, $requestedUnitStr) : null;
        $unitForPerm = $requestedUnitStr ?? ($scopedUnitIds[0] ?? null);

        $isSuperAdmin = $user && $authorization->isSuperAdmin($user);
        $can = fn (string $perm): bool => $isSuperAdmin || ($user && $authorization->allows($user, $perm, $unitForPerm));

        $payload = [
            'scope_units' => $scopedUnitIds,
            'modules' => [],
        ];

        if ($can('students.read')) {
            $studentQ = Student::query()
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']));

            $payload['modules']['students'] = [
                'total' => (clone $studentQ)->count(),
                'active' => (clone $studentQ)->where('status', 'ACTIVE')->count(),
                'prospective' => (clone $studentQ)->where('status', 'PROSPECTIVE')->count(),
            ];
        }

        if ($can('ppdb.applicants.read') || $can('ppdb.waves.read')) {
            $waveQ = PpdbWave::query()
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']));
            $appQ = PpdbApplicant::query()
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereHas('wave', fn ($w) => $w->whereIn('unit_id', $scopedUnitIds ?: ['__none__'])));

            $payload['modules']['ppdb'] = [
                'applicants_count' => $appQ->count(),
                'waves_active' => (clone $waveQ)->where('is_active', true)->count(),
            ];
        }

        if ($can('employees.read')) {
            $empQ = Employee::query()->where('is_active', true)
                ->when($scopedUnitIds !== null, fn ($q) => $q->where(fn ($sub) => $sub->whereIn('unit_id', $scopedUnitIds ?: ['__none__'])->orWhereNull('unit_id')));

            $payload['modules']['employees'] = [
                'total' => $empQ->count(),
            ];
        }

        if ($can('finance.invoices.read') || $can('finance.transactions.read')) {
            $invQ = Invoice::query()
                ->where('status', '!=', 'PAID')
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereHas('student', fn ($s) => $s->whereIn('unit_id', $scopedUnitIds ?: ['__none__'])));

            $txQ = FinanceTransaction::query()
                ->where('status', 'POSTED')
                ->whereMonth('transaction_date', now()->month)
                ->whereYear('transaction_date', now()->year)
                ->when($scopedUnitIds !== null, fn ($q) => $q->where(fn ($sub) => $sub->whereIn('unit_id', $scopedUnitIds ?: ['__none__'])->orWhereNull('unit_id')));

            $payload['modules']['finance'] = [
                'invoices_unpaid' => $invQ->count(),
                'income_this_month' => (float) (clone $txQ)->where('type', 'INCOME')->sum('amount'),
                'expense_this_month' => (float) (clone $txQ)->where('type', 'EXPENSE')->sum('amount'),
            ];
        }

        if ($can('units.read')) {
            $payload['modules']['units'] = [
                'total' => $scopedUnitIds === null ? Unit::where('is_active', true)->count() : count($scopedUnitIds),
            ];
        }

        if ($can('academic_years.read') || $can('classrooms.read')) {
            $clsQ = Classroom::query()
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']));
            $ayQ = AcademicYear::query()->where('is_active', true)
                ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds ?: ['__none__']));

            $activeAy = $ayQ->first();
            $payload['modules']['academic'] = [
                'classrooms_count' => $clsQ->count(),
                'active_academic_year' => $activeAy ? "{$activeAy->name} ({$activeAy->semester})" : null,
            ];
        }

        if ($user && ! $isSuperAdmin && $can('ppdb.self.read')) {
            $myApplicant = PpdbApplicant::with(['wave.unit', 'documents'])
                ->where('user_id', $user->id)
                ->latest('created_at')
                ->first();

            if ($myApplicant) {
                $requiredDocs = is_array($myApplicant->wave?->required_documents) ? count($myApplicant->wave->required_documents) : 0;
                $payload['modules']['ppdb_self'] = [
                    'reg_no' => $myApplicant->reg_no,
                    'full_name' => $myApplicant->full_name,
                    'status' => $myApplicant->status,
                    'wave_name' => $myApplicant->wave?->name,
                    'unit_name' => $myApplicant->wave?->unit?->name,
                    'requires_test' => (bool) ($myApplicant->wave?->requires_test ?? false),
                    'test_number' => $myApplicant->test_number,
                    'test_schedule' => $myApplicant->test_schedule,
                    'test_location' => $myApplicant->test_location,
                    'test_score' => $myApplicant->test_score !== null ? (float) $myApplicant->test_score : null,
                    'documents_count' => $myApplicant->documents->count(),
                    'required_documents_count' => $requiredDocs,
                ];
            }
        }

        return $this->successResponse($payload, 'Ringkasan dashboard sesuai role');
    }
}
