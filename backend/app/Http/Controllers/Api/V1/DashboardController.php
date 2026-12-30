<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\HousingEoi;
use App\Models\Participant;
use App\Services\LocationScope;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController
{
	public function index(Request $request, LocationScope $locationScope)
	{
		$data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
		$user = $request->user();
		$scopeIds = $locationScope->forUser($user);
		abort_if($user->role !== 'admin' && $scopeIds === [], 403, 'No geographic reporting scope is assigned.');

		$participants = Participant::query()->when($scopeIds !== null, fn ($query) => $query->whereIn('location_id', $scopeIds));
		if (isset($data['from'])) $participants->whereDate('created_at', '>=', $data['from']);
		if (isset($data['to'])) $participants->whereDate('created_at', '<=', $data['to']);
		$total = (clone $participants)->count();
		$byLocation = (clone $participants)->select('location_id')->selectRaw('count(*) as total')->groupBy('location_id')->with('location:id,name,level')->get();
		$housing = HousingEoi::query()->when($scopeIds !== null, fn ($query) => $query->whereIn('location_id', $scopeIds))
			->when(isset($data['from']), fn ($query) => $query->whereDate('created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($query) => $query->whereDate('created_at', '<=', $data['to']))
			->select('location_id', 'housing_category')->selectRaw('count(*) as total')->groupBy('location_id', 'housing_category')->get();
		$interestCounts = DB::table('participant_taxonomies')->join('taxonomies', 'taxonomies.id', '=', 'participant_taxonomies.taxonomy_id')->join('participants', 'participants.id', '=', 'participant_taxonomies.participant_id')->where('taxonomies.type', 'interest')
			->when($scopeIds !== null, fn ($query) => $query->whereIn('participants.location_id', $scopeIds))
			->when(isset($data['from']), fn ($query) => $query->whereDate('participants.created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($query) => $query->whereDate('participants.created_at', '<=', $data['to']))
			->select(['taxonomies.id', 'taxonomies.code', 'taxonomies.label'])->selectRaw('count(*) as total')->groupBy('taxonomies.id', 'taxonomies.code', 'taxonomies.label')->orderBy('taxonomies.label')->get();
		$skillCounts = DB::table('participant_taxonomies')->join('taxonomies', 'taxonomies.id', '=', 'participant_taxonomies.taxonomy_id')->join('participants', 'participants.id', '=', 'participant_taxonomies.participant_id')->where('taxonomies.type', 'skill')
			->when($scopeIds !== null, fn ($query) => $query->whereIn('participants.location_id', $scopeIds))
			->when(isset($data['from']), fn ($query) => $query->whereDate('participants.created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($query) => $query->whereDate('participants.created_at', '<=', $data['to']))
			->select(['taxonomies.id', 'taxonomies.code', 'taxonomies.label'])->selectRaw('count(*) as total')->groupBy('taxonomies.id', 'taxonomies.code', 'taxonomies.label')->orderBy('taxonomies.label')->get();
		$clusters = DB::table('clusters')->where('status', 'active')->when($scopeIds !== null, fn ($query) => $query->whereIn('location_id', $scopeIds))->count();
		$memberships = DB::table('cluster_memberships')->join('clusters', 'clusters.id', '=', 'cluster_memberships.cluster_id')->where('clusters.status', 'active')->when($scopeIds !== null, fn ($query) => $query->whereIn('clusters.location_id', $scopeIds))->select('cluster_memberships.status')->selectRaw('count(*) as total')->groupBy('cluster_memberships.status')->get();
		$investors = DB::table('investors')->when($scopeIds !== null, function ($query) use ($scopeIds) {
			$placeholders = implode(',', array_fill(0, count($scopeIds), '?'));
			$query->whereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements_text(investors.preferred_location_ids) AS loc(location_id) WHERE loc.location_id::bigint IN ($placeholders))", $scopeIds);
		})->when(isset($data['from']), fn ($query) => $query->whereDate('created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($query) => $query->whereDate('created_at', '<=', $data['to']))
			->select('status')->selectRaw('count(*) as total')->groupBy('status')->get();

		return ApiResponse::success($request, [
			'registrations' => ['total' => $total, 'by_location' => $byLocation],
			'interests' => $interestCounts,
			'skills' => $skillCounts,
			'housing_eois' => $housing,
			'clusters' => ['active_total' => $clusters, 'memberships' => $memberships],
			'investors' => $investors,
			'scope' => $user->role === 'admin' ? 'national' : 'assigned_locations',
		]);
	}
}
