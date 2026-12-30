<?php

namespace App\Data;

use App\Models\Participant;

final readonly class RegistrationResult
{
	public function __construct(
		public Participant $participant,
		public bool $otpQueued,
	) {}
}
