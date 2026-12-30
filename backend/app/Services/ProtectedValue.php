<?php

namespace App\Services;

use RuntimeException;

final class ProtectedValue
{
	public function encrypt(string $value): string
	{
		$key = $this->key('SIV_PII_KEY');
		$iv = random_bytes(12);
		$tag = '';
		$ciphertext = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
		if ($ciphertext === false) {
			throw new RuntimeException('Unable to encrypt protected data.');
		}
		return base64_encode($iv.$tag.$ciphertext);
	}

	public function decrypt(string $value): string
	{
		$payload = base64_decode($value, true);
		if ($payload === false || strlen($payload) < 28) {
			throw new RuntimeException('Protected data has an invalid encoding.');
		}
		$plaintext = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $this->key('SIV_PII_KEY'), OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
		if ($plaintext === false) {
			throw new RuntimeException('Protected data could not be authenticated.');
		}
		return $plaintext;
	}

	public function blindIndex(string $value): string
	{
		return hash_hmac('sha256', mb_strtolower(trim($value)), $this->key('SIV_BLIND_INDEX_KEY'));
	}

	private function key(string $name): string
	{
		$encoded = (string) config("services.siv.$name");
		$key = base64_decode($encoded, true);
		if ($key === false || strlen($key) !== 32) {
			throw new RuntimeException("$name must be a base64-encoded 32-byte key.");
		}
		return $key;
	}
}
