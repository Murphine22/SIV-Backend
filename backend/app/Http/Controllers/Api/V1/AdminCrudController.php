<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Cluster;
use App\Models\Location;
use App\Models\Participant;
use App\Models\Taxonomy;
use App\Models\User;
use App\Services\LocationScope;
use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminCrudController
{
	public function showLocation(Request $request, Location $location)
	{
		return ApiResponse::success($request, $location->load('parent:id,name,level')->loadCount('children'), 'Geography location.');
	}

	public function updateLocation(Request $request, Location $location)
	{
		$data = $request->validate([
			'level' => ['sometimes', 'required', Rule::in(['state', 'lga', 'ward', 'community'])],
			'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('locations', 'code')->ignore($location->id)],
			'name' => ['sometimes', 'required', 'string', 'max:160'],
			'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
			'is_active' => ['sometimes', 'required', 'boolean'],
		]);
		$level = $data['level'] ?? $location->level;
		$parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $location->parent_id;
		$this->validateLocationParent($level, $parentId, $location->id);
		if (isset($data['level']) && $data['level'] !== $location->level) {
			abort_if($location->children()->exists(), 409, 'A location with children cannot change geography level.');
		}
		DB::transaction(function () use ($request, $location, $data) {
			$location->update($data);
			$this->audit($request, 'geography.updated', 'location', $location->id, array_intersect_key($data, array_flip(['level', 'code', 'name', 'parent_id', 'is_active'])));
		});

		return ApiResponse::success($request, $location->fresh()->load('parent:id,name,level'), 'Geography location updated.');
	}

	public function deleteLocation(Request $request, Location $location)
	{
		abort_if($location->children()->where('is_active', true)->exists(), 409, 'Deactivate active child locations before deactivating this location.');
		DB::transaction(function () use ($request, $location) {
			$location->update(['is_active' => false]);
			$this->audit($request, 'geography.deactivated', 'location', $location->id);
		});

		return ApiResponse::success($request, ['id' => $location->id, 'is_active' => false], 'Geography location deactivated.');
	}

	public function updateParticipant(Request $request, Participant $participant, LocationScope $locationScope, ProtectedValue $protectedValue)
	{
		$this->authorizeParticipant($request->user(), $participant, $locationScope);
		abort_unless(in_array($participant->status, ['pending_review', 'active'], true), 409, 'Only verified participant profiles can be edited.');
		$data = $request->validate([
			'full_name' => ['sometimes', 'required', 'string', 'max:160'],
			'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
			'education_level' => ['sometimes', 'nullable', 'string', 'max:120'],
			'occupation' => ['sometimes', 'nullable', 'string', 'max:120'],
			'employment_status' => ['sometimes', 'nullable', 'string', 'max:80'],
			'community_needs' => ['sometimes', 'array', 'max:20'],
			'community_needs.*' => ['string', 'max:160'],
			'interest_ids' => ['sometimes', 'array', 'max:20'],
			'interest_ids.*' => ['integer', 'distinct', Rule::exists('taxonomies', 'id')->where('type', 'interest')->where('is_active', true)],
			'skill_ids' => ['sometimes', 'array', 'max:50'],
			'skill_ids.*' => ['integer', 'distinct', Rule::exists('taxonomies', 'id')->where('type', 'skill')->where('is_active', true)],
		]);
		if (array_key_exists('location_id', $data) && $data['location_id'] !== null) {
			$scope = $locationScope->forUser($request->user());
			abort_unless($scope === null || in_array((int) $data['location_id'], $scope, true), 403, 'Requested location is outside your assigned scope.');
		}
		DB::transaction(function () use ($request, $participant, $data, $protectedValue) {
			$participantChanges = array_intersect_key($data, array_flip(['location_id', 'full_name']));
			if ($participantChanges !== []) {
				$participant->forceFill($participantChanges)->save();
			}
			$profileFields = ['education_level', 'occupation', 'employment_status', 'community_needs'];
			$profileChanges = array_intersect_key($data, array_flip($profileFields));
			foreach (['education_level', 'occupation', 'employment_status'] as $field) {
				if (array_key_exists($field, $profileChanges)) {
					$profileChanges[$field] = $profileChanges[$field] === null ? null : $protectedValue->encrypt($profileChanges[$field]);
				}
			}
			if (array_key_exists('community_needs', $profileChanges)) {
				$profileChanges['community_needs'] = json_encode($profileChanges['community_needs']);
			}
			if ($profileChanges !== []) {
				DB::table('participant_profiles')->updateOrInsert(['participant_id' => $participant->id], $profileChanges + ['updated_at' => now(), 'created_at' => now()]);
			}
			foreach (['interest_ids' => 'interest', 'skill_ids' => 'skill'] as $field => $type) {
				if (array_key_exists($field, $data)) {
					DB::table('participant_taxonomies')->where('participant_id', $participant->id)->whereIn('taxonomy_id', function ($query) use ($type) {
						$query->select('id')->from('taxonomies')->where('type', $type);
					})->delete();
					foreach ($data[$field] as $taxonomyId) {
						DB::table('participant_taxonomies')->insert(['participant_id' => $participant->id, 'taxonomy_id' => $taxonomyId, 'created_at' => now(), 'updated_at' => now()]);
					}
				}
			}
			$this->audit($request, 'participant.profile_updated', 'participant', $participant->id, ['fields' => array_keys($data)]);
		});

		return ApiResponse::success($request, ['id' => $participant->id, 'status' => $participant->fresh()->status], 'Participant profile updated.');
	}

	public function deleteParticipant(Request $request, Participant $participant, LocationScope $locationScope)
	{
		$this->authorizeParticipant($request->user(), $participant, $locationScope);
		abort_if($participant->status === 'withdrawn', 409, 'Participant record has already been withdrawn.');
		DB::transaction(function () use ($request, $participant) {
			$participant->update(['status' => 'withdrawn']);
			$this->audit($request, 'participant.withdrawn', 'participant', $participant->id);
		});

		return ApiResponse::success($request, ['id' => $participant->id, 'status' => 'withdrawn'], 'Participant record withdrawn; protected data is retained for audit and retention policy.');
	}

	public function showUser(Request $request, User $user)
	{
		$user->load('locationScopes:id,name,level');
		$data = $user->only('id', 'name', 'email', 'role', 'participant_id');
		$data['location_scopes'] = $user->locationScopes->map->only('id', 'name', 'level')->values();

		return ApiResponse::success($request, $data, 'User account.');
	}

	public function updateUser(Request $request, User $user)
	{
		$data = $request->validate([
			'name' => ['sometimes', 'required', 'string', 'max:160'],
			'email' => ['sometimes', 'required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
			'password' => ['sometimes', 'required', 'string', 'min:16'],
			'role' => ['sometimes', 'required', Rule::in(['admin', 'state_coordinator', 'lga_coordinator', 'cluster_manager', 'analyst', 'participant'])],
			'participant_id' => ['sometimes', 'nullable', 'uuid', 'exists:participants,id'],
			'location_ids' => ['sometimes', 'array', 'max:100'],
			'location_ids.*' => ['integer', 'distinct', 'exists:locations,id'],
		]);
		$role = $data['role'] ?? $user->role;
		abort_if($user->role === 'admin' && $role !== 'admin' && User::where('role', 'admin')->count() <= 1, 409, 'The last administrator account cannot be demoted.');
		$locationIds = $data['location_ids'] ?? $user->locationScopes()->pluck('locations.id')->all();
		abort_unless($role === 'admin' || $locationIds !== [], 422, 'All non-admin users require assigned locations.');
		DB::transaction(function () use ($request, $user, $data, $role, $locationIds) {
			$user->fill(array_intersect_key($data, array_flip(['name', 'email', 'participant_id', 'password', 'role'])))->save();
			$user->syncRoles([$role]);
			$user->locationScopes()->sync($role === 'admin' ? [] : $locationIds);
			if (array_key_exists('password', $data)) {
				$user->tokens()->delete();
			}
			$this->audit($request, 'user.updated', 'user', $user->id, ['role' => $role]);
		});

		return ApiResponse::success($request, $user->fresh()->only('id', 'name', 'email', 'role', 'participant_id'), 'User updated.');
	}

	public function deleteUser(Request $request, User $user)
	{
		abort_unless($request->user()->id !== $user->id, 409, 'Administrators cannot delete their own account.');
		if ($user->role === 'admin') {
			abort_if(User::where('role', 'admin')->count() <= 1, 409, 'The last administrator account cannot be deleted.');
		}
		DB::transaction(function () use ($request, $user) {
			$this->audit($request, 'user.deleted', 'user', $user->id, ['role' => $user->role]);
			$user->tokens()->delete();
			$user->delete();
		});

		return ApiResponse::success($request, ['id' => $user->id, 'deleted' => true], 'User account deleted.');
	}

	public function storeTaxonomy(Request $request)
	{
		$data = $request->validate(['type' => ['required', Rule::in(['interest', 'skill'])], 'code' => ['required', 'string', 'max:80', Rule::unique('taxonomies', 'code')->where(fn ($query) => $query->where('type', $request->input('type')))], 'label' => ['required', 'string', 'max:160']]);
		$taxonomy = Taxonomy::create($data + ['is_active' => true]);
		$this->audit($request, 'taxonomy.created', 'taxonomy', $taxonomy->id, ['type' => $taxonomy->type]);

		return ApiResponse::success($request, $taxonomy, 'Taxonomy created.', 201);
	}

	public function updateTaxonomy(Request $request, Taxonomy $taxonomy)
	{
		$data = $request->validate(['type' => ['sometimes', 'required', Rule::in(['interest', 'skill'])], 'code' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('taxonomies', 'code')->where(fn ($query) => $query->where('type', $request->input('type', $taxonomy->type)))->ignore($taxonomy->id)], 'label' => ['sometimes', 'required', 'string', 'max:160'], 'is_active' => ['sometimes', 'required', 'boolean']]);
		$taxonomy->update($data);
		$this->audit($request, 'taxonomy.updated', 'taxonomy', $taxonomy->id, array_intersect_key($data, array_flip(['type', 'code', 'is_active'])));

		return ApiResponse::success($request, $taxonomy->fresh(), 'Taxonomy updated.');
	}

	public function deleteTaxonomy(Request $request, Taxonomy $taxonomy)
	{
		$taxonomy->update(['is_active' => false]);
		$this->audit($request, 'taxonomy.deactivated', 'taxonomy', $taxonomy->id);

		return ApiResponse::success($request, ['id' => $taxonomy->id, 'is_active' => false], 'Taxonomy deactivated.');
	}

	public function showInvestor(Request $request, string $investor)
	{
		$item = DB::table('investors')->select(['id', 'investor_type', 'sectors', 'preferred_location_ids', 'capacity_band', 'investment_type', 'location_preference', 'status', 'created_at'])->where('id', $investor)->first();
		abort_unless($item, 404, 'Investor expression of interest not found.');

		return ApiResponse::success($request, $item, 'Investor expression of interest.');
	}

	public function deleteInvestor(Request $request, string $investor)
	{
		DB::transaction(function () use ($request, $investor) {
			$updated = DB::table('investors')->where('id', $investor)->whereIn('status', ['new', 'contacted', 'qualified'])->update(['status' => 'closed', 'updated_at' => now()]);
			abort_unless($updated, 404, 'Open investor expression of interest not found.');
			$this->audit($request, 'investor.closed', 'investor', $investor);
		});

		return ApiResponse::success($request, ['id' => $investor, 'status' => 'closed'], 'Investor expression of interest closed.');
	}

	public function showHousingEoi(Request $request, string $eoi)
	{
		$item = DB::table('housing_eois')->select(['id', 'participant_id', 'location_id', 'housing_category', 'household_status', 'arrangement', 'household_size', 'status', 'created_at'])->where('id', $eoi)->first();
		abort_unless($item, 404, 'Housing expression of interest not found.');

		return ApiResponse::success($request, $item, 'Housing expression of interest.');
	}

	public function deleteHousingEoi(Request $request, string $eoi)
	{
		DB::transaction(function () use ($request, $eoi) {
			$updated = DB::table('housing_eois')->where('id', $eoi)->whereIn('status', ['submitted', 'reviewing', 'contacted'])->update(['status' => 'closed', 'updated_at' => now()]);
			abort_unless($updated, 404, 'Open housing expression of interest not found.');
			$this->audit($request, 'housing_eoi.closed', 'housing_eoi', $eoi);
		});

		return ApiResponse::success($request, ['id' => $eoi, 'status' => 'closed'], 'Housing expression of interest closed.');
	}

	public function updateCluster(Request $request, Cluster $cluster)
	{
		$data = $request->validate([
			'name' => ['sometimes', 'required', 'string', 'max:160'],
			'category' => ['sometimes', 'required', 'string', 'max:80'],
			'location_id' => ['sometimes', 'required', 'integer', 'exists:locations,id'],
			'manager_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
			'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
			'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
		]);
		$cluster->update($data);
		$this->audit($request, 'cluster.updated', 'cluster', $cluster->id, array_intersect_key($data, array_flip(['location_id', 'manager_user_id', 'status'])));

		return ApiResponse::success($request, $cluster->fresh()->load('location:id,name,level'), 'Productive cluster updated.');
	}

	public function deleteCluster(Request $request, Cluster $cluster)
	{
		$cluster->update(['status' => 'inactive']);
		$this->audit($request, 'cluster.deactivated', 'cluster', $cluster->id);

		return ApiResponse::success($request, ['id' => $cluster->id, 'status' => 'inactive'], 'Productive cluster deactivated.');
	}

	private function authorizeParticipant(User $user, Participant $participant, LocationScope $locationScope): void
	{
		abort_unless(in_array($user->role, ['admin', 'state_coordinator', 'lga_coordinator'], true), 403);
		$scope = $locationScope->forUser($user);
		abort_unless($scope === null || ($participant->location_id !== null && in_array((int) $participant->location_id, $scope, true)), 403, 'Participant is outside your assigned scope.');
	}

	private function validateLocationParent(string $level, ?int $parentId, int $locationId): void
	{
		$expectedParent = ['state' => null, 'lga' => 'state', 'ward' => 'lga', 'community' => 'ward'][$level];
		if ($expectedParent === null) {
			abort_unless($parentId === null, 422, 'State locations cannot have a parent.');
			return;
		}
		$parent = $parentId === null ? null : Location::find($parentId);
		abort_unless($parent && $parent->is_active && $parent->level === $expectedParent && $parent->id !== $locationId, 422, 'Parent location is invalid for this geography level.');
		$ancestorId = $parent->id;
		while ($ancestorId !== null) {
			abort_if($ancestorId === $locationId, 422, 'A location cannot be moved beneath its own descendant.');
			$ancestorId = Location::whereKey($ancestorId)->value('parent_id');
		}
	}

	private function audit(Request $request, string $event, string $subjectType, int|string $subjectId, array $metadata = []): void
	{
		DB::table('audit_events')->insert([
			'actor_user_id' => $request->user()?->id,
			'event_type' => $event,
			'subject_type' => $subjectType,
			'subject_id' => (string) $subjectId,
			'metadata' => json_encode($metadata),
			'request_id' => $request->attributes->get('request_id'),
			'created_at' => now(),
		]);
	}
}
