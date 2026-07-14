<?php

namespace App\Services;

use App\Models\AbuseReport;
use App\Models\ApplicationMessage;
use App\Models\PolicyAcceptance;
use App\Models\PrivacyRequest;
use App\Models\User;
use BackedEnum;

class CandidateDataExporter
{
    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $user->load([
            'role',
            'candidateProfile.location',
            'candidateProfile.studentProfile',
            'candidateProfile.careerProfile',
            'candidateProfile.resumes',
            'candidateProfile.applications.job.company',
            'candidateProfile.applications.resume',
            'candidateProfile.applications.statusHistory',
            'candidateProfile.applications.messages.sender.role',
            'savedJobs.job.company',
            'jobAlerts.category',
            'jobAlerts.location',
            'policyAcceptances',
            'privacyRequests',
            'submittedReports',
            'notifications',
        ]);

        $profile = $user->candidateProfile;

        return [
            'schema_version' => '2026-07-13',
            'generated_at' => now()->toIso8601String(),
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale,
                'role' => $user->role?->name->value,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'processing_restricted_at' => $user->processing_restricted_at?->toIso8601String(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
                'suspension_reason' => $user->suspension_reason,
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
            ],
            'candidate_profile' => $profile === null ? null : [
                'id' => $profile->id,
                'profile_type' => $this->enumValue($profile->profile_type),
                'headline' => $profile->headline,
                'bio' => $profile->bio,
                'phone' => $profile->phone,
                'location' => $profile->location?->only(['id', 'name', 'slug']),
                'student_profile' => $profile->studentProfile?->only([
                    'school_name',
                    'study_program',
                    'student_status_valid_until',
                ]),
                'career_profile' => $profile->careerProfile?->only([
                    'current_title',
                    'years_experience',
                    'education_level',
                    'desired_workplace',
                ]),
            ],
            'resumes' => $profile?->resumes->map(fn ($resume): array => [
                'id' => $resume->id,
                'display_name' => $resume->display_name,
                'original_filename' => $resume->original_filename,
                'mime_type' => $resume->mime_type,
                'size_bytes' => $resume->size_bytes,
                'is_default' => $resume->is_default,
                'scan_status' => $resume->scan_status->value,
                'scanned_at' => $resume->scanned_at?->toIso8601String(),
                'created_at' => $resume->created_at?->toIso8601String(),
            ])->values()->all() ?? [],
            'applications' => $profile?->applications->map(fn ($application): array => [
                'id' => $application->id,
                'status' => $this->enumValue($application->status),
                'cover_message' => $application->cover_message,
                'submitted_at' => $application->submitted_at->toIso8601String(),
                'withdrawn_at' => $application->withdrawn_at?->toIso8601String(),
                'job' => [
                    'id' => $application->job->id,
                    'slug' => $application->job->slug,
                    'title' => $application->job->title,
                    'company' => $application->job->company->name,
                ],
                'resume' => [
                    'id' => $application->resume->id,
                    'display_name' => $application->resume->display_name,
                ],
                'status_history' => $application->statusHistory->map(fn ($history): array => [
                    'from_status' => $this->enumValue($history->from_status),
                    'to_status' => $this->enumValue($history->to_status),
                    'note' => $history->note,
                    'created_at' => $history->created_at->toIso8601String(),
                ])->all(),
                'messages' => $application->messages->map(fn (ApplicationMessage $message): array => [
                    'sender' => [
                        'id' => $message->sender->id,
                        'name' => $message->sender->name,
                        'role' => $message->sender->role?->name->value,
                    ],
                    'body' => $message->body,
                    'read_at' => $message->read_at?->toIso8601String(),
                    'created_at' => $message->created_at?->toIso8601String(),
                ])->all(),
            ])->values()->all() ?? [],
            'saved_jobs' => $user->savedJobs->map(fn ($savedJob): array => [
                'job_id' => $savedJob->job_id,
                'slug' => $savedJob->job->slug,
                'title' => $savedJob->job->title,
                'company' => $savedJob->job->company->name,
                'saved_at' => $savedJob->created_at?->toIso8601String(),
            ])->values()->all(),
            'job_alerts' => $user->jobAlerts->map(fn ($alert): array => [
                'id' => $alert->id,
                'name' => $alert->name,
                'keywords' => $alert->keywords,
                'job_type' => $this->enumValue($alert->job_type),
                'workplace' => $this->enumValue($alert->workplace),
                'category' => $alert->category?->name,
                'location' => $alert->location?->name,
                'frequency' => $this->enumValue($alert->frequency),
                'is_active' => $alert->is_active,
                'created_at' => $alert->created_at?->toIso8601String(),
            ])->values()->all(),
            'notifications' => $user->notifications->map(fn ($notification): array => [
                'id' => $notification->id,
                'type' => class_basename($notification->type),
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values()->all(),
            'policy_acceptances' => $user->policyAcceptances->map(fn (PolicyAcceptance $acceptance): array => [
                'policy' => $acceptance->policy,
                'version' => $acceptance->version,
                'accepted_at' => $acceptance->accepted_at->toIso8601String(),
            ])->values()->all(),
            'privacy_requests' => $user->privacyRequests->map(fn (PrivacyRequest $privacyRequest): array => [
                'reference' => $privacyRequest->reference,
                'type' => $privacyRequest->type->value,
                'status' => $privacyRequest->status->value,
                'outcome_code' => $privacyRequest->outcome_code,
                'requested_at' => $privacyRequest->requested_at->toIso8601String(),
                'completed_at' => $privacyRequest->completed_at?->toIso8601String(),
            ])->values()->all(),
            'submitted_reports' => $user->submittedReports->map(fn (AbuseReport $report): array => [
                'reference' => $report->reference,
                'target_type' => $report->target_type,
                'target_id' => $report->target_id,
                'category' => $report->category->value,
                'details' => $report->details,
                'status' => $report->status->value,
                'resolution_note' => $report->resolution_note,
                'resolved_at' => $report->resolved_at?->toIso8601String(),
                'created_at' => $report->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private function enumValue(mixed $value): string|int|null
    {
        return $value instanceof BackedEnum ? $value->value : null;
    }
}
