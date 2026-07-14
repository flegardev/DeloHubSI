<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProcessingIsAllowed
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->processing_restricted_at !== null) {
            return new JsonResponse([
                'message' => 'Processing is restricted for this account.',
                'code' => 'processing_restricted',
            ], 423);
        }

        return $next($request);
    }
}
