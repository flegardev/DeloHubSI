<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CandidateProfileType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateCandidateProfileRequest;
use App\Http\Resources\Api\V1\CandidateProfileResource;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CandidateProfileController extends Controller
{
    private const RELATIONS = ['location', 'studentProfile', 'careerProfile'];

    public function show(Request $request): CandidateProfileResource|JsonResponse
    {
        $profile = $this->user($request)->candidateProfile()->with(self::RELATIONS)->first();

        if ($profile === null) {
            return response()->json(['data' => null]);
        }

        return new CandidateProfileResource($profile);
    }

    public function update(UpdateCandidateProfileRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validated();
        $profileType = CandidateProfileType::from((string) $validated['profile_type']);

        $profile = DB::transaction(function () use ($user, $validated, $profileType): CandidateProfile {
            $profile = $user->candidateProfile()->updateOrCreate([], [
                'location_id' => $validated['location_id'] ?? null,
                'profile_type' => $profileType,
                'headline' => $validated['headline'] ?? null,
                'bio' => $validated['bio'] ?? null,
                'phone' => $validated['phone'] ?? null,
            ]);

            if (in_array($profileType, [CandidateProfileType::Student, CandidateProfileType::Both], true)) {
                /** @var array<string, mixed> $studentProfile */
                $studentProfile = $validated['student_profile'];
                $profile->studentProfile()->updateOrCreate([], $studentProfile);
            } else {
                $profile->studentProfile()->delete();
            }

            if (in_array($profileType, [CandidateProfileType::Career, CandidateProfileType::Both], true)) {
                /** @var array<string, mixed> $careerProfile */
                $careerProfile = $validated['career_profile'];
                $profile->careerProfile()->updateOrCreate([], $careerProfile);
            } else {
                $profile->careerProfile()->delete();
            }

            return $profile;
        });

        return (new CandidateProfileResource($profile->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(200);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
