<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParticipantSummaryResource extends JsonResource
{
	public function toArray(Request $request): array
	{
		return [
			'id' => $this->id,
			'siv_id' => $this->siv_id,
			'full_name' => $this->full_name,
			'status' => $this->status,
			'verification_status' => $this->verification_status,
			'location' => $this->whenLoaded('location', fn () => $this->location?->only('id', 'name', 'level')),
			'registered_at' => $this->created_at,
		];
	}
}
