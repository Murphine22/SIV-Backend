<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Location;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class GeographyController
{
	public function index(Request $request)
	{
		$request->validate([
			'level' => ['nullable', 'in:state,lga,ward,community'],
			'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
			'per_page' => ['nullable', 'integer', 'between:1,100'],
		]);
		$query = Location::query()->where('is_active', true)->orderBy('name');
		if ($request->filled('level')) {
			$query->where('level', (string) $request->input('level'));
		}
		if ($request->filled('parent_id')) {
			$query->where('parent_id', $request->integer('parent_id'));
		}
		$locations = $query->paginate(min($request->integer('per_page', 50), 100));
		return ApiResponse::success($request, $locations->items(), 'Geography locations.', 200)
			->withHeaders(['X-Total-Count' => (string) $locations->total(), 'X-Current-Page' => (string) $locations->currentPage()]);
	}
}
