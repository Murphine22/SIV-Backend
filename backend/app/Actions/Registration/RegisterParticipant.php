<?php

namespace App\Actions\Registration;

use App\Data\RegistrationResult;
use App\Jobs\SendRegistrationOtp;
use App\Models\Participant;
use App\Models\ParticipantConsent;
use App\Services\ProtectedValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RegisterParticipant
{
	public function __construct(private readonly ProtectedValue $protectedValue) {}

	public function handle(array $data, ?string $requestId): RegistrationResult
	{
		$phoneHash = $this->protectedValue->blindIndex($data['phone']);
		abort_unless(RateLimiter::attempt('siv:registration-otp:'.$phoneHash, 3, fn () => true, 3600), 429, 'OTP request limit reached for this phone number.');
		$otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
		$otpQueued = false;

		$participant = DB::transaction(function () use ($data, $phoneHash, $requestId, $otp, &$otpQueued) {
			DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$phoneHash]);
			$existing = Participant::where('phone_hash', $phoneHash)->first();
			if ($existing) {
				if (! $existing->phone_verified_at) {
					DB::table('registration_otps')->where('participant_id', $existing->id)->whereNull('verified_at')->update(['verified_at' => now(), 'updated_at' => now()]);
					DB::table('registration_otps')->insert(['participant_id' => $existing->id, 'code_hash' => $this->protectedValue->blindIndex($otp), 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
					$otpQueued = true;
				}
				return $existing;
			}

			$identityHash = $this->protectedValue->blindIndex($data['identification']['number']);
			DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$data['identification']['type'].':'.$identityHash]);
			if (DB::table('participant_identities')->where('document_type', $data['identification']['type'])->where('document_number_hash', $identityHash)->exists()) {
				throw ValidationException::withMessages(['identification.number' => ['This identification document is already registered.']]);
			}

			$otpQueued = true;
			$participant = Participant::create([
				'id' => (string) Str::uuid(),
				'full_name' => $data['full_name'],
				'phone_encrypted' => $this->protectedValue->encrypt($data['phone']),
				'phone_hash' => $phoneHash,
				'email_encrypted' => isset($data['email']) ? $this->protectedValue->encrypt($data['email']) : null,
				'location_id' => $data['location_id'] ?? null,
				'status' => 'pending_verification',
				'verification_status' => 'pending',
			]);
			ParticipantConsent::create([
				'participant_id' => $participant->id,
				'consent_type' => 'participant_registration',
				'version' => $data['consent']['version'],
				'consented_at' => now(),
			]);
			DB::table('participant_identities')->insert([
				'participant_id' => $participant->id,
				'document_type' => $data['identification']['type'],
				'document_number_encrypted' => $this->protectedValue->encrypt($data['identification']['number']),
				'document_number_hash' => $identityHash,
				'verification_status' => 'pending',
				'created_at' => now(), 'updated_at' => now(),
			]);
			DB::table('participant_profiles')->insert([
				'participant_id' => $participant->id,
				'education_level' => isset($data['education_level']) ? $this->protectedValue->encrypt($data['education_level']) : null,
				'occupation' => isset($data['occupation']) ? $this->protectedValue->encrypt($data['occupation']) : null,
				'employment_status' => isset($data['employment_status']) ? $this->protectedValue->encrypt($data['employment_status']) : null,
				'community_needs' => json_encode($data['community_needs'] ?? []),
				'created_at' => now(), 'updated_at' => now(),
			]);

			$interestIds = array_values(array_unique($data['interest_ids'] ?? []));
			$skillIds = array_values(array_unique($data['skill_ids'] ?? []));
			$taxonomyIds = array_values(array_unique(array_merge($interestIds, $skillIds)));
			$taxonomies = DB::table('taxonomies')->whereIn('id', $taxonomyIds)->get(['id', 'type'])->keyBy('id');
			foreach ($interestIds as $interestId) {
				abort_unless(isset($taxonomies[$interestId]) && $taxonomies[$interestId]->type === 'interest', 422, 'Invalid interest taxonomy selected.');
			}
			foreach ($skillIds as $skillId) {
				abort_unless(isset($taxonomies[$skillId]) && $taxonomies[$skillId]->type === 'skill', 422, 'Invalid skill taxonomy selected.');
			}
			foreach ($taxonomyIds as $taxonomyId) {
				DB::table('participant_taxonomies')->insert(['participant_id' => $participant->id, 'taxonomy_id' => $taxonomyId, 'created_at' => now(), 'updated_at' => now()]);
			}
			DB::table('registration_otps')->insert([
				'participant_id' => $participant->id,
				'code_hash' => $this->protectedValue->blindIndex($otp),
				'expires_at' => now()->addMinutes(10),
				'created_at' => now(), 'updated_at' => now(),
			]);
			DB::table('audit_events')->insert([
				'event_type' => 'registration.submitted', 'subject_type' => 'participant', 'subject_id' => $participant->id,
				'metadata' => json_encode(['status' => $participant->status]),
				'request_id' => $requestId, 'created_at' => now(),
			]);
			return $participant;
		});

		if ($otpQueued) {
			SendRegistrationOtp::dispatch($participant->phone_encrypted, $this->protectedValue->encrypt($otp))->onQueue('otp');
		}

		return new RegistrationResult($participant, $otpQueued);
	}
}
