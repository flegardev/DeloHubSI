<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AbuseReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AbuseReport */
class ReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'category' => $this->category->value,
            'details' => $this->details,
            'status' => $this->status->value,
            'reporter' => $this->whenLoaded('reporter', fn (): ?array => $this->reporter === null ? null : [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
                'email' => $this->reporter->email,
            ]),
            'resolver' => $this->whenLoaded('resolver', fn (): ?array => $this->resolver === null ? null : [
                'id' => $this->resolver->id,
                'name' => $this->resolver->name,
            ]),
            'resolution_note' => $this->resolution_note,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
