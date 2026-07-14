<?php

namespace App\Http\Middleware;

use App\Models\Job;
use App\Services\JobMetricRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPublicJobView
{
    public function __construct(private readonly JobMetricRecorder $metrics) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->isSuccessful()) {
            $slug = (string) $request->route('slug');
            $jobId = Job::query()->where('slug', $slug)->value('id');

            if (is_numeric($jobId)) {
                $this->metrics->recordView((int) $jobId);
            }
        }

        return $response;
    }
}
