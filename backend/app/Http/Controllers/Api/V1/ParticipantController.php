<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\ParticipantSummaryResource;
use App\Models\Participant;
use App\Services\LocationScope;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParticipantController
{
	public function index(Request $request, LocationScope $locationScope)
	{
		$data = $request->validate([
			'location_id' => ['nullable', 'integer', 'exists:locations,id'],
			'status' => ['nullable', 'in:pending_verification,pending_review,active,rejected,withdrawn'],
			'from' => ['nullable', 'date'],
			'to' => ['nullable', 'date', 'after_or_equal:from'],
			'per_page' => ['nullable', 'integer', 'between:1,100'],
		]);
		$scopeIds = $locationScope->forUser($request->user());
		abort_if($scopeIds === [], 403, 'No geographic reporting scope is assigned.');
		if (isset($data['location_id']) && $scopeIds !== null) {
			abort_unless(in_array((int) $data['location_id'], $scopeIds, true), 403, 'Requested location is outside your assigned scope.');
		}

		$query = Participant::query()->select(['id', 'full_name', 'siv_id', 'location_id', 'status', 'verification_status', 'created_at'])
			->with('location:id,name,level')
			->when($scopeIds !== null, fn ($builder) => $builder->whereIn('location_id', $scopeIds))
			->when(isset($data['location_id']), fn ($builder) => $builder->where('location_id', $data['location_id']))
			->when(isset($data['status']), fn ($builder) => $builder->where('status', $data['status']))
			->when(isset($data['from']), fn ($builder) => $builder->whereDate('created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($builder) => $builder->whereDate('created_at', '<=', $data['to']))
			->orderByDesc('created_at');
		$participants = $query->paginate($data['per_page'] ?? 25);
		DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'participant.listed', 'subject_type' => 'participant_collection', 'metadata' => json_encode(['location_id' => $data['location_id'] ?? null, 'status' => $data['status'] ?? null]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		$items = $participants->getCollection()->map(fn (Participant $participant) => (new ParticipantSummaryResource($participant))->resolve($request));
		return ApiResponse::success($request, $items, 'Participants.')
			->withHeaders(['X-Total-Count' => (string) $participants->total(), 'X-Current-Page' => (string) $participants->currentPage()]);
	}

	public function show(Request $request, Participant $participant)
	{
		abort_unless($request->user()->can('view', $participant), 403, 'Participant is outside your assigned scope or role.');
		DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'participant.read', 'subject_type' => 'participant', 'subject_id' => $participant->id, 'metadata' => '{}', 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		$participant->loadMissing('location:id,name,level');
		return ApiResponse::success($request, (new ParticipantSummaryResource($participant))->resolve($request));
	}
}
