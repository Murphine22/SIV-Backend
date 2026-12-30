<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\IdentityAccessRequest;
use App\Models\Participant;
use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class IdentityReviewController
{
	public function show(IdentityAccessRequest $request, Participant $participant, ProtectedValue $protectedValue)
	{
		$user = $request->user();
		$identity = DB::table('participant_identities')->where('participant_id', $participant->id)->first();
		abort_unless($identity, 404, 'Identity record not found.');
		DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'participant.identity_read', 'subject_type' => 'participant_identity', 'subject_id' => (string) $identity->id, 'metadata' => json_encode(['reason' => $request->input('reason')]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		return ApiResponse::success($request, [
			'document_type' => $identity->document_type,
			'document_number' => $protectedValue->decrypt($identity->document_number_encrypted),
			'verification_status' => $identity->verification_status,
			'verified_at' => $identity->verified_at,
		], 'Restricted identity record.');
	}
}
