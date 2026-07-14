<?php

namespace App\Services\Search;

use App\Contracts\JobSearchIndex;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final class ElasticsearchJobSearchIndex implements JobSearchIndex
{
    public function isHealthy(): bool
    {
        if (! (bool) config('search.enabled', true)) {
            return false;
        }

        try {
            $response = $this->client()->get('/_cluster/health');

            return $response->successful() && $response->json('status') !== 'red';
        } catch (Throwable) {
            return false;
        }
    }

    public function search(string $text, int $limit): SearchCandidateResult
    {
        $configuredLimit = min(1000, max(1, (int) config('search.candidate_limit', 500)));
        $limit = min(max(1, $limit), $configuredLimit);

        $response = $this->request(fn (PendingRequest $client): Response => $client->post(
            '/'.$this->index().'/_search',
            [
                'size' => $limit,
                '_source' => ['id'],
                'query' => [
                    'multi_match' => [
                        'query' => $text,
                        'fields' => ['title^5', 'company_name^3', 'skill_names^3', 'description'],
                        'type' => 'best_fields',
                        'fuzziness' => 'AUTO',
                    ],
                ],
                'suggest' => [
                    'job_title' => [
                        'text' => $text,
                        'term' => ['field' => 'title'],
                    ],
                ],
            ],
        ));

        $hits = $response->json('hits.hits', []);
        $jobIds = collect(is_array($hits) ? $hits : [])
            ->map(fn (mixed $hit): int => (int) (is_array($hit)
                ? data_get($hit, '_source.id', data_get($hit, '_id', 0))
                : 0))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $options = $response->json('suggest.job_title.0.options', []);
        $suggestions = collect(is_array($options) ? $options : [])
            ->map(fn (mixed $option): string => is_array($option) ? trim((string) ($option['text'] ?? '')) : '')
            ->filter()
            ->unique()
            ->take(5)
            ->values()
            ->all();

        return new SearchCandidateResult($jobIds, $suggestions);
    }

    public function upsert(int $jobId, array $document): void
    {
        $this->request(fn (PendingRequest $client): Response => $client->put(
            '/'.$this->index().'/_doc/'.$jobId,
            $document,
        ));
    }

    public function delete(int $jobId): void
    {
        try {
            $response = $this->client()->delete('/'.$this->index().'/_doc/'.$jobId);

            if (! $response->successful() && $response->status() !== 404) {
                $response->throw();
            }
        } catch (SearchBackendUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new SearchBackendUnavailable('Elasticsearch delete failed.', previous: $exception);
        }
    }

    public function recreate(): void
    {
        try {
            $delete = $this->client()->delete('/'.$this->index());

            if (! $delete->successful() && $delete->status() !== 404) {
                $delete->throw();
            }

            $this->request(fn (PendingRequest $client): Response => $client->put(
                '/'.$this->index(),
                [
                    'settings' => [
                        'number_of_shards' => (int) config('search.shards', 1),
                        'number_of_replicas' => (int) config('search.replicas', 0),
                    ],
                    'mappings' => [
                        'dynamic' => 'strict',
                        'properties' => $this->mapping(),
                    ],
                ],
            ));
        } catch (SearchBackendUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new SearchBackendUnavailable('Elasticsearch index recreation failed.', previous: $exception);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function mapping(): array
    {
        return [
            'id' => ['type' => 'long'],
            'slug' => ['type' => 'keyword'],
            'title' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'description' => ['type' => 'text'],
            'type' => ['type' => 'keyword'],
            'workplace' => ['type' => 'keyword'],
            'featured' => ['type' => 'boolean'],
            'published_at' => ['type' => 'date'],
            'expires_at' => ['type' => 'date'],
            'company_id' => ['type' => 'long'],
            'company_name' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
            'category_id' => ['type' => 'long'],
            'category_name' => ['type' => 'text'],
            'category_slug' => ['type' => 'keyword'],
            'location_id' => ['type' => 'long'],
            'location_name' => ['type' => 'text'],
            'location_slug' => ['type' => 'keyword'],
            'location_region' => ['type' => 'keyword'],
            'skill_ids' => ['type' => 'long'],
            'skill_names' => ['type' => 'text'],
            'skill_slugs' => ['type' => 'keyword'],
            'gross_hourly_rate' => ['type' => 'scaled_float', 'scaling_factor' => 100],
            'weekly_hours' => ['type' => 'integer'],
            'salary_min' => ['type' => 'scaled_float', 'scaling_factor' => 100],
            'salary_max' => ['type' => 'scaled_float', 'scaling_factor' => 100],
            'salary_basis' => ['type' => 'keyword'],
            'employment_type' => ['type' => 'keyword'],
            'contract_type' => ['type' => 'keyword'],
            'seniority_level' => ['type' => 'keyword'],
        ];
    }

    /** @param callable(PendingRequest): Response $callback */
    private function request(callable $callback): Response
    {
        try {
            $response = $callback($this->client());
            $response->throw();

            return $response;
        } catch (Throwable $exception) {
            throw new SearchBackendUnavailable('Elasticsearch request failed.', previous: $exception);
        }
    }

    private function client(): PendingRequest
    {
        $caBundle = trim((string) config('search.ca_bundle', ''));
        $client = Http::baseUrl(rtrim((string) config('search.url'), '/'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout((int) config('search.connect_timeout_seconds', 1))
            ->timeout((int) config('search.timeout_seconds', 2))
            ->withOptions([
                'verify' => $caBundle !== '' ? $caBundle : (bool) config('search.verify_tls', true),
            ]);

        $username = trim((string) config('search.username', ''));

        if ($username !== '') {
            $client->withBasicAuth($username, (string) config('search.password', ''));
        }

        return $client;
    }

    private function index(): string
    {
        return trim((string) config('search.index', 'delo_hub_jobs'), '/');
    }
}
