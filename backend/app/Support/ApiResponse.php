<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApiResponse
{
	public static function success(Request $request, mixed $data, string $message = 'OK', int $status = 200): JsonResponse
	{
		return response()->json([
			'success' => true,
			'message' => $message,
			'data' => $data,
			'meta' => ['request_id' => $request->attributes->get('request_id')],
		], $status);
	}
}
