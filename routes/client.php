<?php

use App\Http\Controllers\Client\Auth\InvitationController;
use App\Http\Controllers\Client\Auth\LoginController;
use App\Http\Controllers\Client\Auth\RegistrationController;
use App\Http\Controllers\Client\Billing\InvoiceController;
use App\Http\Controllers\Client\Billing\StatementController;
use App\Http\Controllers\Client\Billing\TransactionController;
use App\Http\Controllers\Client\CandidatesController;
use App\Http\Controllers\Client\DashboardController;
use App\Http\Controllers\Client\GuideController;
use App\Http\Controllers\Client\NotificationController;
use App\Http\Controllers\Client\Request\AddCandidateController;
use App\Http\Controllers\Client\Request\CreateRequestController;
use App\Http\Controllers\Client\Request\OldRequestController;
use App\Http\Controllers\Client\Request\PaymentSlipController;
use App\Http\Controllers\Client\Request\ReportDownloadController;
use App\Http\Controllers\Client\Request\TrackRequestController;
use App\Http\Controllers\Client\Request\ViewRequestController;
use App\Http\Controllers\Client\Settings\AccountController;
use App\Http\Controllers\Client\Settings\AgreementController;
use App\Http\Controllers\Client\Settings\AuditLogController;
use App\Http\Controllers\Client\Settings\PackageController;
use App\Http\Controllers\Client\Settings\ProfileController;
use App\Http\Controllers\Client\Settings\SecurityController;
use App\Http\Controllers\Client\Settings\UserController;
use App\Http\Controllers\Client\SystemUpdateController;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::name('client.')->group(function () {

    // Auth (unauthenticated)
    Route::get('/login', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'submit'])->name('login.submit')->middleware('throttle:login');
    Route::get('/verification', [LoginController::class, 'verification'])->name('verification');
    Route::post('/verification', [LoginController::class, 'verifyCode'])->name('verification.submit')->middleware('throttle:two-factor');
    Route::post('/verification/resend', [LoginController::class, 'resend'])->name('verification.resend')->middleware('throttle:two-factor-resend');
    Route::get('/forgot-password', [LoginController::class, 'forgot'])->name('forgot');
    Route::post('/forgot-password', [LoginController::class, 'sendReset'])->name('forgot.submit')->middleware('throttle:password-reset');
    Route::get('/reset-password/{token}', [LoginController::class, 'reset'])->name('reset');
    Route::post('/reset-password', [LoginController::class, 'processReset'])->name('reset.process')->middleware('throttle:password-reset');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Legal pages (public)
    Route::view('/terms', 'client.legal.terms')->name('terms');
    Route::view('/privacy', 'client.legal.privacy')->name('privacy');
    Route::view('/privacy/ms', 'client.legal.privacy-ms')->name('privacy.ms');

    // Registration is invitation-only — see /invitation/{token}.
    Route::view('/register', 'client.auth.invitation-only')->name('register');

    // Invitation acceptance (admin portal sends activation links here)
    Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation/{token}', [InvitationController::class, 'accept'])
        ->middleware('throttle:invitation')
        ->name('invitation.accept');

    // Invite-to-register: NRH staff email a link from the admin portal; the
    // invitee registers their company here and staff approve it there.
    Route::get('/register/{token}', [RegistrationController::class, 'show'])->name('registration.show');
    Route::post('/register/{token}', [RegistrationController::class, 'submit'])
        ->middleware('throttle:registration')
        ->name('registration.submit');

    // Email-change confirmation. Opened from the link emailed to the NEW
    // address, so it must be reachable without a session — the signature (and
    // one-hour expiry) is the authorisation.
    Route::get('/settings/profile/email/confirm', [ProfileController::class, 'confirmEmail'])
        ->middleware('signed')
        ->name('settings.profile.email.confirm');

    // Authenticated routes. AuthenticateSession enforces the password-hash check
    // so that changing a password signs the account out of its other sessions.
    Route::middleware(['client.auth', AuthenticateSession::class])->group(function () {

        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:view-dashboard')->name('dashboard');

        // Candidates
        Route::middleware('permission:view-candidates')->group(function () {
            Route::get('/candidates', [CandidatesController::class, 'index'])->name('candidates');
            Route::get('/candidates/{id}', [CandidatesController::class, 'show'])->name('candidates.show');
        });

        // Request — Create
        Route::prefix('request')->name('request.')->group(function () {
            Route::middleware('permission:create-requests')->group(function () {
                Route::get('/new', [CreateRequestController::class, 'index'])->name('new');
                Route::get('/malaysia', [CreateRequestController::class, 'malaysia'])->name('malaysia');
                Route::get('/global', [CreateRequestController::class, 'global'])->name('global');
                // ── Due Diligence (KYC / KYB / KYS) — DISABLED ────────────────
                // Parked pending client confirmation. The sidebar links were
                // removed first, but the routes stayed reachable by direct URL
                // or bookmark — and a submitted due-diligence request creates a
                // ScreeningRequest with NO candidate_scope_type rows, which
                // prices at RM0 and gives the admin portal no way to record
                // findings or generate a report. So the endpoints are off, not
                // just hidden.
                //
                // Controller methods (kyc/kyb/kys/submitDueDiligence) and
                // due-diligence.blade.php are intentionally left in place.
                // To re-enable, uncomment these four lines.
                //
                // Route::get('/kyc', [CreateRequestController::class, 'kyc'])->name('kyc');
                // Route::get('/kyb', [CreateRequestController::class, 'kyb'])->name('kyb');
                // Route::get('/kys', [CreateRequestController::class, 'kys'])->name('kys');
                // Route::post('/due-diligence/submit', [CreateRequestController::class, 'submitDueDiligence'])->name('due-diligence.submit');

                Route::post('/submit', [CreateRequestController::class, 'submit'])->name('submit');
                Route::get('/success', [CreateRequestController::class, 'successful'])->name('success');
            });
        });

        // Request — View (active)
        Route::prefix('requests')->name('requests.')->middleware('permission:view-requests')->group(function () {
            Route::get('/', [ViewRequestController::class, 'index'])->name('index');
            Route::get('/search', [ViewRequestController::class, 'index'])->name('search');
            Route::get('/track', [TrackRequestController::class, 'index'])->name('track');
            Route::get('/track/search', [TrackRequestController::class, 'search'])->name('track.search.get');
            Route::post('/track', [TrackRequestController::class, 'search'])->name('track.search');
            Route::get('/{request}/reports/{version}/download', [ReportDownloadController::class, 'download'])
                ->middleware('permission:view-reports')
                ->name('reports.download');

            // Payment slip (cash-billed only). Viewing it is gated by view-prices
            // to match the bank-details block on the request page; uploading or
            // removing one is a billing action and needs manage-billing.
            Route::middleware('permission:manage-billing')->group(function () {
                Route::post('/{id}/payment-slip', [PaymentSlipController::class, 'store'])->name('payment-slip.store');
                Route::delete('/{id}/payment-slip', [PaymentSlipController::class, 'destroy'])->name('payment-slip.destroy');
            });
            Route::get('/{id}/payment-slip', [PaymentSlipController::class, 'download'])
                ->middleware('permission:view-prices|manage-billing')
                ->name('payment-slip.download');

            Route::get('/{id}', [ViewRequestController::class, 'details'])->name('details');
            Route::post('/{id}/candidates', [AddCandidateController::class, 'store'])->name('candidates.store')->middleware('permission:create-requests');
        });

        // History
        Route::prefix('history')->name('history.')->middleware('permission:view-reports')->group(function () {
            Route::get('/', [OldRequestController::class, 'index'])->name('index');
            Route::get('/{id}', [OldRequestController::class, 'details'])->name('details');
        });

        // Billing
        Route::prefix('billing')->name('billing.')->middleware('permission:view-billing')->group(function () {
            Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
            Route::middleware('permission:download-invoices')->group(function () {
                Route::get('/transactions/{id}/receipt', [TransactionController::class, 'receipt'])->name('transactions.receipt');
                Route::get('/transactions/{id}/receipt/pdf', [TransactionController::class, 'receiptPdf'])->name('transactions.receipt.pdf');
            });
            Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices');
            Route::middleware('permission:download-invoices')->group(function () {
                Route::get('/invoices/{id}', [InvoiceController::class, 'show'])->name('invoices.show');
                Route::get('/invoices/{id}/download', [InvoiceController::class, 'download'])->name('invoices.download');
            });
            Route::post('/invoices/{id}/receipts', [InvoiceController::class, 'uploadReceipt'])
                ->middleware('permission:manage-billing')
                ->name('invoices.receipts.store');
            // A statement is nothing but amounts, so it sits behind view-prices;
            // the PDF also needs download-invoices, like the invoice PDF.
            Route::middleware('permission:view-prices')->group(function () {
                Route::get('/statement', [StatementController::class, 'index'])->name('statement');
                Route::get('/statement/download', [StatementController::class, 'download'])
                    ->middleware('permission:download-invoices')
                    ->name('statement.download');
            });
        });

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');

        // System updates
        Route::get('/updates', [SystemUpdateController::class, 'index'])->name('updates');

        // User guide — documentation only, available to every authenticated user.
        // No permission gate: the guide covers the whole portal, and reading
        // about a gated page is not itself gated.
        Route::get('/guide', [GuideController::class, 'show'])->name('guide.show');
        Route::get('/guide/download', [GuideController::class, 'download'])->name('guide.download');

        // Settings
        Route::prefix('settings')->name('settings.')->group(function () {
            // Profile & security are per-user — always available. Every user
            // must be able to rotate their own (possibly compromised) password,
            // so security is NOT gated behind manage-settings.
            Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
            Route::post('/profile', [ProfileController::class, 'update'])->middleware('throttle:current-password')->name('profile.update');
            Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');
            Route::get('/security', [SecurityController::class, 'index'])->name('security');
            Route::post('/security', [SecurityController::class, 'update'])->middleware('throttle:current-password')->name('security.update');
            Route::post('/security/2fa/enable', [SecurityController::class, 'enableTwoFactor'])->name('security.2fa.enable');
            Route::post('/security/2fa/confirm', [SecurityController::class, 'confirmTwoFactor'])->name('security.2fa.confirm');
            Route::post('/security/2fa/disable', [SecurityController::class, 'disableTwoFactor'])->middleware('throttle:current-password')->name('security.2fa.disable');

            // Account / Agreement — manage-settings
            Route::middleware('permission:manage-settings')->group(function () {
                Route::get('/account', [AccountController::class, 'index'])->name('account');
                Route::post('/account', [AccountController::class, 'update'])->name('account.update');
                Route::get('/agreement', [AgreementController::class, 'index'])->name('agreement');
            });

            // Team management — manage-team
            Route::middleware('permission:manage-team')->group(function () {
                Route::get('/users', [UserController::class, 'index'])->name('users');
                Route::post('/users', [UserController::class, 'store'])->name('users.store');
                Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
                Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
                Route::post('/users/{user}/resend-invitation', [UserController::class, 'resend'])->name('users.resend-invitation');
            });

            // Packages — manage-packages
            Route::get('/packages', [PackageController::class, 'index'])->middleware('permission:manage-packages')->name('packages');

            // Audit log — view-audit-log
            Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('permission:view-audit-log')->name('audit-log');
        });
    });
});
