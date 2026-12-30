<?php

use App\Jobs\SendRegistrationOtp;
use App\Models\Cluster;
use App\Models\HousingEoi;
use App\Models\Location;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\User;
use App\Services\ProtectedValue;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
	$this->seed([RoleSeeder::class, TaxonomySeeder::class]);
});

function sivTestLocation(string $level = 'state', ?int $parentId = null, ?string $code = null): Location
{
	return Location::create([
		'level' => $level,
		'parent_id' => $parentId,
		'code' => $code ?? strtoupper(bin2hex(random_bytes(6))),
		'name' => ucfirst($level).' '.bin2hex(random_bytes(3)),
		'is_active' => true,
	]);
}

function sivTestUser(string $role = 'admin', ?Participant $participant = null, array $scopes = []): User
{
	$user = User::create([
		'name' => 'Test '.ucfirst($role),
		'email' => strtolower($role).'-'.bin2hex(random_bytes(5)).'@example.test',
		'password' => 'Test-passphrase-2026!',
		'role' => $role,
		'participant_id' => $participant?->id,
	]);
	$user->syncRoles([$role]);
	$user->locationScopes()->sync($scopes);

	return $user;
}

function sivTestParticipant(?Location $location = null, string $status = 'active'): Participant
{
	$protected = app(ProtectedValue::class);
	$phone = '+23480'.random_int(10000000, 99999999);

	return Participant::create([
		'id' => (string) Illuminate\Support\Str::uuid(),
		'full_name' => 'Test Participant',
		'phone_encrypted' => $protected->encrypt($phone),
		'phone_hash' => $protected->blindIndex($phone),
		'location_id' => $location?->id,
		'status' => $status,
		'verification_status' => 'phone_verified',
		'phone_verified_at' => now(),
	]);
}

function sivQueuedOtpCode(ProtectedValue $protected): string
{
	$code = null;
	Queue::assertPushed(SendRegistrationOtp::class, function (SendRegistrationOtp $job) use ($protected, &$code): bool {
		$property = new ReflectionProperty($job, 'encryptedCode');
		$code = $protected->decrypt($property->getValue($job));

		return true;
	});

	return $code;
}

test('health readiness geography and taxonomy endpoints work against live dependencies', function () {
	$this->getJson('/api/v1/health')
		->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.status', 'ok')
		->assertHeader('X-Request-ID');
	$this->getJson('/api/v1/ready')->assertOk()->assertJsonPath('data.database', 'ok')->assertJsonPath('data.redis', 'ok');

	$state = sivTestLocation('state');
	$lga = sivTestLocation('lga', $state->id);
	$this->getJson('/api/v1/geography?level=lga&parent_id='.$state->id)
		->assertOk()->assertJsonPath('data.0.id', $lga->id);
	$this->getJson('/api/v1/geography?per_page=101')->assertUnprocessable();
	$this->getJson('/api/v1/taxonomies?type=skill')->assertOk()->assertJsonPath('data.0.code', 'carpentry');
	$this->getJson('/api/v1/taxonomies')->assertUnprocessable();
});

