<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class IdentityAccessRequest extends FormRequest
{
	public function authorize(): bool
	{
		return $this->user()?->can('viewIdentity', $this->route('participant')) ?? false;
	}

	public function rules(): array
	{
		return ['reason' => ['required', 'string', 'min:8', 'max:500']];
	}
}
