<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParticipantConsent extends Model
{
	protected $fillable = ['participant_id', 'consent_type', 'version', 'consented_at', 'withdrawn_at'];
	protected function casts(): array { return ['consented_at' => 'datetime', 'withdrawn_at' => 'datetime']; }
}
