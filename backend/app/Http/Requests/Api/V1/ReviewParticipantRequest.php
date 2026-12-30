<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ReviewParticipantRequest extends FormRequest
{
	public function authorize(): bool
	{
		return $this->user()?->can('review', $this->route('participant')) ?? false;
	}

	public function rules(): array
	{
		return [
			'decision' => ['required', 'in:approved,rejected'],
			'identity_reviewed' => ['required_if:decision,approved', 'accepted'],
			'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
		];
	}
}
