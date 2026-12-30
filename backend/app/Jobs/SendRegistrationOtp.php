<?php

namespace App\Jobs;

use App\Services\ProtectedValue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SendRegistrationOtp implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

	public int $tries = 3;
	public array $backoff = [10, 30, 120];

	public function __construct(private readonly string $encryptedPhone, private readonly string $encryptedCode) {}

	public function handle(ProtectedValue $protectedValue): void
	{
		$apiKey = (string) config('services.siv.termii_api_key');
		if ($apiKey === '') {
			throw new RuntimeException('Termii API key is not configured.');
		}
		$response = Http::timeout(10)->post(rtrim(config('services.siv.termii_base_url'), '/').'/api/sms/send', [
			'api_key' => $apiKey,
			'to' => $protectedValue->decrypt($this->encryptedPhone),
			'from' => config('services.siv.termii_sender_id'),
			'sms' => 'Your SIV verification code is '.$protectedValue->decrypt($this->encryptedCode).'. It expires in 10 minutes.',
			'type' => 'plain',
			'channel' => 'generic',
		]);
		$response->throw();
	}
}
