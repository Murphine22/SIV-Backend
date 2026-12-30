<?php

namespace App\Models;

use App\Services\ProtectedValue;
use Illuminate\Database\Eloquent\Model;

class ParticipantIdentity extends Model
{
	protected $fillable = ['participant_id', 'document_type', 'document_number_encrypted', 'document_number_hash', 'verification_status', 'provider_reference', 'verified_at'];
	protected $hidden = ['document_number_encrypted', 'document_number_hash'];
	protected function casts(): array { return ['verified_at' => 'datetime']; }
	public function setDocumentNumberAttribute(string $value): void
	{
		$service = app(ProtectedValue::class);
		$this->attributes['document_number_encrypted'] = $service->encrypt($value);
		$this->attributes['document_number_hash'] = $service->blindIndex($value);
	}
}
