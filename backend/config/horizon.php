<?php

return [
	'domain' => env('HORIZON_DOMAIN'),
	'path' => env('HORIZON_PATH', 'horizon'),
	'use' => 'default',
	'prefix' => env('HORIZON_PREFIX', 'siv_horizon:'),
	'middleware' => ['web', 'auth', 'role:admin'],
	'waits' => ['redis:otp' => 10, 'redis:default' => 60],
	'trim' => ['recent' => 60, 'pending' => 60, 'completed' => 60, 'recent_failed' => 10080, 'failed' => 10080, 'monitored' => 10080],
	'defaults' => [
		'siv-otp' => ['connection' => 'redis', 'queue' => ['otp'], 'balance' => 'auto', 'autoScalingStrategy' => 'time', 'maxProcesses' => 4, 'maxTime' => 0, 'maxJobs' => 0, 'memory' => 128, 'tries' => 3, 'timeout' => 30, 'nice' => 0],
		'siv-default' => ['connection' => 'redis', 'queue' => ['default'], 'balance' => 'auto', 'autoScalingStrategy' => 'time', 'maxProcesses' => 2, 'maxTime' => 0, 'maxJobs' => 0, 'memory' => 128, 'tries' => 3, 'timeout' => 60, 'nice' => 0],
	],
	'environments' => ['production' => ['siv-otp' => ['maxProcesses' => 8], 'siv-default' => ['maxProcesses' => 4]], 'local' => ['siv-otp' => ['maxProcesses' => 2], 'siv-default' => ['maxProcesses' => 1]]],
];
