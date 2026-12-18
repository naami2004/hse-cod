<?php

use App\Http\Controllers\Admin\AppSettingController as AdminSettingController;
use App\Http\Controllers\Admin\CodImportController as AdminCodImportController;
use App\Http\Controllers\Admin\CodStatusController as AdminCodStatusController;
use App\Http\Controllers\Admin\CodTypeController as AdminCodTypeController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepartmentController as AdminDepartmentController;
use App\Http\Controllers\Admin\LaureateElectionController as AdminLaureateElectionController;
use App\Http\Controllers\Admin\LaureatePeriodController as AdminLaureatePeriodController;
use App\Http\Controllers\Admin\LocationController as AdminLocationController;
use App\Http\Controllers\Admin\SiteController as AdminSiteController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\CodAttachmentController;
use App\Http\Controllers\CodClosureController;
use App\Http\Controllers\CodCommentController;
use App\Http\Controllers\CodController;
use App\Http\Controllers\CodDepartmentAssignmentController;
use App\Http\Controllers\CodExportController;
use App\Http\Controllers\CodInternalAttachmentController;
use App\Http\Controllers\CodSearchController;
use App\Http\Controllers\CodStatusController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentLinkController;
use App\Http\Controllers\LaureatePublicController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\DepartmentCodController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes - names are part of the frontend contract (architecture §5.1)
|--------------------------------------------------------------------------
|
| Delivered so far: V0 (socle), V1 (auth), V2 (COD creation, anonymous),
| V3 (search, detail, private photos, Excel export) and the dashboard.
| Workflow, department link, laureate, PDF/Word and admin routes are appended
| by their own slices using the contract names. Never rename an existing route.
|
*/

// First-run setup wizard (portable Docker image). The SetupGate middleware
// funnels every other route here until setup is complete.
Route::middleware('locale')->group(function () {
    Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
    Route::post('/setup/token', [SetupController::class, 'token'])
        ->middleware('throttle:10,1')
        ->name('setup.token');
    Route::get('/setup/step/{step}', [SetupController::class, 'stepShow'])->name('setup.step.show');
    Route::post('/setup/step/{step}', [SetupController::class, 'stepStore'])->name('setup.step.store');
    Route::post('/setup/complete', [SetupController::class, 'complete'])->name('setup.complete');
    Route::get('/setup/checklist', [SetupController::class, 'checklist'])->name('setup.checklist');
});

