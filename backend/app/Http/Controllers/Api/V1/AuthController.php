<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController
{
	public function login(Request $request)
	{
		$credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
		if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
			throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
		}
		$request->session()->regenerate();
		return ApiResponse::success($request, $request->user()->only('id', 'name', 'email', 'role'), 'Signed in.');
	}

	public function logout(Request $request)
	{
		Auth::guard('web')->logout();
		$request->session()->invalidate();
		$request->session()->regenerateToken();
		return ApiResponse::success($request, null, 'Signed out.');
	}

	public function me(Request $request)
	{
		return ApiResponse::success($request, $request->user()->only('id', 'name', 'email', 'role'));
	}

	public function forgotPassword(Request $request)
	{
		$data = $request->validate(['email' => ['required', 'email']]);
		Password::sendResetLink($data);
		return ApiResponse::success($request, ['status' => 'password_reset_link_sent'], 'If an account exists for this email, password reset instructions have been sent.');
	}

	public function resetPassword(Request $request)
	{
		$data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'string', 'min:12', 'confirmed']]);
		$status = Password::reset($data, function (User $user, string $password): void {
			$user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
		});
		if ($status !== Password::PASSWORD_RESET) {
			throw ValidationException::withMessages(['email' => [__($status)]]);
		}
		return ApiResponse::success($request, null, 'Password has been reset.');
	}
}
