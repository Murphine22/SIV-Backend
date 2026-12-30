<?php

use App\Models\Cluster;
use App\Models\HousingEoi;
use App\Models\Location;
use App\Models\Participant;
use App\Models\Taxonomy;
use App\Models\User;
use App\Services\ProtectedValue;
use Database\Seeders\PostmanTestUserSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
	$this->seed([RoleSeeder::class, TaxonomySeeder::class]);
});

function sivCrudUser(string $role = 'admin', array $scopeIds = []): User
{
	$user = User::create([
		'name' => 'CRUD '.ucfirst($role),
		'email' => strtolower($role).'-'.bin2hex(random_bytes(5)).'@example.test',
		'password' => 'Temporary-Test-Password-2026!',
		'role' => $role,
	]);
	$user->syncRoles([$role]);
	$user->locationScopes()->sync($scopeIds);

	return $user;
}

function sivCrudLocation(string $code, string $level = 'state', ?int $parentId = null): Location
{
	return Location::create(['code' => $code, 'level' => $level, 'parent_id' => $parentId, 'name' => ucfirst($level).' '.$code, 'is_active' => true]);
}

test('temporary Postman admin is local-only, can log in, and reaches the API', function () {
	$this->seed(PostmanTestUserSeeder::class);
	$user = User::where('email', PostmanTestUserSeeder::EMAIL)->firstOrFail();
	expect(Hash::check(PostmanTestUserSeeder::PASSWORD, $user->password))->toBeTrue()
		->and($user->role)->toBe('admin');

	$this->withHeaders(['Origin' => 'http://localhost:5173'])
		->postJson('/api/v1/auth/login', ['email' => PostmanTestUserSeeder::EMAIL, 'password' => PostmanTestUserSeeder::PASSWORD])
		->assertOk()->assertJsonPath('data.email', PostmanTestUserSeeder::EMAIL);
	$this->getJson('/api/v1/users')->assertOk();
});

test('administrator can create read update and deactivate geography and taxonomy records', function () {
	$admin = sivCrudUser();
	$this->actingAs($admin, 'sanctum');
	$state = $this->postJson('/api/v1/geography', ['level' => 'state', 'code' => 'CRUD-STATE', 'name' => 'CRUD State'])->assertCreated()->json('data');
	$this->getJson('/api/v1/geography/'.$state['id'])->assertOk()->assertJsonPath('data.code', 'CRUD-STATE');
	$this->patchJson('/api/v1/geography/'.$state['id'], ['name' => 'Updated CRUD State'])->assertOk()->assertJsonPath('data.name', 'Updated CRUD State');
	$this->deleteJson('/api/v1/geography/'.$state['id'])->assertOk()->assertJsonPath('data.is_active', false);
	$this->deleteJson('/api/v1/geography/'.$state['id'])->assertOk();

	$taxonomy = $this->postJson('/api/v1/admin/taxonomies', ['type' => 'skill', 'code' => 'postman-skill', 'label' => 'Postman Skill'])
		->assertCreated()->json('data');
	$this->patchJson('/api/v1/admin/taxonomies/'.$taxonomy['id'], ['label' => 'Updated Postman Skill'])
		->assertOk()->assertJsonPath('data.label', 'Updated Postman Skill');
	$this->patchJson('/api/v1/admin/taxonomies/'.$taxonomy['id'], ['code' => 'carpentry'])->assertUnprocessable();
	$this->deleteJson('/api/v1/admin/taxonomies/'.$taxonomy['id'])->assertOk()->assertJsonPath('data.is_active', false);
	$this->getJson('/api/v1/taxonomies?type=skill')->assertOk()->assertJsonMissing(['code' => 'postman-skill']);

	expect(DB::table('audit_events')->where('event_type', 'geography.updated')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'taxonomy.deactivated')->exists())->toBeTrue();
});

test('administrator manages scoped user CRUD without deleting the last admin', function () {
	$admin = sivCrudUser();
	$location = sivCrudLocation('USER-SCOPE');
	$this->actingAs($admin, 'sanctum');
	$created = $this->postJson('/api/v1/users', [
		'name' => 'CRUD Coordinator', 'email' => 'crud-coordinator@example.test', 'password' => 'Temporary-Test-Password-2026!',
		'role' => 'state_coordinator', 'location_ids' => [$location->id],
	])->assertCreated()->json('data');
	$this->getJson('/api/v1/users/'.$created['id'])->assertOk()->assertJsonPath('data.email', 'crud-coordinator@example.test');
	$this->patchJson('/api/v1/users/'.$created['id'], ['name' => 'Updated Coordinator'])->assertOk()->assertJsonPath('data.name', 'Updated Coordinator');
	$this->deleteJson('/api/v1/users/'.$created['id'])->assertOk()->assertJsonPath('data.deleted', true);
	$this->deleteJson('/api/v1/users/'.$admin->id)->assertStatus(409);
	$this->patchJson('/api/v1/users/'.$admin->id, ['role' => 'analyst'])->assertStatus(409);
});

