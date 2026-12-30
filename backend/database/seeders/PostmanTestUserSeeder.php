<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class PostmanTestUserSeeder extends Seeder
{
	public const EMAIL = 'postman.admin@example.test';
	public const PASSWORD = 'Siv-Postman-Test-2026!';

	public function run(): void
	{
		if (! app()->environment(['local', 'testing'])) {
			throw new RuntimeException('The Postman test administrator can only be created in local or testing environments.');
		}

		$user = User::updateOrCreate(
			['email' => self::EMAIL],
			['name' => 'Temporary Postman Administrator', 'password' => self::PASSWORD, 'role' => 'admin']
		);
		$user->syncRoles(['admin']);
		$user->locationScopes()->sync([]);
	}
}