test('registration validates input, persists protected profile data, resends and verifies OTP once', function () {
	Queue::fake();
	RateLimiter::clear('siv:registration-otp:'.app(ProtectedValue::class)->blindIndex('+2348012345678'));
	$state = sivTestLocation('state');
	$interest = DB::table('taxonomies')->where(['type' => 'interest', 'code' => 'agriculture'])->value('id');
	$skill = DB::table('taxonomies')->where(['type' => 'skill', 'code' => 'carpentry'])->value('id');
	$payload = [
		'full_name' => 'Private Participant',
		'phone' => '+2348012345678',
		'email' => 'participant@example.test',
		'location_id' => $state->id,
		'identification' => ['type' => 'nin', 'number' => 'TEST-NIN-123456'],
		'education_level' => 'Secondary',
		'occupation' => 'Carpenter',
		'employment_status' => 'self_employed',
		'community_needs' => ['Tools'],
		'interest_ids' => [$interest],
		'skill_ids' => [$skill],
		'consent' => ['accepted' => true, 'version' => 'test-v1'],
	];

	$response = $this->postJson('/api/v1/registrations', $payload)
		->assertStatus(202)->assertJsonPath('success', true)->assertJsonPath('data.status', 'pending_verification');
	$participantId = $response->json('data.registration_id');
	$participant = Participant::findOrFail($participantId);
	expect($participant->full_name)->toBe('Private Participant')
		->and($participant->phone_encrypted)->not->toBe($payload['phone'])
		->and(DB::table('participant_identities')->where('participant_id', $participantId)->value('document_number_encrypted'))->not->toBe($payload['identification']['number'])
		->and(ParticipantProfile::where('participant_id', $participantId)->firstOrFail()->occupation)->toBe('Carpenter')
		->and(DB::table('participant_consents')->where('participant_id', $participantId)->count())->toBe(1)
		->and(DB::table('participant_taxonomies')->where('participant_id', $participantId)->count())->toBe(2)
		->and(DB::table('audit_events')->where('event_type', 'registration.submitted')->where('subject_id', $participantId)->exists())->toBeTrue();
	Queue::assertPushed(SendRegistrationOtp::class);

	$this->postJson('/api/v1/registrations', $payload)->assertStatus(202)->assertJsonPath('data.registration_id', $participantId);
	$this->postJson('/api/v1/registrations/'.$participantId.'/resend-otp')->assertStatus(202);
	expect(DB::table('participants')->count())->toBe(1)
		->and(DB::table('registration_otps')->where('participant_id', $participantId)->count())->toBe(3);

	$protected = app(ProtectedValue::class);
	$code = sivQueuedOtpCode($protected);
	$wrongCode = $code === '000000' ? '000001' : '000000';
	$this->postJson('/api/v1/registrations/'.$participantId.'/verify-phone', ['code' => $wrongCode])
		->assertUnprocessable()->assertJsonPath('errors.code.0', 'Verification code is invalid or expired.');
	expect(DB::table('registration_otps')->where('participant_id', $participantId)->latest('id')->value('attempts'))->toBe(1);
	$verified = $this->postJson('/api/v1/registrations/'.$participantId.'/verify-phone', ['code' => $code])
		->assertOk()->assertJsonPath('data.status', 'pending_review');
	$sivId = $verified->json('data.siv_id');
	expect($sivId)->toMatch('/^[A-F0-9]{24}$/');
	$this->postJson('/api/v1/registrations/'.$participantId.'/verify-phone', ['code' => $code])->assertOk()->assertJsonPath('data.siv_id', $sivId);
	$this->getJson('/api/v1/siv-ids/'.$sivId)->assertOk()->assertJsonPath('data.verification_status', 'phone_verified');
	$this->getJson('/api/v1/siv-ids/not-an-id')->assertNotFound();
	$this->postJson('/api/v1/registrations/not-a-uuid/verify-phone', ['code' => '000000'])->assertNotFound();
	$this->postJson('/api/v1/registrations', [])->assertUnprocessable()->assertJsonPath('success', false);
});

test('registration rejects duplicate identity and validates taxonomy type', function () {
	Queue::fake();
	$location = sivTestLocation();
	$payload = [
		'full_name' => 'First', 'phone' => '+2348099999991', 'location_id' => $location->id,
		'identification' => ['type' => 'nin', 'number' => 'DUPLICATE-NIN-123'],
		'consent' => ['accepted' => true, 'version' => 'v1'],
	];
	$this->postJson('/api/v1/registrations', $payload)->assertStatus(202);
	$payload['phone'] = '+2348099999992';
	$this->postJson('/api/v1/registrations', $payload)->assertUnprocessable()->assertJsonValidationErrors('identification.number');
	$payload['phone'] = '+2348099999993';
	$payload['identification']['number'] = 'UNIQUE-NIN-123456';
	$payload['interest_ids'] = [(int) DB::table('taxonomies')->where(['type' => 'skill', 'code' => 'carpentry'])->value('id')];
	$this->postJson('/api/v1/registrations', $payload)->assertUnprocessable();
});

