<?php

namespace App\Policies;

use App\Models\Participant;
use App\Models\User;
use App\Services\LocationScope;

class ParticipantPolicy
{
	public function __construct(private readonly LocationScope $locationScope) {}

	public function view(User $user, Participant $participant): bool
	{
		return $this->isInAssignedScope($user, $participant)
			&& in_array($user->role, ['admin', 'state_coordinator', 'lga_coordinator', 'analyst'], true);
	}

	public function review(User $user, Participant $participant): bool
	{
		return $this->isInAssignedScope($user, $participant)
			&& in_array($user->role, ['admin', 'state_coordinator', 'lga_coordinator'], true);
	}

	public function viewIdentity(User $user, Participant $participant): bool
	{
		return $this->review($user, $participant);
	}

	private function isInAssignedScope(User $user, Participant $participant): bool
	{
		$scope = $this->locationScope->forUser($user);

		return $scope === null
			|| ($participant->location_id !== null && in_array((int) $participant->location_id, $scope, true));
	}
}
