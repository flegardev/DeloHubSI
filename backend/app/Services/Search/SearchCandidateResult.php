<?php

namespace App\Services\Search;

final readonly class SearchCandidateResult
{
    /**
     * @param  list<int>  $jobIds
     * @param  list<string>  $suggestions
     */
    public function __construct(
        public array $jobIds,
        public array $suggestions = [],
    ) {}
}