test('participant access is role and location scoped and review requires identity acknowledgement', function () {
	$stateA = sivTestLocation('state');
	$stateB = sivTestLocation('state');
	$participant = sivTestParticipant($stateA, 'pending_review');
	$participant->siv_id = 'ABCDEF0123456789ABCDEF01';
	$participant->save();
	DB::table('participant_identities')->insert([
		'participant_id' => $participant->id, 'document_type' => 'nin',
		'document_number_encrypted' => app(ProtectedValue::class)->encrypt('IDENTITY-123456'),
		'document_number_hash' => app(ProtectedValue::class)->blindIndex('IDENTITY-123456'),
		'verification_status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
	]);
	$scoped = sivTestUser('state_coordinator', null, [$stateA->id]);
	$this->actingAs($scoped, 'sanctum');
	$this->getJson('/api/v1/participants')->assertOk()->assertJsonPath('data.0.id', $participant->id);
	$this->getJson('/api/v1/participants/'.$participant->id)->assertOk()->assertJsonPath('data.full_name', 'Test Participant');
	$this->getJson('/api/v1/participants/'.$participant->id.'/identity?reason=case%20review')->assertOk()->assertJsonPath('data.document_number', 'IDENTITY-123456');
	$this->getJson('/api/v1/participants/'.$participant->id.'/identity')->assertUnprocessable();
	$this->patchJson('/api/v1/participants/'.$participant->id.'/review', ['decision' => 'approved'])->assertUnprocessable();
	$this->patchJson('/api/v1/participants/'.$participant->id.'/review', ['decision' => 'approved', 'identity_reviewed' => true])
		->assertOk()->assertJsonPath('data.status', 'active');
	expect(DB::table('participant_identities')->where('participant_id', $participant->id)->value('verification_status'))->toBe('verified');
	expect(DB::table('audit_events')->where('event_type', 'participant.identity_read')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'participant.reviewed')->exists())->toBeTrue();

	$outside = sivTestParticipant($stateB);
	expect($scoped->can('view', $outside))->toBeFalse();
	$this->getJson('/api/v1/participants/'.$outside->id)->assertForbidden();
	$this->getJson('/api/v1/participants?location_id='.$stateB->id)->assertForbidden();
	$this->getJson('/api/v1/participants/'.$outside->id.'/identity?reason=case%20review')->assertForbidden();
	$this->patchJson('/api/v1/participants/'.$outside->id.'/review', ['decision' => 'rejected', 'reason' => 'Invalid document'])->assertForbidden();
	$this->actingAs(sivTestUser('state_coordinator'), 'sanctum');
	$this->getJson('/api/v1/participants')->assertForbidden();
});

test('geography administration and proposals enforce hierarchy and audit decisions', function () {
	$admin = sivTestUser();
	$this->actingAs($admin);
	$state = $this->postJson('/api/v1/geography', ['level' => 'state', 'code' => 'TS-1', 'name' => 'Test State'])
		->assertCreated()->json('data');
	$this->postJson('/api/v1/geography', ['level' => 'ward', 'code' => 'TS-W1', 'name' => 'Bad Parent', 'parent_id' => $state['id']])->assertUnprocessable();
	$this->postJson('/api/v1/geography', ['level' => 'lga', 'code' => 'TS-L1', 'name' => 'Test LGA', 'parent_id' => $state['id']])->assertCreated();

	$proposal = $this->postJson('/api/v1/geography/proposals', [
		'parent_id' => $state['id'], 'level' => 'lga', 'name' => 'Proposed LGA',
		'proposer_name' => 'Contact Name', 'proposer_contact' => 'contact@example.test',
	])->assertStatus(202)->json('data.proposal_id');
	$this->getJson('/api/v1/geography/proposals')->assertOk()->assertJsonMissingPath('data.0.proposer_contact');
	$this->getJson('/api/v1/geography/proposals/'.$proposal.'/contact')->assertUnprocessable();
	$this->getJson('/api/v1/geography/proposals/'.$proposal.'/contact?reason=review%20proposal')->assertOk()->assertJsonPath('data.proposer_contact', 'contact@example.test');
	$this->postJson('/api/v1/geography/proposals/'.$proposal.'/review', ['decision' => 'approved', 'code' => 'TS-PROP-1'])
		->assertOk()->assertJsonPath('data.status', 'approved');
	$locationId = DB::table('location_proposals')->where('id', $proposal)->value('location_id');
	expect(Location::findOrFail($locationId)->parent_id)->toBe($state['id']);
	$this->postJson('/api/v1/geography/proposals/'.$proposal.'/review', ['decision' => 'rejected', 'reason' => 'duplicate'])->assertNotFound();
	expect(DB::table('audit_events')->where('event_type', 'geography.proposal_approved')->exists())->toBeTrue();
});

test('admin account endpoints create scoped accounts and expose only safe account data', function () {
	$this->actingAs(sivTestUser(), 'sanctum');
	$state = sivTestLocation();
	$created = $this->postJson('/api/v1/users', [
		'name' => 'Coordinator', 'email' => 'coordinator@example.test', 'password' => 'Long-test-password-2026!',
		'role' => 'state_coordinator', 'location_ids' => [$state->id],
	])->assertCreated()->json('data');
	expect($created)->not->toHaveKey('password');
	$this->postJson('/api/v1/users', [
		'name' => 'No Scope', 'email' => 'noscope@example.test', 'password' => 'Long-test-password-2026!',
		'role' => 'analyst',
	])->assertUnprocessable();
	$this->getJson('/api/v1/users?role=state_coordinator')->assertOk()->assertJsonPath('data.0.id', $created['id']);
	$this->getJson('/api/v1/audit-events?event_type=user.created')->assertOk()->assertJsonPath('data.0.event_type', 'user.created');
	expect(DB::table('audit_events')->where('event_type', 'user.created')->exists())->toBeTrue();
});

