<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\LocationScope;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HousingAdminController
{
	public function index(Request $request, LocationScope $locationScope)
	{
		$data = $request->validate(['location_id' => ['nullable', 'integer', 'exists:locations,id'], 'category' => ['nullable', 'in:studio,one_bedroom,two_bedroom,three_bedroom,student_accommodation'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$user = $request->user();
		$scope = $locationScope->forUser($user);
		abort_if($user->role !== 'admin' && $scope === [], 403, 'No reporting scope is assigned.');
		if (isset($data['location_id']) && $scope !== null) abort_unless(in_array((int) $data['location_id'], $scope, true), 403);
		$items = DB::table('housing_eois')->select(['id', 'location_id', 'housing_category', 'household_status', 'arrangement', 'household_size', 'status', 'created_at'])
			->when($scope !== null, fn ($query) => $query->whereIn('location_id', $scope))
			->when(isset($data['location_id']), fn ($query) => $query->where('location_id', $data['location_id']))
			->when(isset($data['category']), fn ($query) => $query->where('housing_category', $data['category']))
			->orderByDesc('created_at')->paginate($data['per_page'] ?? 25);
		return ApiResponse::success($request, $items->items(), 'Housing expressions of interest.')
			->withHeaders(['X-Total-Count' => (string) $items->total(), 'X-Current-Page' => (string) $items->currentPage()]);
	}

	public function updateStatus(Request $request, string $eoi)
	{
		$data = $request->validate(['status' => ['required', 'in:reviewing,contacted,closed']]);
		DB::transaction(function () use ($request, $eoi, $data) {
			$updated = DB::table('housing_eois')->where('id', $eoi)->whereIn('status', ['submitted', 'reviewing', 'contacted'])->update(['status' => $data['status'], 'updated_at' => now()]);
			abort_unless($updated, 404, 'Housing EOI not found or already closed.');
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'housing_eoi.status_changed', 'subject_type' => 'housing_eoi', 'subject_id' => $eoi, 'metadata' => json_encode(['status' => $data['status']]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		});
		return ApiResponse::success($request, ['id' => $eoi, 'status' => $data['status']], 'Housing EOI status updated.');
	}
}
