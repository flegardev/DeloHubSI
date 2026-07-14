<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminOverviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'pending_companies' => Company::query()
                    ->where('verification_status', CompanyVerificationStatus::Pending->value)
                    ->count(),
                'pending_jobs' => Job::query()
                    ->where('moderation_status', JobModerationStatus::Pending->value)
                    ->where('status', JobStatus::Published->value)
                    ->count(),
                'verified_companies' => Company::query()
                    ->where('verification_status', CompanyVerificationStatus::Verified->value)
                    ->count(),
                'approved_jobs' => Job::query()
                    ->where('moderation_status', JobModerationStatus::Approved->value)
                    ->count(),
                'total_users' => User::query()->count(),
                'audit_logs_today' => AuditLog::query()->whereDate('created_at', today())->count(),
            ],
        ]);
    }
}
