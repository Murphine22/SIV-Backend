<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Taxonomy;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class TaxonomyController
{
	public function index(Request $request)
	{
		$data = $request->validate(['type' => ['required', 'in:interest,skill']]);
		return ApiResponse::success($request, Taxonomy::query()->where('type', $data['type'])->where('is_active', true)->orderBy('label')->get(['id', 'code', 'label']), 'Active '.$data['type'].' taxonomies.');
	}
}
