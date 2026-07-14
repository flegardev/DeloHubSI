<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AlertFrequency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreJobAlertRequest;
use App\Http\Requests\Api\V1\UpdateJobAlertRequest;
use App\Http\Resources\Api\V1\JobAlertResource;
use App\Models\JobAlert;
use App\Models\User;
use App\Services\JobAlertSchedule;
use App\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CandidateJobAlertController extends Controller
{
    private const FILTER_FIELDS = [
        'name',
        'keywords',
        'job_type',
        'workplace',
        'category_id',
        'location_id',
        'frequency',
        'is_active',
    ];

    public function __construct(
        private readonly JobAlertSchedule $schedule,
        private readonly PlatformSettings $settings,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return JobAlertResource::collection(JobAlert::query()
            ->with(['category', 'location'])
            ->where('user_id', $this->user($request)->id)
            ->latest()
            ->get());
    }

    public function store(StoreJobAlertRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $this->assertVerified($user);
        $validated = $request->validated();
        $alert = DB::transaction(function () use ($user, $validated): JobAlert {
            User::query()->lockForUpdate()->findOrFail($user->id);

            $maximumAlerts = $this->settings->integer('max_active_job_alerts');

            if (JobAlert::query()->where('user_id', $user->id)->count() >= $maximumAlerts) {
                throw ValidationException::withMessages([
                    'alerts' => ["Ustvarite lahko največ {$maximumAlerts} opozoril za delovna mesta."],
                ]);
            }

            $frequency = AlertFrequency::from((string) $validated['frequency']);
            $checkedAt = now();

            return JobAlert::query()->create([
                ...Arr::only($validated, self::FILTER_FIELDS),
                'user_id' => $user->id,
                'is_active' => $validated['is_active'] ?? true,
                'last_checked_at' => $checkedAt,
                'next_run_at' => $this->schedule->nextRun($frequency, $checkedAt),
                'last_match_count' => 0,
            ]);
        });

        return (new JobAlertResource($alert->load(['category', 'location'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateJobAlertRequest $request, int $id): JobAlertResource
    {
        $user = $this->user($request);
        $alert = $this->ownedAlert($user, $id);
        $validated = $request->validated();
        $reactivating = $alert->is_active === false && ($validated['is_active'] ?? false) === true;

        if ($reactivating) {
            $this->assertVerified($user);
        }

        $schedulingChanged = $reactivating || array_key_exists('frequency', $validated);
        $filtersChanged = Arr::hasAny($validated, [
            'keywords',
            'job_type',
            'workplace',
            'category_id',
            'location_id',
        ]);
        $alert->fill(Arr::only($validated, self::FILTER_FIELDS));

        if ($schedulingChanged || $filtersChanged) {
            $checkedAt = now();
            $alert->last_checked_at = $checkedAt;
            $alert->next_run_at = $this->schedule->nextRun($alert->frequency, $checkedAt);
        }

        $alert->save();

        return new JobAlertResource($alert->refresh()->load(['category', 'location']));
    }

    public function destroy(Request $request, int $id): Response
    {
        $this->ownedAlert($this->user($request), $id)->delete();

        return response()->noContent();
    }

    private function ownedAlert(User $user, int $id): JobAlert
    {
        return JobAlert::query()
            ->where('user_id', $user->id)
            ->findOrFail($id);
    }

    private function assertVerified(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['Pred vklopom opozoril potrdite svoj e-poštni naslov.'],
            ]);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
