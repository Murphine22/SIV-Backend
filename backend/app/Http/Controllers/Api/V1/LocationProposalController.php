<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationProposalController
{
	public function store(Request $request, ProtectedValue $protectedValue)
	{
		$data = $request->validate([
			'parent_id' => ['required', 'integer', 'exists:locations,id'],
			'level' => ['required', 'in:lga,ward,community'],
			'name' => ['required', 'string', 'max:160'],
			'proposer_name' => ['nullable', 'string', 'max:160'],
			'proposer_contact' => ['nullable', 'string', 'max:254'],
		]);
		$parent = DB::table('locations')->where('id', $data['parent_id'])->first();
		$expectedParent = ['lga' => 'state', 'ward' => 'lga', 'community' => 'ward'][$data['level']];
		abort_unless($parent && $parent->is_active && $parent->level === $expectedParent, 422, 'Parent location is invalid for this geography level.');
		$proposalId = DB::transaction(function () use ($data, $protectedValue, $request) {
			$id = DB::table('location_proposals')->insertGetId([
				'parent_id' => $data['parent_id'], 'level' => $data['level'], 'name' => $data['name'],
				'proposer_name' => isset($data['proposer_name']) ? $protectedValue->encrypt($data['proposer_name']) : null,
				'proposer_contact' => isset($data['proposer_contact']) ? $protectedValue->encrypt($data['proposer_contact']) : null,
				'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
			]);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()?->id, 'event_type' => 'geography.proposed', 'subject_type' => 'location_proposal', 'subject_id' => (string) $id, 'metadata' => json_encode(['level' => $data['level'], 'parent_id' => $data['parent_id']]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $id;
		});
		return ApiResponse::success($request, ['proposal_id' => $proposalId, 'status' => 'pending'], 'Geography proposal submitted for review.', 202);
	}

	public function index(Request $request)
	{
		$data = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$proposals = DB::table('location_proposals')->select(['id', 'parent_id', 'level', 'name', 'status', 'reviewed_by', 'review_reason', 'location_id', 'created_at'])->where('status', $data['status'] ?? 'pending')->orderByDesc('id')->paginate($data['per_page'] ?? 25);
		return ApiResponse::success($request, $proposals->items(), 'Geography proposals.')
			->withHeaders(['X-Total-Count' => (string) $proposals->total(), 'X-Current-Page' => (string) $proposals->currentPage()]);
	}

	public function show(Request $request, int $proposal, ProtectedValue $protectedValue)
	{
		$request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
		$item = DB::table('location_proposals')->where('id', $proposal)->first();
		abort_unless($item, 404, 'Geography proposal not found.');
		DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'geography.proposer_contact_read', 'subject_type' => 'location_proposal', 'subject_id' => (string) $proposal, 'metadata' => json_encode(['reason' => $request->input('reason')]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		return ApiResponse::success($request, [
			'id' => $item->id,
			'proposer_name' => $item->proposer_name === null ? null : $protectedValue->decrypt($item->proposer_name),
			'proposer_contact' => $item->proposer_contact === null ? null : $protectedValue->decrypt($item->proposer_contact),
		], 'Restricted geography proposer contact.');
	}

	public function review(Request $request, int $proposal)
	{
		$data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'code' => ['required_if:decision,approved', 'nullable', 'string', 'max:40'], 'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:1000']]);
		$locationId = DB::transaction(function () use ($proposal, $data, $request) {
			$item = DB::table('location_proposals')->where('id', $proposal)->lockForUpdate()->first();
			abort_unless($item && $item->status === 'pending', 404, 'Pending geography proposal not found.');
			$locationId = null;
			if ($data['decision'] === 'approved') {
				$parent = DB::table('locations')->where('id', $item->parent_id)->where('is_active', true)->first();
				$expectedParent = ['lga' => 'state', 'ward' => 'lga', 'community' => 'ward'][$item->level];
				abort_unless($parent && $parent->level === $expectedParent, 409, 'The proposal parent is no longer active or valid.');
				$code = $data['code'] ?? strtoupper(substr(hash('sha256', $item->level.'|'.$item->parent_id.'|'.mb_strtolower($item->name)), 0, 20));
				DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$code]);
				abort_if(DB::table('locations')->where('code', $code)->exists(), 409, 'A location already uses this code.');
				$locationId = DB::table('locations')->insertGetId(['parent_id' => $item->parent_id, 'level' => $item->level, 'code' => $code, 'name' => $item->name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
			}
			DB::table('location_proposals')->where('id', $proposal)->update(['status' => $data['decision'], 'reviewed_by' => $request->user()->id, 'review_reason' => $data['reason'] ?? null, 'location_id' => $locationId, 'updated_at' => now()]);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'geography.proposal_'.$data['decision'], 'subject_type' => 'location_proposal', 'subject_id' => (string) $proposal, 'metadata' => json_encode(['location_id' => $locationId]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $locationId;
		});
		return ApiResponse::success($request, ['proposal_id' => $proposal, 'location_id' => $locationId, 'status' => $data['decision']], 'Geography proposal reviewed.');
	}
}
