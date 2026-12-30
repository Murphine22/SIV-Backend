<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\HousingEoi;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HousingEoiController
{
	public function store(Request $request)
	{
		$data = $request->validate([
			'location_id' => ['required', 'integer', 'exists:locations,id'],
			'housing_category' => ['required', 'in:studio,one_bedroom,two_bedroom,three_bedroom,student_accommodation'],
			'household_status' => ['required', 'string', 'max:50'],
			'arrangement' => ['required', 'string', 'max:50'],
			'household_size' => ['nullable', 'integer', 'between:1,30'],
			'consent.accepted' => ['accepted'],
		]);
		$eoi = DB::transaction(function () use ($data, $request) {
			$eoi = HousingEoi::create([
				'id' => (string) Str::uuid(), 'participant_id' => $request->user()?->participant_id,
				'location_id' => $data['location_id'], 'housing_category' => $data['housing_category'],
				'household_status' => $data['household_status'], 'arrangement' => $data['arrangement'],
				'household_size' => $data['household_size'] ?? null, 'status' => 'submitted',
				'consent_given' => true, 'consented_at' => now(),
			]);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()?->id, 'event_type' => 'housing_eoi.submitted', 'subject_type' => 'housing_eoi', 'subject_id' => $eoi->id, 'metadata' => json_encode(['location_id' => $eoi->location_id, 'category' => $eoi->housing_category]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $eoi;
		});
		return ApiResponse::success($request, ['id' => $eoi->id, 'status' => $eoi->status], 'Housing expression of interest received.', 201);
	}
}
