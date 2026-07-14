<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->suspended_at !== null) {
            return new JsonResponse([
                'message' => 'This account is suspended.',
                'code' => 'account_suspended',
            ], 423);
        }

        return $next($request);
    }
}
