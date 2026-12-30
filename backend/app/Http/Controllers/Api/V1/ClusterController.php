<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Cluster;
use App\Models\ClusterMembership;
use App\Services\LocationScope;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClusterController
{
	public function index(Request $request)
	{
		$data = $request->validate(['per_page' => ['nullable', 'integer', 'between:1,100']]);
		$clusters = Cluster::query()->where('status', 'active')->with('location:id,name,level')->orderBy('name')->paginate($data['per_page'] ?? 25);
		return ApiResponse::success($request, $clusters->items(), 'Productive clusters.')
			->withHeaders(['X-Total-Count' => (string) $clusters->total(), 'X-Current-Page' => (string) $clusters->currentPage()]);
	}

	public function store(Request $request, LocationScope $locationScope)
	{
		$user = $request->user();
		abort_unless($user->role === 'admin' || $user->hasAnyRole('admin'), 403);
		$data = $request->validate(['name' => ['required', 'string', 'max:160'], 'category' => ['required', 'string', 'max:80'], 'location_id' => ['required', 'integer', 'exists:locations,id'], 'description' => ['nullable', 'string', 'max:5000'], 'manager_user_id' => ['nullable', 'integer', 'exists:users,id']]);
		$cluster = DB::transaction(function () use ($data, $user, $request) {
			$cluster = Cluster::create($data + ['status' => 'active']);
			DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster.created', 'subject_type' => 'cluster', 'subject_id' => (string) $cluster->id, 'metadata' => json_encode(['location_id' => $cluster->location_id]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $cluster;
		});
		return ApiResponse::success($request, $cluster->load('location:id,name,level'), 'Productive cluster created.', 201);
	}

	public function resources(Request $request, Cluster $cluster)
	{
		abort_unless($cluster->status === 'active', 404);
		$items = DB::table('cluster_needs_resources')->where('cluster_id', $cluster->id)->where('status', 'open')->orderByDesc('id')->paginate(50);
		return ApiResponse::success($request, $items->items(), 'Cluster needs and resources.')
			->withHeaders(['X-Total-Count' => (string) $items->total(), 'X-Current-Page' => (string) $items->currentPage()]);
	}

	public function storeResource(Request $request, Cluster $cluster, LocationScope $locationScope)
	{
		$user = $request->user();
		$scopeIds = $locationScope->forUser($user);
		$inScope = in_array($user->role, ['state_coordinator', 'lga_coordinator'], true) && in_array($cluster->location_id, $scopeIds ?? [], true);
		abort_unless($user->role === 'admin' || $cluster->manager_user_id === $user->id || $inScope, 403);
		$data = $request->validate(['kind' => ['required', 'in:need,resource'], 'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000']]);
		$id = DB::transaction(function () use ($data, $cluster, $user, $request) {
			$id = DB::table('cluster_needs_resources')->insertGetId($data + ['cluster_id' => $cluster->id, 'status' => 'open', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
			DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster.'.$data['kind'].'_created', 'subject_type' => 'cluster_need_resource', 'subject_id' => (string) $id, 'metadata' => json_encode(['cluster_id' => $cluster->id]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $id;
		});
		return ApiResponse::success($request, ['id' => $id, 'cluster_id' => $cluster->id, 'kind' => $data['kind']], 'Cluster item recorded.', 201);
	}

	public function updateResource(Request $request, Cluster $cluster, int $resource, LocationScope $locationScope)
	{
		$user = $request->user();
		$scopeIds = $locationScope->forUser($user);
		$inScope = in_array($user->role, ['state_coordinator', 'lga_coordinator'], true) && in_array($cluster->location_id, $scopeIds ?? [], true);
		abort_unless($user->role === 'admin' || $cluster->manager_user_id === $user->id || $inScope, 403);
		$data = $request->validate(['kind' => ['sometimes', 'required', 'in:need,resource'], 'title' => ['sometimes', 'required', 'string', 'max:160'], 'description' => ['sometimes', 'nullable', 'string', 'max:5000'], 'status' => ['sometimes', 'required', 'in:open,closed']]);
		$updated = DB::table('cluster_needs_resources')->where('id', $resource)->where('cluster_id', $cluster->id)->update($data + ['updated_at' => now()]);
		abort_unless($updated, 404, 'Open cluster item not found.');
		DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster.item_updated', 'subject_type' => 'cluster_need_resource', 'subject_id' => (string) $resource, 'metadata' => json_encode(['cluster_id' => $cluster->id, 'fields' => array_keys($data)]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);

		return ApiResponse::success($request, DB::table('cluster_needs_resources')->where('id', $resource)->first(), 'Cluster item updated.');
	}

	public function deleteResource(Request $request, Cluster $cluster, int $resource, LocationScope $locationScope)
	{
		$user = $request->user();
		$scopeIds = $locationScope->forUser($user);
		$inScope = in_array($user->role, ['state_coordinator', 'lga_coordinator'], true) && in_array($cluster->location_id, $scopeIds ?? [], true);
		abort_unless($user->role === 'admin' || $cluster->manager_user_id === $user->id || $inScope, 403);
		$updated = DB::table('cluster_needs_resources')->where('id', $resource)->where('cluster_id', $cluster->id)->where('status', 'open')->update(['status' => 'closed', 'updated_at' => now()]);
		abort_unless($updated, 404, 'Open cluster item not found.');
		DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster.item_closed', 'subject_type' => 'cluster_need_resource', 'subject_id' => (string) $resource, 'metadata' => json_encode(['cluster_id' => $cluster->id]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);

		return ApiResponse::success($request, ['id' => $resource, 'status' => 'closed'], 'Cluster item closed.');
	}

	public function memberships(Request $request, Cluster $cluster, LocationScope $locationScope)
	{
		$user = $request->user();
		$inScope = in_array($user->role, ['state_coordinator', 'lga_coordinator'], true)
			&& in_array($cluster->location_id, $locationScope->forUser($user) ?? [], true);
		abort_unless($user->role === 'admin' || $cluster->manager_user_id === $user->id || $inScope, 403);
		$data = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,left'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$memberships = ClusterMembership::query()->where('cluster_id', $cluster->id)
			->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
			->with('participant:id,full_name,siv_id')->orderByDesc('requested_at')
			->paginate($data['per_page'] ?? 25);
		return ApiResponse::success($request, $memberships->items(), 'Cluster memberships.')
			->withHeaders(['X-Total-Count' => (string) $memberships->total(), 'X-Current-Page' => (string) $memberships->currentPage()]);
	}

	public function join(Request $request, Cluster $cluster)
	{
		$user = $request->user();
		abort_unless($user->participant_id, 403, 'A verified participant account is required.');
		abort_unless($cluster->status === 'active', 404);
		$changed = false;
		$membership = DB::transaction(function () use ($cluster, $user, $request, &$changed) {
			$membership = ClusterMembership::firstOrCreate(
				['participant_id' => $user->participant_id, 'cluster_id' => $cluster->id],
				['status' => 'pending', 'requested_at' => now()]
			);
			$changed = $membership->wasRecentlyCreated;
			if (! $changed && in_array($membership->status, ['left', 'rejected'], true)) {
				$membership->update(['status' => 'pending', 'reviewed_by' => null, 'review_reason' => null, 'requested_at' => now(), 'reviewed_at' => null]);
				$changed = true;
			}
			if ($changed) {
				DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster_membership.requested', 'subject_type' => 'cluster_membership', 'subject_id' => (string) $membership->id, 'metadata' => json_encode(['cluster_id' => $cluster->id]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			}
			return $membership;
		});
		return ApiResponse::success($request, ['membership_id' => $membership->id, 'status' => $membership->status], 'Membership request recorded.', $changed ? 202 : 200);
	}

	public function leave(Request $request, Cluster $cluster)
	{
		$membership = ClusterMembership::where('participant_id', $request->user()->participant_id)->where('cluster_id', $cluster->id)->firstOrFail();
		DB::transaction(function () use ($membership, $request) {
			if ($membership->status !== 'left') {
				$membership->update(['status' => 'left']);
				DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'cluster_membership.left', 'subject_type' => 'cluster_membership', 'subject_id' => (string) $membership->id, 'metadata' => '{}', 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			}
		});
		return ApiResponse::success($request, ['membership_id' => $membership->id, 'status' => 'left'], 'Membership ended.');
	}

	public function review(Request $request, Cluster $cluster, ClusterMembership $membership, LocationScope $locationScope)
	{
		abort_unless($membership->cluster_id === $cluster->id, 404);
		$user = $request->user();
		$inScope = in_array($user->role, ['state_coordinator', 'lga_coordinator'], true)
			&& in_array($cluster->location_id, $locationScope->forUser($user) ?? [], true);
		abort_unless($user->role === 'admin' || $cluster->manager_user_id === $user->id || $inScope, 403);
		$data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000']]);
		$reviewed = DB::transaction(function () use ($membership, $data, $user, $request) {
			$locked = ClusterMembership::whereKey($membership->id)->lockForUpdate()->firstOrFail();
			abort_unless($locked->status === 'pending', 409, 'Only pending requests can be reviewed.');
			$locked->update(['status' => $data['decision'], 'reviewed_by' => $user->id, 'review_reason' => $data['reason'] ?? null, 'reviewed_at' => now()]);
			DB::table('audit_events')->insert(['actor_user_id' => $user->id, 'event_type' => 'cluster_membership.'. $data['decision'], 'subject_type' => 'cluster_membership', 'subject_id' => (string) $locked->id, 'metadata' => json_encode(['decision' => $data['decision']]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $locked;
		});
		return ApiResponse::success($request, ['membership_id' => $reviewed->id, 'status' => $reviewed->status], 'Membership decision recorded.');
	}
}
