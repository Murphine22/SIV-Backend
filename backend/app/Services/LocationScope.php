<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LocationScope
{
	public function forUser(User $user): ?array
	{
		if ($user->role === 'admin') {
			return null;
		}

		$frontier = DB::table('user_location_scopes')->where('user_id', $user->id)->pluck('location_id')->all();
		$visited = [];
		while ($frontier !== []) {
			$frontier = array_values(array_filter(array_unique($frontier), fn ($id) => ! isset($visited[$id])));
			if ($frontier === []) {
				break;
			}
			foreach ($frontier as $id) {
				$visited[$id] = true;
			}
			$frontier = DB::table('locations')->whereIn('parent_id', $frontier)->pluck('id')->all();
		}

		return array_map('intval', array_keys($visited));
	}
}
