<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EmployeeAttendanceController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\ExtracurricularController;
use App\Http\Controllers\Api\V1\FeeTariffController;
use App\Http\Controllers\Api\V1\FinanceAccountController;
use App\Http\Controllers\Api\V1\FinanceCategoryController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\FinancePayrollController;
use App\Http\Controllers\Api\V1\FinanceTransactionController;
use App\Http\Controllers\Api\V1\GradeController;
use App\Http\Controllers\Api\V1\GradeMajorController;
use App\Http\Controllers\Api\V1\InstitutionController;
use App\Http\Controllers\Api\V1\LandingSettingController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PositionController;
use App\Http\Controllers\Api\V1\PpdbController;
use App\Http\Controllers\Api\V1\PublicPortalController;
use App\Http\Controllers\Api\V1\PublicPostController;
use App\Http\Controllers\Api\V1\RbacController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentLeaveController;
use App\Http\Controllers\Api\V1\TeachingSessionController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Models\Student;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/ppdb/public/register', [PpdbController::class, 'register']);
    Route::get('/ppdb/public/waves/{slug}', [PpdbController::class, 'publicWave']);
    // Profil instansi untuk tampilan publik (login & PPDB): field tampilan saja, PUT tetap wajib auth.
    Route::get('/institution', [InstitutionController::class, 'show']);

    // Portal publik (landing page, berita/pengumuman, cek status PPDB)
    Route::get('/public/home', [PublicPortalController::class, 'home']);
    Route::get('/public/posts', [PublicPortalController::class, 'posts']);
    Route::get('/public/posts/{slug}', [PublicPortalController::class, 'showPost']);
    Route::post('/public/posts/{slug}/like', [PublicPortalController::class, 'likePost']);
    Route::post('/public/posts/{slug}/comments', [PublicPortalController::class, 'storeComment']);
    Route::post('/public/ppdb/check-status', [PublicPortalController::class, 'checkPpdbStatus']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/refresh', [AuthController::class, 'refresh']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // RBAC: roles, permission matrix, user assignments, dan direct privileges.
        Route::prefix('rbac')->group(function () {
            Route::get('/roles', [RbacController::class, 'roles']);
            Route::post('/roles', [RbacController::class, 'storeRole']);
            Route::get('/roles/{id}', [RbacController::class, 'showRole']);
            Route::patch('/roles/{id}', [RbacController::class, 'updateRole']);
            Route::delete('/roles/{id}', [RbacController::class, 'destroyRole']);
            Route::get('/permissions', [RbacController::class, 'permissions']);
            Route::get('/menus', [RbacController::class, 'menus']);
            Route::get('/matrix', [RbacController::class, 'matrix']);
            Route::get('/users', [RbacController::class, 'users']);
            Route::post('/users', [RbacController::class, 'storeUser']);
            Route::get('/users/{id}', [RbacController::class, 'showUser']);
            Route::patch('/users/{id}', [RbacController::class, 'updateUser']);
            Route::post('/users/{id}/reset-password', [RbacController::class, 'resetUserPassword']);
            Route::get('/assignments', [RbacController::class, 'assignments']);
            Route::post('/assignments', [RbacController::class, 'storeAssignment']);
            Route::patch('/assignments/{id}', [RbacController::class, 'updateAssignment']);
            Route::delete('/assignments/{id}', [RbacController::class, 'destroyAssignment']);
            Route::get('/privileges', [RbacController::class, 'privileges']);
            Route::post('/privileges', [RbacController::class, 'storePrivilege']);
            Route::patch('/privileges/{id}', [RbacController::class, 'updatePrivilege']);
            Route::delete('/privileges/{id}', [RbacController::class, 'destroyPrivilege']);
        });

        // Profil Instansi (konfigurasi institusi, PRD 01/M01); GET publik ada di atas, update wajib auth + permission.
        Route::put('/institution', [InstitutionController::class, 'update'])->middleware('permission:master.profile.update');
        Route::post('/institution/logo', [InstitutionController::class, 'uploadLogo'])->middleware('permission:master.profile.update');
        Route::delete('/institution/logo', [InstitutionController::class, 'deleteLogo'])->middleware('permission:master.profile.delete');

        // Pengaturan Landing Page & Artikel Publik
        Route::get('/landing-settings', [LandingSettingController::class, 'show'])->middleware('permission:master.profile.read');
        Route::put('/landing-settings', [LandingSettingController::class, 'update'])->middleware('permission:master.profile.update');
        Route::get('/public-posts', [PublicPostController::class, 'index'])->middleware('permission:master.profile.read');
        Route::post('/public-posts', [PublicPostController::class, 'store'])->middleware('permission:master.profile.update');
        Route::get('/public-posts/{id}', [PublicPostController::class, 'show'])->middleware('permission:master.profile.read');
        Route::put('/public-posts/{id}', [PublicPostController::class, 'update'])->middleware('permission:master.profile.update');
        Route::patch('/public-posts/{id}', [PublicPostController::class, 'update'])->middleware('permission:master.profile.update');
        Route::delete('/public-posts/{id}', [PublicPostController::class, 'destroy'])->middleware('permission:master.profile.update');

        // Units & Configs
        Route::get('/units', [UnitController::class, 'index']);
        Route::post('/units', [UnitController::class, 'store']);
        Route::patch('/units/{id}', [UnitController::class, 'update']);
        Route::get('/units/{id}', [UnitController::class, 'show']);
        Route::get('/units/{unitId}/configs', [UnitController::class, 'configs']);
        Route::put('/units/{unitId}/configs', [UnitController::class, 'updateConfigs']);

        // Academic Years (unit-scoped)
        Route::get('/academic-years', [AcademicYearController::class, 'index']);
        Route::get('/academic-years/{id}', [AcademicYearController::class, 'show']);
        Route::post('/academic-years', [AcademicYearController::class, 'store'])->middleware('permission:academic_years.create');
        Route::patch('/academic-years/{id}', [AcademicYearController::class, 'update'])->middleware('permission:academic_years.update');
        Route::post('/academic-years/{id}/activate', [AcademicYearController::class, 'activate'])->middleware('permission:academic_years.approve');
        Route::delete('/academic-years/{id}', [AcademicYearController::class, 'destroy'])->middleware('permission:academic_years.delete');
        // Rooms & Grade Majors (unit-scoped)
        Route::get('/rooms', [RoomController::class, 'index']);
        Route::get('/rooms/{id}', [RoomController::class, 'show']);
        Route::post('/rooms', [RoomController::class, 'store']);
        Route::patch('/rooms/{id}', [RoomController::class, 'update']);
        Route::delete('/rooms/{id}', [RoomController::class, 'destroy']);

        Route::get('/grade-majors', [GradeMajorController::class, 'index']);
        Route::get('/grade-majors/{id}', [GradeMajorController::class, 'show']);
        Route::post('/grade-majors', [GradeMajorController::class, 'store'])->middleware('permission:grade_majors.create');
        Route::patch('/grade-majors/{id}', [GradeMajorController::class, 'update'])->middleware('permission:grade_majors.update');
        Route::delete('/grade-majors/{id}', [GradeMajorController::class, 'destroy'])->middleware('permission:grade_majors.delete');
        Route::get('/subjects', function (Request $request) {
            $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
            $q = DB::table('subjects')->whereNull('deleted_at');
            if ($s = $request->query('search')) {
                $q->where('name', 'like', "%{$s}%");
            }
            $p = $q->orderByDesc('created_at')->paginate($perPage);

            return response()->json([
                'success' => true, 'message' => 'OK', 'data' => $p->items(),
                'pagination' => ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total_items' => $p->total(), 'total_pages' => $p->lastPage()],
            ]);
        });
        // Classrooms (Rombongan Belajar)
        Route::get('/classrooms', [ClassroomController::class, 'index']);
        Route::get('/classrooms/{id}', [ClassroomController::class, 'show']);
        Route::post('/classrooms', [ClassroomController::class, 'store']);
        Route::patch('/classrooms/{id}', [ClassroomController::class, 'update']);
        Route::delete('/classrooms/{id}', [ClassroomController::class, 'destroy']);

        // PPDB
        Route::get('/ppdb/me', [PpdbController::class, 'me'])->middleware('permission:ppdb.self.read');
        Route::post('/ppdb/me', [PpdbController::class, 'updateMe'])->middleware('permission:ppdb.self.update');
        Route::get('/ppdb/requirement-templates', [PpdbController::class, 'requirementTemplates'])->middleware('permission:ppdb.templates.read,ppdb.waves.read');
        Route::get('/ppdb/requirement-templates/{id}', [PpdbController::class, 'showRequirementTemplate'])->middleware('permission:ppdb.templates.read,ppdb.waves.read');
        Route::post('/ppdb/requirement-templates', [PpdbController::class, 'storeRequirementTemplate'])->middleware('permission:ppdb.templates.create,ppdb.waves.create');
        Route::patch('/ppdb/requirement-templates/{id}', [PpdbController::class, 'updateRequirementTemplate'])->middleware('permission:ppdb.templates.update,ppdb.waves.update');
        Route::delete('/ppdb/requirement-templates/{id}', [PpdbController::class, 'deleteRequirementTemplate'])->middleware('permission:ppdb.templates.delete,ppdb.waves.delete');
        Route::get('/ppdb/waves', [PpdbController::class, 'waves'])->middleware('permission:ppdb.waves.read');
        Route::get('/ppdb/waves/{id}', [PpdbController::class, 'showWave'])->middleware('permission:ppdb.waves.read');
        Route::post('/ppdb/waves', [PpdbController::class, 'storeWave'])->middleware('permission:ppdb.waves.create');
        Route::patch('/ppdb/waves/{id}', [PpdbController::class, 'updateWave'])->middleware('permission:ppdb.waves.update');
        Route::delete('/ppdb/waves/{id}', [PpdbController::class, 'destroyWave'])->middleware('permission:ppdb.waves.delete');
        Route::get('/ppdb/applicants', [PpdbController::class, 'applicants'])->middleware('permission:ppdb.applicants.read');
        Route::get('/ppdb/applicants/{id}', [PpdbController::class, 'showApplicant'])->middleware('permission:ppdb.applicants.read');
        Route::post('/ppdb/applicants/{id}/resend-registration-email', [PpdbController::class, 'resendRegistrationEmail'])->middleware('permission:ppdb.applicants.update');
        Route::patch('/ppdb/applicants/{id}/verify', [PpdbController::class, 'verify'])->middleware('permission:ppdb.verification.approve');
        Route::post('/ppdb/applicants/{id}/convert', [PpdbController::class, 'convert'])->middleware('permission:ppdb.verification.approve');

        // Students
        Route::get('/students/summary', [StudentController::class, 'summary']);
        Route::post('/students/bulk-placement', [StudentController::class, 'bulkPlacement']);
        Route::post('/students/bulk-distribute', [StudentController::class, 'bulkDistribute']);
        Route::get('/students', [StudentController::class, 'index']);
        Route::get('/students/{id}', [StudentController::class, 'show']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::patch('/students/{id}', [StudentController::class, 'update']);
        Route::post('/students/{id}/status', [StudentController::class, 'changeStatus']);
        Route::post('/students/{id}/classroom', [StudentController::class, 'assignClassroom']);

        // Student Leaves & Permits
        Route::get('/student-leaves', [StudentLeaveController::class, 'index']);
        Route::post('/student-leaves', [StudentLeaveController::class, 'store']);
        Route::post('/student-leaves/{id}/approve', [StudentLeaveController::class, 'approve']);

        // Schedules
        Route::get('/schedules', [ScheduleController::class, 'index']);
        Route::post('/schedules', [ScheduleController::class, 'store']);
        Route::delete('/schedules/{id}', [ScheduleController::class, 'destroy']);

        // Grades & Report Cards
        Route::get('/grades', [GradeController::class, 'index']);
        Route::post('/grades', [GradeController::class, 'store']);
        Route::get('/report-cards', [GradeController::class, 'reportCards']);
        Route::post('/report-cards/generate', [GradeController::class, 'generateReportCard']);
        Route::post('/report-cards/{id}/approve', [GradeController::class, 'approveReportCard']);

        // Employees & Positions (HRIS)
        Route::get('/positions/tree', [PositionController::class, 'tree']);
        Route::get('/positions', [PositionController::class, 'index']);
        Route::get('/positions/{id}', [PositionController::class, 'show']);
        Route::post('/positions', [PositionController::class, 'store']);
        Route::patch('/positions/{id}', [PositionController::class, 'update']);
        Route::delete('/positions/{id}', [PositionController::class, 'destroy']);

        Route::get('/employees', [EmployeeController::class, 'index']);
        Route::get('/employees/{id}', [EmployeeController::class, 'show']);
        Route::post('/employees', [EmployeeController::class, 'store']);
        Route::patch('/employees/{id}', [EmployeeController::class, 'update']);
        Route::delete('/employees/{id}', [EmployeeController::class, 'destroy']);

        // HRIS Activities (Attendances, Leaves, Overtimes, Teaching, Extracurriculars)
        Route::get('/employee-attendances', [EmployeeAttendanceController::class, 'index']);
        Route::post('/employee-attendances', [EmployeeAttendanceController::class, 'store']);
        Route::get('/leave-requests', [EmployeeAttendanceController::class, 'leaves']);
        Route::post('/leave-requests', [EmployeeAttendanceController::class, 'storeLeave']);
        Route::post('/leave-requests/{id}/approve', [EmployeeAttendanceController::class, 'approveLeave']);
        Route::get('/employee-overtimes', [EmployeeAttendanceController::class, 'overtimes']);
        Route::post('/employee-overtimes', [EmployeeAttendanceController::class, 'storeOvertime']);
        Route::post('/employee-overtimes/{id}/approve', [EmployeeAttendanceController::class, 'approveOvertime']);

        Route::get('/teaching/assignments', [TeachingSessionController::class, 'assignments']);
        Route::post('/teaching/assignments', [TeachingSessionController::class, 'storeAssignment']);
        Route::get('/teaching/sessions', [TeachingSessionController::class, 'sessions']);
        Route::post('/teaching/sessions', [TeachingSessionController::class, 'storeSession']);

        Route::get('/extracurriculars', [ExtracurricularController::class, 'index']);
        Route::get('/extracurriculars/{id}', [ExtracurricularController::class, 'show']);
        Route::post('/extracurriculars', [ExtracurricularController::class, 'store']);
        Route::patch('/extracurriculars/{id}', [ExtracurricularController::class, 'update']);
        Route::delete('/extracurriculars/{id}', [ExtracurricularController::class, 'destroy']);
        Route::post('/extracurriculars/{id}/coaches', [ExtracurricularController::class, 'assignCoach']);
        Route::post('/extracurriculars/{id}/students', [ExtracurricularController::class, 'enrollStudent']);
        Route::post('/extracurriculars/{id}/sessions', [ExtracurricularController::class, 'storeSession']);

        // Finance Global (Tariffs, Accounts, Categories, Transactions, Invoices & Payments)
        Route::get('/finance/tariffs', [FeeTariffController::class, 'index']);
        Route::get('/finance/tariffs/{id}', [FeeTariffController::class, 'show']);
        Route::post('/finance/tariffs', [FeeTariffController::class, 'store']);
        Route::patch('/finance/tariffs/{id}', [FeeTariffController::class, 'update']);
        Route::delete('/finance/tariffs/{id}', [FeeTariffController::class, 'destroy']);
        Route::get('/finance/accounts', [FinanceAccountController::class, 'index']);
        Route::get('/finance/accounts/{id}', [FinanceAccountController::class, 'show']);
        Route::post('/finance/accounts', [FinanceAccountController::class, 'store']);
        Route::patch('/finance/accounts/{id}', [FinanceAccountController::class, 'update']);
        Route::delete('/finance/accounts/{id}', [FinanceAccountController::class, 'destroy']);

        Route::get('/finance/categories', [FinanceCategoryController::class, 'index']);
        Route::get('/finance/categories/{id}', [FinanceCategoryController::class, 'show']);
        Route::post('/finance/categories', [FinanceCategoryController::class, 'store']);
        Route::patch('/finance/categories/{id}', [FinanceCategoryController::class, 'update']);
        Route::delete('/finance/categories/{id}', [FinanceCategoryController::class, 'destroy']);

        Route::get('/finance/transactions/summary', [FinanceTransactionController::class, 'summary']);
        Route::get('/finance/transactions', [FinanceTransactionController::class, 'index']);
        Route::get('/finance/transactions/{id}', [FinanceTransactionController::class, 'show']);
        Route::post('/finance/transactions', [FinanceTransactionController::class, 'store']);
        Route::post('/finance/transactions/{id}/void', [FinanceTransactionController::class, 'void']);

        Route::get('/finance/invoices', [FinanceController::class, 'invoices']);
        Route::post('/finance/invoices', [FinanceController::class, 'storeInvoice']);
        Route::post('/finance/payments', [FinanceController::class, 'storePayment']);

        // Payroll (under Finance)
        Route::get('/finance/payroll/components', [FinancePayrollController::class, 'components']);
        Route::post('/finance/payroll/components', [FinancePayrollController::class, 'storeComponent']);
        Route::delete('/finance/payroll/components/{id}', [FinancePayrollController::class, 'destroyComponent']);
        Route::get('/finance/payroll/salaries', [FinancePayrollController::class, 'salaries']);
        Route::put('/finance/payroll/employees/{employeeId}/salary', [FinancePayrollController::class, 'upsertSalary']);
        Route::get('/finance/payroll/runs', [FinancePayrollController::class, 'runs']);
        Route::get('/finance/payroll/runs/{id}', [FinancePayrollController::class, 'showRun']);
        Route::post('/finance/payroll/runs/generate', [FinancePayrollController::class, 'generate']);
        Route::post('/finance/payroll/runs/{id}/approve', [FinancePayrollController::class, 'approve']);
        Route::post('/finance/payroll/runs/{id}/pay', [FinancePayrollController::class, 'pay']);

        // Notifications
        Route::get('/notifications/logs', [NotificationController::class, 'logs']);
        Route::post('/notifications/send', [NotificationController::class, 'send']);
    });
});
