<?php

namespace App\Http\Resources\Api\V1\Voting;

use Illuminate\Http\Resources\Json\JsonResource;

class PollOptionResource extends JsonResource
{
    /**
     * @return array<string,mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'sort_order' => (int) $this->sort_order,
            // votes_count is injected by the controller when results are visible
            // (member has voted OR poll is closed); the resource stays dumb and
            // does not decide visibility. A transient `votes_count` attribute set
            // on the model is surfaced here; otherwise it is null.
            'votes_count' => $this->votes_count ?? null,
        ];
    }
}
