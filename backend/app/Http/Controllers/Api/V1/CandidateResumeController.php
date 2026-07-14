<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\ResumeUploaded;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreResumeRequest;
use App\Http\Resources\Api\V1\ResumeResource;
use App\Jobs\ScanResume;
use App\Models\CandidateProfile;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CandidateResumeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $resumes = Resume::query()
            ->whereHas('candidateProfile', fn ($query) => $query->where('user_id', $this->user($request)->id))
            ->orderByDesc('is_default')
            ->latest()
            ->get();

        return ResumeResource::collection($resumes);
    }

    public function store(StoreResumeRequest $request): JsonResponse
    {
        $profile = $this->candidateProfile($request);
        $validated = $request->validated();
        $file = $validated['file'] ?? null;

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => ['A resume file is required.']]);
        }

        $disk = $this->privateDisk();
        $extension = Str::lower($file->getClientOriginalExtension());
        $filename = Str::uuid()->toString().'.'.$extension;
        $quarantineDirectory = ".quarantine/resumes/{$profile->id}";
        $path = $quarantineDirectory.'/'.$filename;
        $storedPath = Storage::disk($disk)->putFileAs($quarantineDirectory, $file, $filename);

        if ($storedPath === false) {
            throw new RuntimeException('The resume could not be stored.');
        }

        $sha256 = hash_file('sha256', $file->getRealPath());

        if ($sha256 === false) {
            Storage::disk($disk)->delete($path);

            throw new RuntimeException('The resume checksum could not be calculated.');
        }

        $originalFilename = $this->safeOriginalFilename($file, $extension);
        $displayName = trim((string) ($validated['display_name'] ?? ''));
        $requestedDefault = (bool) ($validated['is_default'] ?? false);

        try {
            $resume = DB::transaction(function () use (
                $profile,
                $disk,
                $storedPath,
                $originalFilename,
                $file,
                $sha256,
                $displayName,
                $requestedDefault,
            ): Resume {
                $lockedProfile = CandidateProfile::query()
                    ->lockForUpdate()
                    ->findOrFail($profile->id);
                $makeDefault = $requestedDefault || ! $lockedProfile->resumes()->exists();

                if ($makeDefault) {
                    $lockedProfile->resumes()->update(['is_default' => false]);
                }

                return $lockedProfile->resumes()->create([
                    'display_name' => $displayName !== ''
                        ? $displayName
                        : Str::limit(pathinfo($originalFilename, PATHINFO_FILENAME), 120, ''),
                    'original_filename' => $originalFilename,
                    'disk' => $disk,
                    'path' => $storedPath,
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'sha256' => $sha256,
                    'is_default' => $makeDefault,
                    'scan_status' => 'pending',
                    'quarantined_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($storedPath);

            throw $exception;
        }

        ResumeUploaded::dispatch($resume);
        ScanResume::dispatch($resume->id);

        return (new ResumeResource($resume))->response()->setStatusCode(201);
    }

    public function destroy(Resume $resume): Response
    {
        Gate::authorize('delete', $resume);

        if ($resume->applications()->exists()) {
            throw ValidationException::withMessages([
                'resume' => ['A resume used by an application cannot be deleted.'],
            ]);
        }

        $disk = $this->privateDisk($resume->disk);
        $trashPath = '.deleting/'.Str::uuid()->toString();
        $moved = Storage::disk($disk)->exists($resume->path);

        if ($moved && ! Storage::disk($disk)->move($resume->path, $trashPath)) {
            throw new RuntimeException('The resume could not be prepared for deletion.');
        }

        try {
            DB::transaction(function () use ($resume): void {
                $profile = CandidateProfile::query()
                    ->lockForUpdate()
                    ->findOrFail($resume->candidate_profile_id);
                $lockedResume = Resume::query()->lockForUpdate()->findOrFail($resume->id);
                $wasDefault = $lockedResume->is_default;
                $lockedResume->delete();

                if ($wasDefault) {
                    $profile->resumes()->latest()->first()?->update(['is_default' => true]);
                }
            });
        } catch (Throwable $exception) {
            if ($moved) {
                Storage::disk($disk)->move($trashPath, $resume->path);
            }

            throw $exception;
        }

        if ($moved && ! Storage::disk($disk)->delete($trashPath)) {
            report(new RuntimeException('A deleted resume file remains in temporary private storage.'));
        }

        return response()->noContent();
    }

    public function downloadUrl(Request $request, Resume $resume): JsonResponse
    {
        $this->user($request);
        Gate::authorize('download', $resume);
        $expiresAt = now()->addMinutes((int) config('resumes.download_ttl_minutes'));

        return response()->json([
            'data' => [
                'url' => URL::temporarySignedRoute('resumes.download', $expiresAt, ['resume' => $resume]),
                'expires_at' => $expiresAt->toIso8601String(),
            ],
        ]);
    }

    private function candidateProfile(Request $request): CandidateProfile
    {
        $profile = $this->user($request)->candidateProfile;

        if ($profile === null) {
            throw ValidationException::withMessages([
                'profile' => ['Create a candidate profile before uploading a resume.'],
            ]);
        }

        return $profile;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }

    private function privateDisk(?string $disk = null): string
    {
        $disk ??= (string) config('resumes.disk', 'local');
        $configuration = config("filesystems.disks.{$disk}");

        if (! is_array($configuration) || $disk === 'public' || ($configuration['visibility'] ?? null) === 'public') {
            throw new RuntimeException('The configured resume disk must be private.');
        }

        return $disk;
    }

    private function safeOriginalFilename(UploadedFile $file, string $extension): string
    {
        $filename = Str::of($file->getClientOriginalName())
            ->replace('\\', '/')
            ->afterLast('/')
            ->replaceMatches('/[\x00-\x1F\x7F]/u', '')
            ->limit(255, '')
            ->toString();

        return $filename !== '' ? $filename : 'resume.'.$extension;
    }
}