test('participant and cluster update/delete endpoints preserve protected data and audit mutations', function () {
	$location = sivCrudLocation('PROFILE-SCOPE');
	$admin = sivCrudUser();
	$protected = app(ProtectedValue::class);
	$phone = '+23480'.random_int(10000000, 99999999);
	$participant = Participant::create([
		'id' => (string) Illuminate\Support\Str::uuid(), 'full_name' => 'Existing Name',
		'phone_encrypted' => $protected->encrypt($phone), 'phone_hash' => $protected->blindIndex($phone),
		'location_id' => $location->id, 'status' => 'active', 'verification_status' => 'phone_verified', 'phone_verified_at' => now(),
	]);
	DB::table('participant_profiles')->insert(['participant_id' => $participant->id, 'occupation' => $protected->encrypt('Old occupation'), 'community_needs' => '[]', 'created_at' => now(), 'updated_at' => now()]);
	$this->actingAs($admin, 'sanctum');
	$this->patchJson('/api/v1/participants/'.$participant->id, [
		'full_name' => 'Updated Name', 'occupation' => 'New occupation', 'community_needs' => ['Tools'],
		'interest_ids' => [DB::table('taxonomies')->where(['type' => 'interest', 'code' => 'agriculture'])->value('id')],
	])->assertOk()->assertJsonPath('data.id', $participant->id);
	expect($protected->decrypt($participant->fresh()->getRawOriginal('full_name')))->toBe('Updated Name')
		->and($protected->decrypt(DB::table('participant_profiles')->where('participant_id', $participant->id)->value('occupation')))->toBe('New occupation');
	$this->deleteJson('/api/v1/participants/'.$participant->id)->assertOk()->assertJsonPath('data.status', 'withdrawn');
	$this->getJson('/api/v1/participants?status=withdrawn')->assertOk()->assertJsonFragment(['id' => $participant->id]);

	$clusterResponse = $this->postJson('/api/v1/clusters', ['name' => 'CRUD Cluster', 'category' => 'agriculture', 'location_id' => $location->id])->assertCreated();
	$clusterId = $clusterResponse->json('data.id');
	$this->patchJson('/api/v1/clusters/'.$clusterId, ['name' => 'Updated CRUD Cluster'])->assertOk()->assertJsonPath('data.name', 'Updated CRUD Cluster');
	$this->deleteJson('/api/v1/clusters/'.$clusterId)->assertOk()->assertJsonPath('data.status', 'inactive');

	expect(DB::table('audit_events')->where('event_type', 'participant.profile_updated')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'participant.withdrawn')->exists())->toBeTrue()
		->and(DB::table('audit_events')->where('event_type', 'cluster.deactivated')->exists())->toBeTrue();
});

test('admin can read and close investor and housing submissions', function () {
	$location = sivCrudLocation('EOI-LOCATION');
	$investor = $this->postJson('/api/v1/investors', [
		'investor_type' => 'business', 'organization_name' => 'Postman Organization', 'contact_name' => 'Postman Contact',
		'email' => 'eoi-postman@example.test', 'phone' => '+2348077771234', 'sectors' => ['housing'],
		'preferred_location_ids' => [$location->id], 'investment_type' => 'development', 'location_preference' => 'either', 'consent' => ['accepted' => true],
	])->assertCreated()->json('data');
	$housing = $this->postJson('/api/v1/housing-eois', [
		'location_id' => $location->id, 'housing_category' => 'two_bedroom', 'household_status' => 'family',
		'arrangement' => 'rent', 'household_size' => 3, 'consent' => ['accepted' => true],
	])->assertCreated()->json('data');
	$this->actingAs(sivCrudUser(), 'sanctum');
	$this->getJson('/api/v1/investors/'.$investor['id'])->assertOk()->assertJsonMissingPath('data.phone');
	$this->deleteJson('/api/v1/investors/'.$investor['id'])->assertOk()->assertJsonPath('data.status', 'closed');
	$this->getJson('/api/v1/housing-eois/'.$housing['id'])->assertOk()->assertJsonPath('data.status', 'submitted');
	$this->deleteJson('/api/v1/housing-eois/'.$housing['id'])->assertOk()->assertJsonPath('data.status', 'closed');
});
