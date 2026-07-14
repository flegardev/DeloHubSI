<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Job;
use Illuminate\Http\Request;

/** @mixin Job */
class AdminJobResource extends EmployerJobResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'company' => new CompanySummaryResource($this->company),
        ];
    }
}
