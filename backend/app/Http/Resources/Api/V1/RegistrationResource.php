<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationResource extends JsonResource
{
	public function toArray(Request $request): array
	{
		return [
			'registration_id' => $this->id,
			'status' => $this->status,
			'next_step' => $this->phone_verified_at ? 'review' : 'phone_verification',
		];
	}
}