Route::middleware(['guest', 'locale'])->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::post('/logout', [LogoutController::class, 'store'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('locale')->group(function () {
    Route::post('/locale', [LocaleController::class, 'update'])->name('locale.switch');
    Route::post('/theme', [ThemeController::class, 'update'])->name('theme.switch');
});

// Profile management (password change) for authenticated users
Route::middleware(['auth', 'active', 'locale'])->group(function () {
    Route::get('/profile/password', [ProfileController::class, 'edit'])->name('profile.password.edit');
    Route::post('/profile/password', [ProfileController::class, 'update'])
        ->middleware('throttle:profile-password')
        ->name('profile.password.update');
});

// Company logo uploaded in the admin settings, served without the storage symlink.
Route::get('/brand/logo', [CompanyLogoController::class, 'show'])->name('brand.logo');

// Public: an anonymous visitor may create a COD, and nothing else.
// The locale middleware applies the guest's selected language (session/cookie)
// like on /login; without it this flow always fell back to the default locale.
Route::middleware('locale')->group(function () {
    Route::get('/cods/create', [CodController::class, 'create'])->name('cods.create');
    Route::post('/cods', [CodController::class, 'store'])
        ->middleware('throttle:cod-create')
        ->name('cods.store');
    Route::get('/cods/submitted', [CodController::class, 'submitted'])->name('cods.submitted');
});

// Account-less department page (spec §8.8): signed token only.
// The locale middleware applies the guest's selected language (session/cookie)
// like on /login and the anonymous flow; without it this flow always fell
// back to the default locale.
Route::middleware('locale')->group(function () {
    Route::get('/d/{token}', [DepartmentCodController::class, 'show'])
        ->middleware('throttle:department-link')
        ->name('department-link.show');
    Route::post('/d/{token}', [DepartmentCodController::class, 'submit'])
        ->middleware('throttle:department-link')
        ->name('department-link.submit');
});

Route::middleware(['auth', 'active', 'locale'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard/metrics', [DashboardController::class, 'metrics'])->name('dashboard.metrics');

    Route::get('/laureates', [LaureatePublicController::class, 'index'])->name('laureates.index');

    Route::get('/cods', [CodController::class, 'index'])->name('cods.index');
    Route::get('/cods/search', [CodSearchController::class, 'index'])->name('cods.search');

    Route::get('/cods/export/xlsx', [CodExportController::class, 'xlsx'])
        ->middleware('role:hse_inspector,admin')
        ->name('cods.export.xlsx');

    // Single card, PDF and Word (spec §5.3): inspector/admin only.
    Route::get('/cods/{cod}/export/pdf', [CodExportController::class, 'pdf'])
        ->whereNumber('cod')
        ->middleware('role:hse_inspector,admin')
        ->name('cods.export.pdf');
    Route::get('/cods/{cod}/export/docx', [CodExportController::class, 'docx'])
        ->whereNumber('cod')
        ->middleware('role:hse_inspector,admin')
        ->name('cods.export.docx');

    // Owner edit while the COD is still at `lance` (spec §8.2).
    Route::get('/cods/{cod}/edit', [CodController::class, 'edit'])
        ->whereNumber('cod')
        ->name('cods.edit');
    Route::put('/cods/{cod}', [CodController::class, 'update'])
        ->whereNumber('cod')
        ->name('cods.update');
    // Creator-only deletion while the COD is still at `lance` (CodPolicy::delete).
    Route::delete('/cods/{cod}', [CodController::class, 'destroy'])
        ->whereNumber('cod')
        ->name('cods.destroy');

    // Numeric identifiers only: anything else is a 404, never a 500 (spec §8.3).
    Route::get('/cods/{cod}', [CodController::class, 'show'])
        ->whereNumber('cod')
        ->name('cods.show');
    Route::get('/cods/{cod}/attachments/{attachment}', [CodAttachmentController::class, 'show'])
        ->whereNumber(['cod', 'attachment'])
        ->name('cods.attachments.show');

    // Workflow (architecture §5.1): inspector/admin only.
    Route::middleware('role:hse_inspector,admin')->group(function () {
        Route::post('/cods/{cod}/comments', [CodCommentController::class, 'store'])
            ->whereNumber('cod')
            ->name('cods.comments.store');
        Route::post('/cods/{cod}/status', [CodStatusController::class, 'store'])
            ->whereNumber('cod')
            ->name('cods.status.transition');
        Route::post('/cods/{cod}/assign-department', [CodDepartmentAssignmentController::class, 'store'])
            ->whereNumber('cod')
            ->name('cods.assign-department');
        Route::post('/cods/{cod}/department-link', [DepartmentLinkController::class, 'store'])
            ->whereNumber('cod')
            ->name('cods.department-link.store');
        Route::post('/cods/{cod}/department-link/revoke', [DepartmentLinkController::class, 'revoke'])
            ->whereNumber('cod')
            ->name('cods.department-link.revoke');
        Route::post('/cods/{cod}/department-link/send', [DepartmentLinkController::class, 'sendDepartmentEmail'])
            ->whereNumber('cod')
            ->name('cods.department-link.send');
        Route::post('/cods/{cod}/close', [CodClosureController::class, 'store'])
            ->whereNumber('cod')
            ->name('cods.close');
        // Internal files (admin/inspector only, any status; no list endpoint —
        // the list is view data on the COD detail page). SEC-24: ids are plain
        // integers resolved manually after authorization (no implicit binding
        // existence oracle); SEC-27: per-user throttles.
        Route::post('/cods/{cod}/internal-attachments', [CodInternalAttachmentController::class, 'store'])
            ->whereNumber('cod')
            ->middleware('throttle:internal-attachments-store')
            ->name('cods.internal-attachments.store');
        Route::get('/cods/{cod}/internal-attachments/{internalAttachment}/download', [CodInternalAttachmentController::class, 'download'])
            ->whereNumber(['cod', 'internalAttachment'])
            ->middleware('throttle:internal-attachments-download')
            ->name('cods.internal-attachments.download');
        Route::delete('/cods/{cod}/internal-attachments/{internalAttachment}', [CodInternalAttachmentController::class, 'destroy'])
            ->whereNumber(['cod', 'internalAttachment'])
            ->middleware('throttle:internal-attachments-store')
            ->name('cods.internal-attachments.destroy');
    });

    // Administration (architecture §5.1): role admin only.
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/local-inspectors/create', [AdminUserController::class, 'createLocalInspector'])
            ->name('users.local-inspectors.create');
        Route::post('/users/local-inspectors', [AdminUserController::class, 'storeLocalInspector'])
            ->name('users.local-inspectors.store');
        Route::get('/users/{user}/password-reset', [AdminUserController::class, 'editPasswordReset'])
            ->whereNumber('user')
            ->name('users.password-reset.edit');
        Route::post('/users/{user}/password-reset', [AdminUserController::class, 'updatePasswordReset'])
            ->whereNumber('user')
            ->name('users.password-reset.update');
        Route::delete('/users/{user}/local-inspector', [AdminUserController::class, 'destroyLocalInspector'])
            ->whereNumber('user')
            ->name('users.local-inspectors.destroy');
        Route::patch('/users/{user}/active', [AdminUserController::class, 'toggleActive'])
            ->whereNumber('user')
            ->name('users.active');

        Route::resource('departments', AdminDepartmentController::class)
            ->except(['show'])
            ->parameters(['departments' => 'item'])
            ->names('departments');
        Route::resource('sites', AdminSiteController::class)
            ->except(['show'])
            ->parameters(['sites' => 'item'])
            ->names('sites');
        Route::resource('locations', AdminLocationController::class)
            ->except(['show'])
            ->parameters(['locations' => 'item'])
            ->names('locations');
        Route::resource('cod-types', AdminCodTypeController::class)
            ->except(['show'])
            ->parameters(['cod-types' => 'item'])
            ->names('cod-types');

        Route::get('/cod-statuses', [AdminCodStatusController::class, 'index'])->name('cod-statuses.index');
        Route::put('/cod-statuses/{status}', [AdminCodStatusController::class, 'update'])
            ->whereNumber('status')
            ->name('cod-statuses.update');

        Route::get('/settings', [AdminSettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [AdminSettingController::class, 'update'])->name('settings.update');

        Route::get('/cod-import', [AdminCodImportController::class, 'index'])->name('cod-import.index');
        Route::post('/cod-import/preview', [AdminCodImportController::class, 'preview'])->name('cod-import.preview');
        Route::post('/cod-import/confirm', [AdminCodImportController::class, 'confirm'])->name('cod-import.confirm');
        Route::post('/cod-import/cancel', [AdminCodImportController::class, 'cancel'])->name('cod-import.cancel');
        Route::get('/cod-import/template', [AdminCodImportController::class, 'template'])->name('cod-import.template');

        // Laureates (spec §7.3, §8.6): manual election, audited.
        Route::get('/laureates', [AdminLaureatePeriodController::class, 'index'])->name('laureates.index');
        Route::post('/laureates/periods', [AdminLaureatePeriodController::class, 'store'])->name('laureates.periods.store');
        Route::get('/laureates/periods/{period}/eligible', [AdminLaureateElectionController::class, 'eligible'])
            ->whereNumber('period')
            ->name('laureates.periods.eligible');
        Route::get('/laureates/periods/{period}/export', [AdminLaureateElectionController::class, 'export'])
            ->whereNumber('period')
            ->name('laureates.periods.export');
        Route::post('/laureates/periods/{period}/winners', [AdminLaureateElectionController::class, 'add'])
            ->whereNumber('period')
            ->name('laureates.periods.winners.store');
        Route::delete('/laureates/periods/{period}/winners/{laureate}', [AdminLaureateElectionController::class, 'remove'])
            ->whereNumber(['period', 'laureate'])
            ->name('laureates.periods.winners.destroy');
        Route::post('/laureates/periods/{period}/save', [AdminLaureateElectionController::class, 'save'])
            ->whereNumber('period')
            ->name('laureates.periods.save');
        Route::post('/laureates/periods/{period}/close', [AdminLaureateElectionController::class, 'close'])
            ->whereNumber('period')
            ->name('laureates.periods.close');
        Route::post('/laureates/periods/{period}/reopen', [AdminLaureateElectionController::class, 'reopen'])
            ->whereNumber('period')
            ->name('laureates.periods.reopen');
        Route::delete('/laureates/periods/{period}', [AdminLaureateElectionController::class, 'destroy'])
            ->whereNumber('period')
            ->name('laureates.periods.destroy');
    });
});
