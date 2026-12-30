<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Investor;
use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestorController
{
	public function store(Request $request, ProtectedValue $protectedValue)
	{
		$data = $request->validate([
			'investor_type' => ['required', 'in:individual,business,developer,diaspora,development_partner,other'],
			'organization_name' => ['nullable', 'string', 'max:180'],
			'contact_name' => ['required', 'string', 'max:160'],
			'email' => ['nullable', 'email', 'max:254'],
			'phone' => ['required', 'string', 'regex:/^\\+[1-9][0-9]{7,14}$/'],
			'sectors' => ['required', 'array', 'min:1', 'max:10'],
			'sectors.*' => ['string', 'in:housing,agriculture,processing,enterprise,artisan_empowerment,infrastructure'],
			'preferred_location_ids' => ['required', 'array', 'max:20'],
			'preferred_location_ids.*' => ['integer', 'exists:locations,id'],
			'capacity_band' => ['nullable', 'string', 'max:50'],
			'investment_type' => ['required', 'string', 'max:80'],
			'location_preference' => ['required', 'in:own_community,elsewhere,either'],
			'consent.accepted' => ['accepted'],
		]);
		$investor = DB::transaction(function () use ($data, $protectedValue, $request) {
			$investor = Investor::create([
				'id' => (string) Str::uuid(), 'investor_type' => $data['investor_type'],
				'organization_name' => isset($data['organization_name']) ? $protectedValue->encrypt($data['organization_name']) : null, 'contact_name' => $protectedValue->encrypt($data['contact_name']),
				'email_encrypted' => isset($data['email']) ? $protectedValue->encrypt($data['email']) : null,
				'phone_encrypted' => $protectedValue->encrypt($data['phone']),
				'phone_hash' => $protectedValue->blindIndex($data['phone']), 'sectors' => array_values(array_unique($data['sectors'])),
				'preferred_location_ids' => array_values(array_unique($data['preferred_location_ids'])),
				'capacity_band' => $data['capacity_band'] ?? null, 'investment_type' => $data['investment_type'],
				'location_preference' => $data['location_preference'], 'status' => 'new', 'consent_given' => true, 'consented_at' => now(),
			]);
			DB::table('audit_events')->insert(['event_type' => 'investor.eoi_submitted', 'subject_type' => 'investor', 'subject_id' => $investor->id, 'metadata' => '{}', 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $investor;
		});
		return ApiResponse::success($request, ['id' => $investor->id, 'status' => $investor->status], 'Investor expression of interest received.', 201);
	}
}
