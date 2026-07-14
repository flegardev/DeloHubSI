<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavedJobStatusRequest;
use App\Http\Resources\Api\V1\SavedJobResource;
use App\Models\Job;
use App\Models\SavedJob;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class CandidateSavedJobController extends Controller
{
    private const SAVED_JOB_RELATIONS = [
        'job.company',
        'job.category',
        'job.location',
        'job.skills',
        'job.studentDetails',
        'job.careerDetails',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $savedJobs = SavedJob::query()
            ->with(self::SAVED_JOB_RELATIONS)
            ->where('user_id', $this->user($request)->id)
            ->whereIn('job_id', Job::query()->publiclyVisible()->select('id'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return SavedJobResource::collection($savedJobs);
    }

    public function status(SavedJobStatusRequest $request): JsonResponse
    {
        $validated = $request->validated();
        /** @var list<int> $jobIds */
        $jobIds = $validated['job_ids'];
        $savedJobIds = SavedJob::query()
            ->where('user_id', $this->user($request)->id)
            ->whereIn('job_id', $jobIds)
            ->whereIn('job_id', Job::query()->publiclyVisible()->select('id'))
            ->orderBy('job_id')
            ->pluck('job_id')
            ->all();

        return response()->json(['data' => ['saved_job_ids' => $savedJobIds]]);
    }

    public function update(Request $request, Job $job): SavedJobResource
    {
        abort_unless(
            Job::query()->publiclyVisible()->whereKey($job->getKey())->exists(),
            404,
        );

        $user = $this->user($request);
        $now = now();
        SavedJob::query()->insertOrIgnore([
            'user_id' => $user->id,
            'job_id' => $job->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $savedJob = SavedJob::query()
            ->where('user_id', $user->id)
            ->where('job_id', $job->id)
            ->firstOrFail();

        return new SavedJobResource($savedJob->load(self::SAVED_JOB_RELATIONS));
    }

    public function destroy(Request $request, string $slug): Response
    {
        SavedJob::query()
            ->where('user_id', $this->user($request)->id)
            ->whereIn('job_id', Job::withTrashed()->where('slug', $slug)->select('id'))
            ->delete();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
