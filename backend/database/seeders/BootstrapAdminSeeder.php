<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class BootstrapAdminSeeder extends Seeder
{
	public function run(): void
	{
		$email = config('services.siv.bootstrap_admin_email');
		$password = config('services.siv.bootstrap_admin_password');
		if (! $email && ! $password) {
			return;
		}
		if (! $email || ! $password || strlen($password) < 16) {
			throw new RuntimeException('Set both SIV_BOOTSTRAP_ADMIN_EMAIL and a 16+ character SIV_BOOTSTRAP_ADMIN_PASSWORD in the secret store.');
		}
		$user = User::firstOrCreate(
			['email' => $email],
			['name' => config('services.siv.bootstrap_admin_name'), 'password' => $password, 'role' => 'admin']
		);
		$user->syncRoles(['admin']);
	}
}
