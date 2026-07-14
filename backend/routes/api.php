<?php

use App\Http\Controllers\Api\V1\AdminAuditLogController;
use App\Http\Controllers\Api\V1\AdminCompanyModerationController;
use App\Http\Controllers\Api\V1\AdminJobModerationController;
use App\Http\Controllers\Api\V1\AdminOverviewController;
use App\Http\Controllers\Api\V1\AdminPrivacyRequestController;
use App\Http\Controllers\Api\V1\AdminSystemController;
use App\Http\Controllers\Api\V1\AdminTaxonomyController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\ApplicationMessageController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CandidateApplicationController;
use App\Http\Controllers\Api\V1\CandidateJobAlertController;
use App\Http\Controllers\Api\V1\CandidateNotificationController;
use App\Http\Controllers\Api\V1\CandidatePrivacyController;
use App\Http\Controllers\Api\V1\CandidateProfileController;
use App\Http\Controllers\Api\V1\CandidateResumeController;
use App\Http\Controllers\Api\V1\CandidateSavedJobController;
use App\Http\Controllers\Api\V1\CompanyInvitationController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\EmployerApplicationController;
use App\Http\Controllers\Api\V1\EmployerCompanyController;
use App\Http\Controllers\Api\V1\EmployerCompanyTeamController;
use App\Http\Controllers\Api\V1\EmployerJobController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PlatformSettingController;
use App\Http\Controllers\Api\V1\PublicJobController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ResumeDownloadController;
use App\Http\Controllers\Api\V1\TaxonomyController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RecordJobApplication;
use App\Http\Middleware\RecordPublicJobView;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/', fn () => response()->json([
        'data' => [
            'name' => config('app.name'),
            'version' => 'v1',
        ],
    ]));

    Route::get('/health', HealthController::class)->name('health');

    Route::get('/jobs', [PublicJobController::class, 'index'])
        ->middleware('throttle:public-job-search');
    Route::get('/jobs/{slug}', [PublicJobController::class, 'show'])
        ->middleware(RecordPublicJobView::class);
    Route::get('/categories', [TaxonomyController::class, 'categories']);
    Route::get('/locations', [TaxonomyController::class, 'locations']);
    Route::get('/skills', [TaxonomyController::class, 'skills']);
    Route::get('/platform-settings', [PlatformSettingController::class, 'publicIndex']);
    Route::post('/company-invitations/preview', [CompanyInvitationController::class, 'preview'])
        ->middleware('throttle:20,1');

    Route::get('/resumes/{resume}/download', ResumeDownloadController::class)
        ->middleware(['signed', 'throttle:30,1'])
        ->name('resumes.download');

    Route::prefix('auth')->group(function (): void {
        Route::middleware('throttle:5,1')->group(function (): void {
            Route::post('/register', [AuthController::class, 'register']);
            Route::post('/login', [AuthController::class, 'login']);
            Route::post('/forgot-password', [PasswordResetController::class, 'sendLink']);
        });

        Route::post('/reset-password', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:10,1');

        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');

        Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::delete('/tokens', [AuthController::class, 'revokeAllTokens']);
            Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
                ->middleware('throttle:6,1')
                ->name('verification.send');
        });
    });

    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function (): void {
        Route::middleware(['verified', 'throttle:30,1'])->group(function (): void {
            Route::get('/applications/{application}/messages', [ApplicationMessageController::class, 'index']);
            Route::post('/applications/{application}/messages', [ApplicationMessageController::class, 'store'])
                ->middleware('processing.allowed');
            Route::post('/reports', [ReportController::class, 'store']);
        });

        Route::post('/candidate/resumes/{resume}/download-url', [CandidateResumeController::class, 'downloadUrl'])
            ->middleware(['verified', 'throttle:resume-download']);

        Route::post('/company-invitations/accept', [CompanyInvitationController::class, 'accept'])
            ->middleware(['role:employer', 'verified', 'throttle:company-invitation-accept']);

        Route::middleware(['role:candidate', 'verified'])->group(function (): void {
            Route::get('/candidate/profile', [CandidateProfileController::class, 'show']);
            Route::put('/candidate/profile', [CandidateProfileController::class, 'update'])
                ->middleware('processing.allowed');

            Route::get('/candidate/privacy/requests', [CandidatePrivacyController::class, 'index']);
            Route::get('/candidate/privacy/export', [CandidatePrivacyController::class, 'export'])
                ->middleware('throttle:privacy-action');
            Route::post('/candidate/privacy/restriction', [CandidatePrivacyController::class, 'restrict'])
                ->middleware('throttle:privacy-action');
            Route::delete('/candidate/privacy/restriction', [CandidatePrivacyController::class, 'unrestrict'])
                ->middleware('throttle:privacy-action');
            Route::delete('/candidate/privacy/account', [CandidatePrivacyController::class, 'erase'])
                ->middleware('throttle:privacy-erasure');

            Route::get('/candidate/resumes', [CandidateResumeController::class, 'index']);
            Route::post('/candidate/resumes', [CandidateResumeController::class, 'store'])
                ->middleware(['processing.allowed', 'throttle:resume-upload']);
            Route::delete('/candidate/resumes/{resume}', [CandidateResumeController::class, 'destroy']);

            Route::get('/candidate/applications', [CandidateApplicationController::class, 'index']);
            Route::get('/candidate/applications/{application}', [CandidateApplicationController::class, 'show']);
            Route::post('/candidate/applications/{application}/withdraw', [CandidateApplicationController::class, 'withdraw'])
                ->middleware('throttle:application-write');
            Route::post('/jobs/{job:slug}/applications', [CandidateApplicationController::class, 'store'])
                ->middleware(['processing.allowed', 'throttle:application-write', RecordJobApplication::class]);

            Route::middleware('throttle:60,1')->group(function (): void {
                Route::get('/candidate/saved-jobs', [CandidateSavedJobController::class, 'index']);
                Route::get('/candidate/saved-jobs/status', [CandidateSavedJobController::class, 'status']);
                Route::put('/candidate/saved-jobs/{job:slug}', [CandidateSavedJobController::class, 'update'])
                    ->middleware('processing.allowed');
                Route::delete('/candidate/saved-jobs/{slug}', [CandidateSavedJobController::class, 'destroy'])
                    ->where('slug', '[a-z0-9-]+');

                Route::get('/candidate/job-alerts', [CandidateJobAlertController::class, 'index']);
                Route::post('/candidate/job-alerts', [CandidateJobAlertController::class, 'store'])
                    ->middleware('processing.allowed');
                Route::patch('/candidate/job-alerts/{id}', [CandidateJobAlertController::class, 'update'])
                    ->middleware('processing.allowed')
                    ->whereNumber('id');
                Route::delete('/candidate/job-alerts/{id}', [CandidateJobAlertController::class, 'destroy'])
                    ->whereNumber('id');

                Route::get('/candidate/notifications', [CandidateNotificationController::class, 'index']);
                Route::post('/candidate/notifications/{id}/read', [CandidateNotificationController::class, 'read'])
                    ->whereUuid('id');
            });
        });
    });

    Route::prefix('employer')->middleware(['auth:sanctum', EnsureAccountIsActive::class, 'role:employer,admin', 'verified'])->group(function (): void {
        Route::get('/companies', [EmployerCompanyController::class, 'index']);
        Route::post('/companies', [EmployerCompanyController::class, 'store'])
            ->middleware('throttle:employer-write');
        Route::post('/companies/{company}/submit-verification', [EmployerCompanyController::class, 'submitVerification'])
            ->middleware('throttle:employer-write');

        Route::middleware('role:employer')->group(function (): void {
            Route::get('/companies/{company}/team', [EmployerCompanyTeamController::class, 'show'])
                ->middleware('throttle:company-team-read');
            Route::post('/companies/{company}/invitations', [EmployerCompanyTeamController::class, 'store'])
                ->middleware('throttle:company-invitation-create');
            Route::delete(
                '/companies/{company}/invitations/{invitation}',
                [EmployerCompanyTeamController::class, 'destroy'],
            )->middleware('throttle:company-invitation-revoke')->scopeBindings();
        });

        Route::get('/jobs', [EmployerJobController::class, 'index']);
        Route::post('/jobs', [EmployerJobController::class, 'store'])
            ->middleware('throttle:employer-write');
        Route::get('/jobs/{job}', [EmployerJobController::class, 'show']);
        Route::patch('/jobs/{job}', [EmployerJobController::class, 'update'])
            ->middleware('throttle:employer-write');
        Route::delete('/jobs/{job}', [EmployerJobController::class, 'destroy'])
            ->middleware('throttle:employer-write');
        Route::post('/jobs/{job}/publish', [EmployerJobController::class, 'publish'])
            ->middleware('throttle:employer-write');
        Route::post('/jobs/{job}/pause', [EmployerJobController::class, 'pause'])
            ->middleware('throttle:employer-write');
        Route::post('/jobs/{job}/close', [EmployerJobController::class, 'close'])
            ->middleware('throttle:employer-write');
        Route::post('/jobs/{job}/duplicate', [EmployerJobController::class, 'duplicate'])
            ->middleware('throttle:employer-write');
        Route::get('/jobs/{job}/analytics', [EmployerJobController::class, 'analytics']);

        Route::get('/jobs/{job}/applications', [EmployerApplicationController::class, 'jobApplications']);
        Route::get('/applications/{application}', [EmployerApplicationController::class, 'show']);
        Route::patch('/applications/{application}/status', [EmployerApplicationController::class, 'updateStatus'])
            ->middleware('throttle:employer-write');
        Route::get('/applications/{application}/notes', [EmployerApplicationController::class, 'notes']);
        Route::post('/applications/{application}/notes', [EmployerApplicationController::class, 'storeNote'])
            ->middleware('throttle:application-note');
    });

    Route::prefix('admin')->middleware(['auth:sanctum', EnsureAccountIsActive::class, 'role:admin', 'throttle:60,1'])->group(function (): void {
        Route::get('/overview', AdminOverviewController::class);

        Route::get('/companies', [AdminCompanyModerationController::class, 'index']);
        Route::get('/companies/{company}', [AdminCompanyModerationController::class, 'show']);
        Route::post('/companies/{company}/approve', [AdminCompanyModerationController::class, 'approve']);
        Route::post('/companies/{company}/reject', [AdminCompanyModerationController::class, 'reject']);

        Route::get('/jobs', [AdminJobModerationController::class, 'index']);
        Route::get('/jobs/{job}', [AdminJobModerationController::class, 'show']);
        Route::post('/jobs/{job}/approve', [AdminJobModerationController::class, 'approve']);
        Route::post('/jobs/{job}/reject', [AdminJobModerationController::class, 'reject']);

        Route::get('/audit-logs', AdminAuditLogController::class);
        Route::get('/privacy-requests', AdminPrivacyRequestController::class);

        Route::get('/reports', [ReportController::class, 'index']);
        Route::patch('/reports/{report}', [ReportController::class, 'update']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users/{user}/suspension', [AdminUserController::class, 'suspend']);
        Route::delete('/users/{user}/suspension', [AdminUserController::class, 'restore']);

        Route::post('/taxonomy/{type}', [AdminTaxonomyController::class, 'store'])
            ->whereIn('type', ['categories', 'locations', 'skills']);
        Route::patch('/taxonomy/{type}/{id}', [AdminTaxonomyController::class, 'update'])
            ->whereIn('type', ['categories', 'locations', 'skills'])
            ->whereNumber('id');

        Route::get('/settings', [PlatformSettingController::class, 'index']);
        Route::patch('/settings/{key}', [PlatformSettingController::class, 'update'])
            ->where('key', '[a-z0-9_]+');

        Route::get('/system', [AdminSystemController::class, 'overview']);
        Route::get('/system/failed-jobs', [AdminSystemController::class, 'failedJobs']);
    });
});
