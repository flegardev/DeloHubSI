<?php

namespace App\Contracts;

use App\Services\Search\SearchCandidateResult;

interface JobSearchIndex
{
    public function isHealthy(): bool;

    public function search(string $text, int $limit): SearchCandidateResult;

    /** @param array<string, mixed> $document */
    public function upsert(int $jobId, array $document): void;

    public function delete(int $jobId): void;

    public function recreate(): void;
}