test('investor and housing EOI public submission, protected contact access and follow-up work', function () {
	$location = sivTestLocation();
	$investorPayload = [
		'investor_type' => 'business', 'organization_name' => 'A'.str_repeat('B', 170),
		'contact_name' => 'Investor Contact', 'email' => 'investor@example.test', 'phone' => '+2348077777777',
		'sectors' => ['housing'], 'preferred_location_ids' => [$location->id], 'investment_type' => 'development',
		'location_preference' => 'either', 'consent' => ['accepted' => true],
	];
	$investor = $this->postJson('/api/v1/investors', $investorPayload)->assertCreated()->json('data');
	expect(DB::table('investors')->where('id', $investor['id'])->value('organization_name'))->not->toBe($investorPayload['organization_name']);
	$admin = sivTestUser();
	$this->actingAs($admin, 'sanctum');
	$this->getJson('/api/v1/investors')->assertOk()->assertJsonMissingPath('data.0.phone');
	$this->getJson('/api/v1/investors/'.$investor['id'].'/contact')->assertUnprocessable();
	$this->getJson('/api/v1/investors/'.$investor['id'].'/contact?reason=due%20diligence')->assertOk()->assertJsonPath('data.phone', $investorPayload['phone']);
	$this->patchJson('/api/v1/investors/'.$investor['id'].'/status', ['status' => 'contacted', 'follow_up_note' => 'Initial call'])
		->assertOk()->assertJsonPath('data.status', 'contacted');

	$housing = $this->postJson('/api/v1/housing-eois', [
		'location_id' => $location->id, 'housing_category' => 'two_bedroom', 'household_status' => 'family',
		'arrangement' => 'rent', 'household_size' => 4, 'consent' => ['accepted' => true],
	])->assertCreated()->json('data');
	$this->getJson('/api/v1/housing-eois?category=two_bedroom')->assertOk()->assertJsonPath('data.0.id', $housing['id']);
	$this->patchJson('/api/v1/housing-eois/'.$housing['id'].'/status', ['status' => 'reviewing'])->assertOk()->assertJsonPath('data.status', 'reviewing');
	expect(DB::table('audit_events')->where('event_type', 'investor.contact_read')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'investor.status_changed')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'housing_eoi.submitted')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'housing_eoi.status_changed')->exists())->toBeTrue();
});

test('cluster manager can manage resources and membership, participant can join and leave', function () {
	$location = sivTestLocation();
	$participant = sivTestParticipant($location);
	$manager = sivTestUser('cluster_manager');
	$this->actingAs(sivTestUser(), 'sanctum');
	$clusterResponse = $this->postJson('/api/v1/clusters', ['name' => 'Test Cluster', 'category' => 'agriculture', 'location_id' => $location->id, 'manager_user_id' => $manager->id])->assertCreated();
	$cluster = Cluster::findOrFail($clusterResponse->json('data.id'));

	$participantUser = sivTestUser('participant', $participant);
	$this->actingAs($participantUser, 'sanctum');
	$join = $this->postJson('/api/v1/clusters/'.$cluster->id.'/join')->assertStatus(202)->json('data');
	$this->postJson('/api/v1/clusters/'.$cluster->id.'/join')->assertOk()->assertJsonPath('data.status', 'pending');
	$this->getJson('/api/v1/clusters')->assertOk()->assertJsonPath('data.0.id', $cluster->id);
	$this->getJson('/api/v1/clusters/'.$cluster->id.'/needs-resources')->assertOk();
	$this->getJson('/api/v1/clusters/'.$cluster->id.'/memberships')->assertForbidden();

	$this->actingAs($manager, 'sanctum');
	$this->postJson('/api/v1/clusters/'.$cluster->id.'/needs-resources', ['kind' => 'need', 'title' => 'Seeds'])->assertCreated();
	$this->getJson('/api/v1/clusters/'.$cluster->id.'/memberships?status=pending')->assertOk()->assertJsonPath('data.0.id', $join['membership_id']);
	$this->patchJson('/api/v1/clusters/'.$cluster->id.'/memberships/'.$join['membership_id'], ['decision' => 'approved'])
		->assertOk()->assertJsonPath('data.status', 'approved');
	$this->actingAs($participantUser, 'sanctum');
	$this->deleteJson('/api/v1/clusters/'.$cluster->id.'/membership')->assertOk()->assertJsonPath('data.status', 'left');
	$this->postJson('/api/v1/clusters/'.$cluster->id.'/join')->assertStatus(202);
	expect(DB::table('audit_events')->where('event_type', 'cluster.created')->exists())->toBeTrue();
	expect(DB::table('audit_events')->where('event_type', 'cluster_membership.approved')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'cluster_membership.left')->exists())->toBeTrue();
});

