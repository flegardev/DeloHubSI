<?php

namespace App\Services;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Models\ApplicationNote;
use App\Models\ApplicationStatusHistory;
use App\Models\CandidateProfile;
use App\Models\PrivacyRequest;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CandidateErasureService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function erase(User $user): PrivacyRequest
    {
        $reference = (string) Str::uuid();
        $wasRestricted = $user->processing_restricted_at !== null;

        [$privacyRequest, $profileId] = DB::transaction(function () use ($user, $reference): array {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $profile = CandidateProfile::query()
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if ($lockedUser->anonymized_at !== null) {
                throw ValidationException::withMessages([
                    'account' => ['This account has already been anonymized.'],
                ]);
            }

            if ($lockedUser->privacyRequests()->where('active_key', "erasure:{$lockedUser->id}")->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['An erasure request is already being processed.'],
                ]);
            }

            $lockedUser->forceFill(['processing_restricted_at' => now()])->save();
            $request = $lockedUser->privacyRequests()->create([
                'reference' => $reference,
                'type' => PrivacyRequestType::Erasure,
                'status' => PrivacyRequestStatus::Processing,
                'active_key' => "erasure:{$lockedUser->id}",
                'requested_at' => now(),
            ]);

            return [$request, $profile?->id];
        });

        /** @var Collection<int, Resume> $resumes */
        $resumes = $profileId === null
            ? new Collection
            : Resume::withTrashed()->where('candidate_profile_id', $profileId)->get();
        $stagedFiles = [];

        try {
            $stagedFiles = $this->stageResumeFiles($resumes);
            $this->anonymize($user->id, $privacyRequest->id, $reference, $profileId, $resumes);
        } catch (Throwable $exception) {
            $this->restoreStagedFiles($stagedFiles);
            $this->rejectRequest($privacyRequest->id, $user->id, $wasRestricted);

            throw $exception;
        }

        $this->deleteStagedFiles($stagedFiles);

        return $privacyRequest->fresh() ?? $privacyRequest;
    }

    /**
     * @param  Collection<int, Resume>  $resumes
     * @return list<array{disk: string, original: string, staged: string}>
     */
    private function stageResumeFiles(Collection $resumes): array
    {
        $staged = [];
        $directory = trim((string) config('privacy.erasure_trash_directory'), '/');

        foreach ($resumes as $resume) {
            if ($resume->erased_at !== null || ! Storage::disk($resume->disk)->exists($resume->path)) {
                continue;
            }

            $stagedPath = $directory.'/'.Str::uuid()->toString();

            if (! Storage::disk($resume->disk)->move($resume->path, $stagedPath)) {
                $this->restoreStagedFiles($staged);

                throw new RuntimeException('A private resume could not be prepared for erasure.');
            }

            $staged[] = [
                'disk' => $resume->disk,
                'original' => $resume->path,
                'staged' => $stagedPath,
            ];
        }

        return $staged;
    }

    /**
     * @param  Collection<int, Resume>  $resumes
     */
    private function anonymize(
        int $userId,
        int $privacyRequestId,
        string $reference,
        ?int $profileId,
        Collection $resumes,
    ): void {
        DB::transaction(function () use ($userId, $privacyRequestId, $reference, $profileId, $resumes): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $originalEmail = $user->email;
            $profile = $profileId === null
                ? null
                : CandidateProfile::query()->lockForUpdate()->findOrFail($profileId);
            $applicationIds = $profile?->applications()->pluck('id') ?? collect();

            if ($applicationIds->isNotEmpty()) {
                $profile?->applications()->update(['cover_message' => null]);
                ApplicationStatusHistory::query()
                    ->whereIn('application_id', $applicationIds)
                    ->update(['note' => null]);
                ApplicationNote::query()
                    ->whereIn('application_id', $applicationIds)
                    ->update(['body' => '[redacted after account erasure]']);

                if (Schema::hasTable('application_messages')) {
                    DB::table('application_messages')
                        ->whereIn('application_id', $applicationIds)
                        ->where('sender_id', $user->id)
                        ->update(['body' => '[redacted after account erasure]']);
                }
            }

            if (Schema::hasTable('reports')) {
                DB::table('reports')
                    ->where('reporter_id', $user->id)
                    ->update(['details' => '[redacted after account erasure]']);
            }

            foreach ($resumes as $resume) {
                $lockedResume = Resume::withTrashed()->lockForUpdate()->findOrFail($resume->id);
                $erasedIdentifier = Str::uuid()->toString();
                $lockedResume->forceFill([
                    'display_name' => 'Erased resume',
                    'original_filename' => 'erased',
                    'path' => 'erased/'.$erasedIdentifier,
                    'mime_type' => 'application/octet-stream',
                    'size_bytes' => 0,
                    'sha256' => hash('sha256', $erasedIdentifier),
                    'is_default' => false,
                    'erased_at' => now(),
                    'quarantined_at' => null,
                    'malware_signature' => null,
                    'scan_error' => null,
                ])->save();
            }

            if ($profile !== null) {
                $profile->studentProfile()->delete();
                $profile->careerProfile()->delete();
                $profile->forceFill([
                    'location_id' => null,
                    'headline' => null,
                    'bio' => null,
                    'phone' => null,
                ])->save();
            }

            $user->savedJobs()->delete();
            $user->jobAlerts()->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $originalEmail)->delete();

            $user->forceFill([
                'name' => 'Deleted candidate',
                'email' => 'deleted+'.Str::uuid()->toString().'@privacy.invalid',
                'email_verified_at' => null,
                'password' => Str::password(64),
                'remember_token' => null,
                'processing_restricted_at' => now(),
                'anonymized_at' => now(),
            ])->save();

            $privacyRequest = PrivacyRequest::query()->lockForUpdate()->findOrFail($privacyRequestId);
            $privacyRequest->forceFill([
                'status' => PrivacyRequestStatus::Completed,
                'active_key' => null,
                'outcome_code' => 'account_anonymized',
                'completed_at' => now(),
            ])->save();

            $this->auditLogger->record(
                $user,
                'privacy.account_erased',
                $user,
                ['request_reference' => $reference],
            );
        });
    }

    /** @param list<array{disk: string, original: string, staged: string}> $files */
    private function restoreStagedFiles(array $files): void
    {
        foreach (array_reverse($files) as $file) {
            if (Storage::disk($file['disk'])->exists($file['staged'])) {
                Storage::disk($file['disk'])->move($file['staged'], $file['original']);
            }
        }
    }

    /** @param list<array{disk: string, original: string, staged: string}> $files */
    private function deleteStagedFiles(array $files): void
    {
        foreach ($files as $file) {
            if (! Storage::disk($file['disk'])->delete($file['staged'])) {
                report(new RuntimeException('A staged privacy-erasure file requires cleanup.'));
            }
        }
    }

    private function rejectRequest(int $privacyRequestId, int $userId, bool $wasRestricted): void
    {
        DB::transaction(function () use ($privacyRequestId, $userId, $wasRestricted): void {
            PrivacyRequest::query()->whereKey($privacyRequestId)->update([
                'status' => PrivacyRequestStatus::Rejected->value,
                'active_key' => null,
                'outcome_code' => 'erasure_failed',
                'completed_at' => now(),
            ]);

            if (! $wasRestricted) {
                User::query()->whereKey($userId)->update(['processing_restricted_at' => null]);
            }
        });
    }
}
