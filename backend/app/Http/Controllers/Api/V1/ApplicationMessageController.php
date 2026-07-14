<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreApplicationMessageRequest;
use App\Http\Resources\Api\V1\ApplicationMessageResource;
use App\Models\ApplicationMessage;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationMessageNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

class ApplicationMessageController extends Controller
{
    public function index(Request $request, JobApplication $application): AnonymousResourceCollection
    {
        Gate::authorize('viewMessages', $application);
        $user = $this->user($request);

        $application->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApplicationMessageResource::collection(
            $application->messages()->with('sender.role')->oldest()->paginate(50)->withQueryString(),
        );
    }

    public function store(
        StoreApplicationMessageRequest $request,
        JobApplication $application,
    ): JsonResponse {
        Gate::authorize('sendMessage', $application);
        $sender = $this->user($request);
        $message = $application->messages()->create([
            'sender_id' => $sender->id,
            'body' => $request->validated('body'),
        ]);

        $application->loadMissing(['candidateProfile.user', 'job.company.members', 'job']);
        $recipients = $sender->hasRole(RoleName::Candidate)
            ? $application->job->company->members->where('id', '!=', $sender->id)
            : collect([$application->candidateProfile->user])->where('id', '!=', $sender->id);

        $candidateIsSending = $sender->hasRole(RoleName::Candidate);
        Notification::send(
            $recipients,
            new ApplicationMessageNotification(
                $application->id,
                $application->job->title,
                $sender->name,
                $candidateIsSending ? '/employers' : '/candidate',
            ),
        );

        return (new ApplicationMessageResource(
            ApplicationMessage::query()->with('sender.role')->findOrFail($message->id),
        ))->response()->setStatusCode(201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