test('dashboard aggregates data within assigned geography and denies empty scope', function () {
	$location = sivTestLocation();
	$outside = sivTestLocation();
	$participant = sivTestParticipant($location);
	$other = sivTestParticipant($outside);
	$interestId = DB::table('taxonomies')->where(['type' => 'interest', 'code' => 'agriculture'])->value('id');
	$skillId = DB::table('taxonomies')->where(['type' => 'skill', 'code' => 'carpentry'])->value('id');
	DB::table('participant_taxonomies')->insert([
		['participant_id' => $participant->id, 'taxonomy_id' => $interestId, 'created_at' => now(), 'updated_at' => now()],
		['participant_id' => $participant->id, 'taxonomy_id' => $skillId, 'created_at' => now(), 'updated_at' => now()],
	]);
	DB::table('participant_taxonomies')->insert(['participant_id' => $other->id, 'taxonomy_id' => $interestId, 'created_at' => now(), 'updated_at' => now()]);
	HousingEoi::create(['id' => (string) Illuminate\Support\Str::uuid(), 'location_id' => $location->id, 'housing_category' => 'two_bedroom', 'household_status' => 'family', 'arrangement' => 'rent', 'consent_given' => true, 'consented_at' => now()]);
	$user = sivTestUser('state_coordinator', null, [$location->id]);
	$this->actingAs($user, 'sanctum');
	$this->getJson('/api/v1/dashboard')->assertOk()
		->assertJsonPath('data.registrations.total', 1)
		->assertJsonPath('data.interests.0.code', 'agriculture')
		->assertJsonPath('data.skills.0.code', 'carpentry')
		->assertJsonPath('data.scope', 'assigned_locations');
	$this->actingAs(sivTestUser('analyst'), 'sanctum');
	$this->getJson('/api/v1/dashboard')->assertForbidden();
});

test('sanctum login session, user identity, logout and password reset endpoints work', function () {
	Notification::fake();
	$user = sivTestUser('admin');
	$login = $this->withHeaders(['Origin' => 'http://localhost:5173'])
		->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Test-passphrase-2026!'])
		->assertOk()->assertJsonPath('data.id', $user->id);
	$this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $user->email);
	$this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertOk();
	Notification::assertSentTo($user, App\Notifications\ResetPasswordNotification::class);
	$token = Illuminate\Support\Facades\Password::createToken($user);
	$this->postJson('/api/v1/auth/password/reset', [
		'email' => $user->email, 'token' => $token, 'password' => 'New-Test-password-2026!', 'password_confirmation' => 'New-Test-password-2026!',
	])->assertOk();
	expect(Hash::check('New-Test-password-2026!', $user->fresh()->password))->toBeTrue();
	$this->postJson('/api/v1/auth/logout')->assertOk();
	Auth::forgetGuards();
	$this->getJson('/api/v1/auth/me')->assertUnauthorized();
	$this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertUnprocessable();
});

test('role middleware, unauthenticated access, malformed inputs and append-only audit controls are enforced', function () {
	$this->getJson('/api/v1/participants')->assertUnauthorized();
	$this->getJson('/api/v1/users')->assertUnauthorized();
	$this->getJson('/api/v1/investors')->assertUnauthorized();
	$participant = sivTestParticipant();
	$this->actingAs(sivTestUser('participant', $participant), 'sanctum');
	$this->getJson('/api/v1/users')->assertForbidden();
	$this->postJson('/api/v1/clusters', [])->assertForbidden();
	$this->postJson('/api/v1/registrations', [])->assertUnprocessable();
	$this->postJson('/api/v1/investors', [])->assertUnprocessable();
	$this->postJson('/api/v1/housing-eois', [])->assertUnprocessable();
	$this->getJson('/api/v1/ready')->assertOk();
	$this->assertDatabaseHas('participants', ['id' => $participant->id]);
	DB::table('audit_events')->insert(['event_type' => 'test.append_only', 'metadata' => '{}', 'created_at' => now()]);
	expect(fn () => DB::table('audit_events')->where('event_type', 'test.append_only')->update(['event_type' => 'tampered']))
		->toThrow(\Illuminate\Database\QueryException::class);
});
