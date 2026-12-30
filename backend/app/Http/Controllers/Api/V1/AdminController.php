<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ReviewParticipantRequest;
use App\Models\Participant;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController
{
	public function createUser(Request $request)
	{
		$data = $request->validate([
			'name' => ['required', 'string', 'max:160'],
			'email' => ['required', 'email', 'max:254', 'unique:users,email'],
			'password' => ['required', 'string', 'min:16'],
			'role' => ['required', 'in:admin,state_coordinator,lga_coordinator,cluster_manager,analyst,participant'],
			'participant_id' => ['nullable', 'uuid', 'exists:participants,id'],
			'location_ids' => ['nullable', 'array', 'max:100'],
			'location_ids.*' => ['integer', 'distinct', 'exists:locations,id'],
		]);
		abort_unless($data['role'] === 'admin' || ! empty($data['location_ids']), 422, 'All non-admin users require assigned locations.');
		$user = DB::transaction(function () use ($data, $request) {
			$user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => $data['role'], 'participant_id' => $data['participant_id'] ?? null]);
			$user->syncRoles([$data['role']]);
			$user->locationScopes()->sync($data['location_ids'] ?? []);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'user.created', 'subject_type' => 'user', 'subject_id' => (string) $user->id, 'metadata' => json_encode(['role' => $data['role']]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $user;
		});
		return ApiResponse::success($request, $user->only('id', 'name', 'email', 'role', 'participant_id'), 'User created.', 201);
	}

	public function reviewParticipant(ReviewParticipantRequest $request, Participant $participant)
	{
		$data = $request->validated();
		abort_unless($participant->phone_verified_at !== null, 409, 'Phone verification must be completed before review.');
		DB::transaction(function () use ($data, $participant, $request) {
			$locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
			abort_unless($locked->status === 'pending_review', 409, 'Only pending registrations can be reviewed.');
			$locked->status = $data['decision'] === 'approved' ? 'active' : 'rejected';
			$locked->verification_status = $data['decision'] === 'approved' ? 'verified' : 'rejected';
			$locked->save();
			DB::table('participant_identities')->where('participant_id', $locked->id)->where('verification_status', 'pending')->update(['verification_status' => $data['decision'] === 'approved' ? 'verified' : 'rejected', 'verified_at' => $data['decision'] === 'approved' ? now() : null, 'updated_at' => now()]);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'participant.reviewed', 'subject_type' => 'participant', 'subject_id' => $locked->id, 'metadata' => json_encode(['decision' => $data['decision'], 'reason' => $data['reason'] ?? null]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		});
		$participant->refresh();
		return ApiResponse::success($request, ['id' => $participant->id, 'siv_id' => $participant->siv_id, 'status' => $participant->status, 'verification_status' => $participant->verification_status], 'Participant review recorded.');
	}

	public function users(Request $request)
	{
		$data = $request->validate(['role' => ['nullable', 'in:admin,state_coordinator,lga_coordinator,cluster_manager,analyst,participant'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$users = User::query()->select(['id', 'name', 'email', 'role', 'participant_id', 'created_at'])->with('locationScopes:id,name,level')
			->when(isset($data['role']), fn ($query) => $query->where('role', $data['role']))
			->orderBy('name')->paginate($data['per_page'] ?? 50);
		return ApiResponse::success($request, $users->items(), 'Users.')
			->withHeaders(['X-Total-Count' => (string) $users->total(), 'X-Current-Page' => (string) $users->currentPage()]);
	}

	public function auditEvents(Request $request)
	{
		$data = $request->validate(['event_type' => ['nullable', 'string', 'max:120'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$query = DB::table('audit_events')->orderByDesc('id')
			->when(isset($data['event_type']), fn ($builder) => $builder->where('event_type', $data['event_type']))
			->when(isset($data['from']), fn ($builder) => $builder->whereDate('created_at', '>=', $data['from']))
			->when(isset($data['to']), fn ($builder) => $builder->whereDate('created_at', '<=', $data['to']));
		$events = $query->paginate($data['per_page'] ?? 50);
		return ApiResponse::success($request, $events->items(), 'Audit events.')
			->withHeaders(['X-Total-Count' => (string) $events->total(), 'X-Current-Page' => (string) $events->currentPage()]);
	}
}
