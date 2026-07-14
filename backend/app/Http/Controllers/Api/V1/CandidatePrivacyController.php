<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmPrivacyActionRequest;
use App\Http\Requests\Api\V1\EraseCandidateAccountRequest;
use App\Http\Resources\Api\V1\PrivacyRequestResource;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CandidateDataExporter;
use App\Services\CandidateErasureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CandidatePrivacyController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PrivacyRequestResource::collection(
            $this->user($request)->privacyRequests()->latest('requested_at')->get(),
        );
    }

    public function export(Request $request, CandidateDataExporter $exporter): JsonResponse
    {
        $user = $this->user($request);
        $privacyRequest = DB::transaction(function () use ($user): PrivacyRequest {
            $privacyRequest = $user->privacyRequests()->create([
                'reference' => (string) Str::uuid(),
                'type' => PrivacyRequestType::Export,
                'status' => PrivacyRequestStatus::Completed,
                'outcome_code' => 'json_delivered',
                'requested_at' => now(),
                'completed_at' => now(),
            ]);
            $this->auditLogger->record(
                $user,
                'privacy.data_exported',
                $privacyRequest,
                ['request_reference' => $privacyRequest->reference],
            );

            return $privacyRequest;
        });
        $payload = $exporter->export($user->fresh() ?? $user);

        return response()->json(['data' => $payload], headers: [
            'Content-Disposition' => 'attachment; filename="delohub-data-export.json"',
            'X-Privacy-Request' => $privacyRequest->reference,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function restrict(ConfirmPrivacyActionRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $privacyRequest = DB::transaction(function () use ($user): PrivacyRequest {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $wasRestricted = $lockedUser->processing_restricted_at !== null;
            $lockedUser->forceFill(['processing_restricted_at' => $lockedUser->processing_restricted_at ?? now()])->save();
            $privacyRequest = $lockedUser->privacyRequests()->create([
                'reference' => (string) Str::uuid(),
                'type' => PrivacyRequestType::Restriction,
                'status' => PrivacyRequestStatus::Completed,
                'outcome_code' => $wasRestricted ? 'already_restricted' : 'processing_restricted',
                'requested_at' => now(),
                'completed_at' => now(),
            ]);
            $this->auditLogger->record(
                $lockedUser,
                'privacy.processing_restricted',
                $privacyRequest,
                ['request_reference' => $privacyRequest->reference],
            );

            return $privacyRequest;
        });

        return response()->json([
            'data' => [
                'processing_restricted_at' => $user->fresh()?->processing_restricted_at?->toIso8601String(),
                'request' => new PrivacyRequestResource($privacyRequest),
            ],
        ]);
    }

    public function unrestrict(ConfirmPrivacyActionRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $privacyRequest = DB::transaction(function () use ($user): PrivacyRequest {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $wasRestricted = $lockedUser->processing_restricted_at !== null;
            $lockedUser->forceFill(['processing_restricted_at' => null])->save();
            $privacyRequest = $lockedUser->privacyRequests()->create([
                'reference' => (string) Str::uuid(),
                'type' => PrivacyRequestType::Restriction,
                'status' => PrivacyRequestStatus::Completed,
                'outcome_code' => $wasRestricted ? 'processing_resumed' : 'already_unrestricted',
                'requested_at' => now(),
                'completed_at' => now(),
            ]);
            $this->auditLogger->record(
                $lockedUser,
                'privacy.processing_resumed',
                $privacyRequest,
                ['request_reference' => $privacyRequest->reference],
            );

            return $privacyRequest;
        });

        return response()->json([
            'data' => [
                'processing_restricted_at' => null,
                'request' => new PrivacyRequestResource($privacyRequest),
            ],
        ]);
    }

    public function erase(
        EraseCandidateAccountRequest $request,
        CandidateErasureService $erasureService,
    ): Response {
        $erasureService->erase($this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
