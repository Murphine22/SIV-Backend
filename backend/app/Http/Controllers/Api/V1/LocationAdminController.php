<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationAdminController
{
	public function store(Request $request)
	{
		$data = $request->validate(['level' => ['required', 'in:state,lga,ward,community'], 'code' => ['required', 'string', 'max:40', 'unique:locations,code'], 'name' => ['required', 'string', 'max:160'], 'parent_id' => ['nullable', 'integer', 'exists:locations,id']]);
		$parentLevel = ['state' => null, 'lga' => 'state', 'ward' => 'lga', 'community' => 'ward'][$data['level']];
		if ($parentLevel === null) abort_unless(empty($data['parent_id']), 422, 'States cannot have a parent location.');
		else {
			$parent = DB::table('locations')->where('id', $data['parent_id'] ?? 0)->first();
			abort_unless($parent && $parent->is_active && $parent->level === $parentLevel, 422, 'Parent location is invalid for this geography level.');
		}
		$id = DB::transaction(function () use ($data, $request) {
			DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$data['code']]);
			abort_if(DB::table('locations')->where('code', $data['code'])->exists(), 409, 'A location already uses this code.');
			$id = DB::table('locations')->insertGetId(['parent_id' => $data['parent_id'] ?? null, 'level' => $data['level'], 'code' => $data['code'], 'name' => $data['name'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'geography.created', 'subject_type' => 'location', 'subject_id' => (string) $id, 'metadata' => json_encode(['level' => $data['level'], 'parent_id' => $data['parent_id'] ?? null]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
			return $id;
		});
		return ApiResponse::success($request, DB::table('locations')->where('id', $id)->first(), 'Geography location created.', 201);
	}
}
