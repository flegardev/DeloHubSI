<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminAuditLogController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'action' => ['nullable', 'string', 'max:120'],
        ]);
        $query = AuditLog::query()->with('actor');

        if (isset($validated['action'])) {
            $query->where('action', $validated['action']);
        }

        return AuditLogResource::collection(
            $query->latest()->paginate(30)->withQueryString(),
        );
    }
}
