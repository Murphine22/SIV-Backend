<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
	public function run(): void
	{
		$now = now();
		$roles = ['participant', 'admin', 'state_coordinator', 'lga_coordinator', 'cluster_manager', 'analyst'];
		foreach ($roles as $name) {
			DB::table('roles')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], ['updated_at' => $now, 'created_at' => $now]);
		}
		$permissions = ['participants.view', 'participants.review', 'users.manage', 'clusters.manage', 'reports.view', 'exports.create', 'audit.view'];
		foreach ($permissions as $name) {
			DB::table('permissions')->updateOrInsert(['name' => $name, 'guard_name' => 'web'], ['updated_at' => $now, 'created_at' => $now]);
		}
		foreach (['admin' => $permissions, 'state_coordinator' => ['participants.view', 'participants.review', 'clusters.manage', 'reports.view', 'exports.create'], 'lga_coordinator' => ['participants.view', 'participants.review', 'clusters.manage', 'reports.view', 'exports.create'], 'analyst' => ['participants.view', 'reports.view', 'exports.create'], 'cluster_manager' => ['clusters.manage']] as $roleName => $grants) {
			$roleId = DB::table('roles')->where(['name' => $roleName, 'guard_name' => 'web'])->value('id');
			foreach ($grants as $permissionName) {
				$permissionId = DB::table('permissions')->where(['name' => $permissionName, 'guard_name' => 'web'])->value('id');
				DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
			}
		}
	}
}
