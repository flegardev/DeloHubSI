<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AdminPrivacyRequestIndexRequest;
use App\Http\Resources\Api\V1\AdminPrivacyRequestResource;
use App\Models\PrivacyRequest;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminPrivacyRequestController extends Controller
{
    public function __invoke(AdminPrivacyRequestIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $query = PrivacyRequest::query()->with('user:id,name,email,anonymized_at');

        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['candidate_id'])) {
            $query->where('user_id', $validated['candidate_id']);
        }

        if (isset($validated['requested_from'])) {
            $query->whereDate('requested_at', '>=', $validated['requested_from']);
        }

        if (isset($validated['requested_to'])) {
            $query->whereDate('requested_at', '<=', $validated['requested_to']);
        }

        return AdminPrivacyRequestResource::collection(
            $query
                ->orderByDesc('requested_at')
                ->orderByDesc('id')
                ->paginate((int) ($validated['per_page'] ?? 30))
                ->withQueryString(),
        );
    }
}
