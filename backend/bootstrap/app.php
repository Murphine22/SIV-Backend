<?php

use App\Http\Middleware\RequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
	->withRouting(
		api: __DIR__.'/../routes/api.php',
		commands: __DIR__.'/../routes/console.php',
		health: '/up',
	)
	->withMiddleware(function (Middleware $middleware): void {
		$middleware->trustProxies(
			at: array_filter(explode(',', env('TRUSTED_PROXIES', '127.0.0.1,::1'))),
			headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
		);
		$middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/login');
		$middleware->statefulApi();
		$middleware->append(RequestId::class);
		$middleware->alias(['role' => \App\Http\Middleware\RequireRole::class]);
	})
	->withExceptions(function (Exceptions $exceptions): void {
		$exceptions->render(function (Throwable $exception, Request $request) {
			if (! $request->is('api/*')) {
				return null;
			}

			$validation = $exception instanceof \Illuminate\Validation\ValidationException;
			$httpException = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
			$status = $validation ? 422 : ($exception instanceof \Illuminate\Auth\AuthenticationException ? 401 : ($httpException ? $exception->getStatusCode() : 500));
			$headers = $httpException ? $exception->getHeaders() : [];
			return response()->json([
				'success' => false,
				'message' => $validation ? 'Validation failed.' : ($status >= 500 ? 'An unexpected error occurred.' : $exception->getMessage()),
				'errors' => $validation ? $exception->errors() : (object) [],
				'meta' => ['request_id' => $request->attributes->get('request_id')],
			], $status, $headers);
		});
	})->create();
