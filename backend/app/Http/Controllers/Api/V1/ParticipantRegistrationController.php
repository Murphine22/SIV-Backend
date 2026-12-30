<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Registration\RegisterParticipant;
use App\Http\Requests\Api\V1\RegistrationRequest;
use App\Http\Resources\Api\V1\RegistrationResource;
use App\Jobs\SendRegistrationOtp;
use App\Models\Participant;
use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class ParticipantRegistrationController
{
	public function store(RegistrationRequest $request, RegisterParticipant $registerParticipant)
	{
		$result = $registerParticipant->handle($request->validated(), $request->attributes->get('request_id'));
		$participant = $result->participant;

		return ApiResponse::success(
			$request,
			(new RegistrationResource($participant))->resolve($request),
			$participant->phone_verified_at ? 'This registration is already verified.' : 'Registration received. Verify the phone number to continue.',
			$participant->phone_verified_at ? 200 : 202,
		);
	}

	public function resendOtp(Request $request, string $registration, ProtectedValue $protectedValue)
	{
		$participant = Participant::whereKey($registration)->firstOrFail();
		abort_if($participant->phone_verified_at, 409, 'Phone number is already verified.');
		abort_unless(RateLimiter::attempt('siv:registration-otp:'.$participant->phone_hash, 3, fn () => true, 3600), 429, 'OTP request limit reached for this phone number.');
		$code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
		DB::transaction(function () use ($participant, $code, $protectedValue, $request) {
			DB::table('registration_otps')->where('participant_id', $participant->id)->whereNull('verified_at')->update(['verified_at' => now(), 'updated_at' => now()]);
			DB::table('registration_otps')->insert(['participant_id' => $participant->id, 'code_hash' => $protectedValue->blindIndex($code), 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
			DB::table('audit_events')->insert(['event_type' => 'registration.otp_requested', 'subject_type' => 'participant', 'subject_id' => $participant->id, 'metadata' => '{}', 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		});
		SendRegistrationOtp::dispatch($participant->phone_encrypted, $protectedValue->encrypt($code))->onQueue('otp');
		return ApiResponse::success($request, ['registration_id' => $participant->id, 'expires_in_seconds' => 600], 'Verification code sent.', 202);
	}

	public function verifyPhone(Request $request, string $registration, ProtectedValue $protectedValue)
	{
		$data = $request->validate(['code' => ['required', 'digits:6']]);
		$result = DB::transaction(function () use ($registration, $data, $protectedValue, $request) {
			$participant = Participant::whereKey($registration)->lockForUpdate()->firstOrFail();
			if ($participant->phone_verified_at) {
				return ['participant' => $participant, 'already_verified' => true];
			}
			$otp = DB::table('registration_otps')->where('participant_id', $participant->id)->whereNull('verified_at')->latest('id')->lockForUpdate()->first();
			abort_unless($otp, 422, 'No active verification code exists.');
			abort_if($otp->attempts >= 5, 429, 'Verification attempt limit reached.');
			if (now()->greaterThan($otp->expires_at) || ! hash_equals($otp->code_hash, $protectedValue->blindIndex($data['code']))) {
				DB::table('registration_otps')->where('id', $otp->id)->increment('attempts');
				return ['invalid' => true];
			}

			DB::table('registration_otps')->where('id', $otp->id)->update(['verified_at' => now(), 'updated_at' => now()]);
			$participant->phone_verified_at = now();
			$participant->status = 'pending_review';
			$participant->verification_status = 'phone_verified';
			$participant->siv_id = strtoupper(bin2hex(random_bytes(12)));
			$participant->siv_id_issued_at = now();
			$participant->save();
			DB::table('audit_events')->insert(['event_type' => 'registration.phone_verified', 'subject_type' => 'participant', 'subject_id' => $participant->id, 'metadata' => json_encode(['status' => $participant->status]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return ['participant' => $participant, 'already_verified' => false];
		});

		if (isset($result['invalid'])) {
			return response()->json(['success' => false, 'message' => 'Verification code is invalid or expired.', 'errors' => ['code' => ['Verification code is invalid or expired.']], 'meta' => ['request_id' => $request->attributes->get('request_id')]], 422);
		}
		return ApiResponse::success($request, ['siv_id' => $result['participant']->siv_id, 'status' => $result['participant']->status], $result['already_verified'] ? 'Phone number already verified.' : 'Phone verified. Registration is pending review.');
	}
}
