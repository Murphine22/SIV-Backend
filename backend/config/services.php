<?php

return [
	'siv' => [
		'SIV_PII_KEY' => env('SIV_PII_KEY'),
		'SIV_BLIND_INDEX_KEY' => env('SIV_BLIND_INDEX_KEY'),
		'termii_api_key' => env('TERMII_API_KEY'),
		'termii_sender_id' => env('TERMII_SENDER_ID', 'SIV'),
		'termii_base_url' => env('TERMII_BASE_URL', 'https://api.ng.termii.com'),
		'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
		'trusted_proxies' => array_filter(explode(',', env('TRUSTED_PROXIES', '127.0.0.1,::1'))),
		'bootstrap_admin_email' => env('SIV_BOOTSTRAP_ADMIN_EMAIL'),
		'bootstrap_admin_password' => env('SIV_BOOTSTRAP_ADMIN_PASSWORD'),
		'bootstrap_admin_name' => env('SIV_BOOTSTRAP_ADMIN_NAME', 'SIV Administrator'),
	],
];
