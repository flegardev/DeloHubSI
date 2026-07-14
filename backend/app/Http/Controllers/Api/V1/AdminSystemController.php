<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\JobSearchIndex;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AdminSystemController extends Controller
{
    public function __construct(private readonly JobSearchIndex $searchIndex) {}

    public function overview(): JsonResponse
    {
        $database = $this->check(fn (): bool => DB::select('SELECT 1') !== []);
        $redis = $this->check(function (): bool {
            $pong = Redis::connection()->command('ping');

            return $pong === true || strtoupper((string) $pong) === 'PONG';
        });
        $search = $this->check(fn (): bool => $this->searchIndex->isHealthy());
        $queuePending = Schema::hasTable('queued_jobs') ? DB::table('queued_jobs')->count() : 0;
        $queueFailed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $outboxPending = Schema::hasTable('domain_outbox_events')
            ? DB::table('domain_outbox_events')->whereNull('published_at')->count()
            : null;

        return response()->json(['data' => [
            'status' => in_array('down', [$database, $redis, $search], true) ? 'degraded' : 'ok',
            'dependencies' => [
                'database' => $database,
                'redis' => $redis,
                'elasticsearch' => $search,
                'rabbitmq' => $outboxPending === null ? 'not_configured' : 'outbox_monitored',
            ],
            'queues' => [
                'pending' => $queuePending,
                'failed' => $queueFailed,
                'outbox_pending' => $outboxPending,
            ],
            'timestamp' => now()->toIso8601String(),
        ]]);
    }

    public function failedJobs(Request $request): JsonResponse
    {
        $validated = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $jobs = DB::table('failed_jobs')
            ->select(['id', 'uuid', 'connection', 'queue', 'exception', 'failed_at'])
            ->orderByDesc('failed_at')
            ->paginate((int) ($validated['per_page'] ?? 30))
            ->withQueryString();
        /** @var list<object{id: int, uuid: string, connection: string, queue: string, exception: string, failed_at: string}> $failedJobRows */
        $failedJobRows = $jobs->items();
        $data = [];

        foreach ($failedJobRows as $job) {
            $data[] = [
                'id' => $job->id,
                'uuid' => $job->uuid,
                'connection' => $job->connection,
                'queue' => $job->queue,
                'error' => Str::limit(Str::before($job->exception, "\n"), 240),
                'failed_at' => $job->failed_at,
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'per_page' => $jobs->perPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    private function check(callable $callback): string
    {
        try {
            return $callback() ? 'ok' : 'down';
        } catch (Throwable) {
            return 'down';
        }
    }
}
