<?php

namespace App\Http\Middleware;

use App\Models\Job;
use App\Services\JobMetricRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordJobApplication
{
    public function __construct(private readonly JobMetricRecorder $metrics) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $job = $request->route('job');

        if ($response->getStatusCode() === Response::HTTP_CREATED && $job instanceof Job) {
            $this->metrics->recordApplication($job->id);
        }

        return $response;
    }
}
