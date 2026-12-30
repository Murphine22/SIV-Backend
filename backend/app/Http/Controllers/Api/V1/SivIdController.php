<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Participant;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class SivIdController
{
	public function show(Request $request, string $sivId)
	{
		abort_unless(preg_match('/^[A-Fa-f0-9]{24}$/', $sivId) === 1, 404);
		$participant = Participant::query()->where('siv_id', strtoupper($sivId))->firstOrFail();
		return ApiResponse::success($request, [
			'siv_id' => $participant->siv_id,
			'status' => $participant->status,
			'verification_status' => $participant->verification_status,
		], 'SIV ID verification status.');
	}
}
