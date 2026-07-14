<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CandidateNotificationResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Notifications\DatabaseNotification;

class CandidateNotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return CandidateNotificationResource::collection(
            $this->user($request)
                ->notifications()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
        );
    }

    public function read(Request $request, string $id): CandidateNotificationResource
    {
        /** @var DatabaseNotification $notification */
        $notification = $this->user($request)
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();
        $notification->markAsRead();

        return new CandidateNotificationResource($notification->refresh());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
