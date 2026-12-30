<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class RegistrationRequest extends FormRequest
{
	public function authorize(): bool
	{
		return true;
	}

	public function rules(): array
	{
		return [
			'full_name' => ['required', 'string', 'max:160'],
			'phone' => ['required', 'string', 'regex:/^\\+[1-9][0-9]{7,14}$/'],
			'email' => ['nullable', 'email', 'max:254'],
			'location_id' => ['nullable', 'integer', 'exists:locations,id'],
			'identification.type' => ['required', 'in:nin,pvc,passport,drivers_license'],
			'identification.number' => ['required', 'string', 'min:5', 'max:80'],
			'education_level' => ['nullable', 'string', 'max:120'],
			'occupation' => ['nullable', 'string', 'max:120'],
			'employment_status' => ['nullable', 'string', 'max:80'],
			'community_needs' => ['nullable', 'array', 'max:20'],
			'community_needs.*' => ['string', 'max:160'],
			'interest_ids' => ['nullable', 'array', 'max:20'],
			'interest_ids.*' => ['integer', 'exists:taxonomies,id'],
			'skill_ids' => ['nullable', 'array', 'max:50'],
			'skill_ids.*' => ['integer', 'exists:taxonomies,id'],
			'consent.version' => ['required', 'string', 'max:40'],
			'consent.accepted' => ['accepted'],
		];
	}
}
