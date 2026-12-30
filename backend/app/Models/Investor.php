<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Investor extends Model
{
	use HasUuids;
	protected $fillable = ['investor_type', 'organization_name', 'contact_name', 'email_encrypted', 'phone_encrypted', 'phone_hash', 'sectors', 'preferred_location_ids', 'capacity_band', 'investment_type', 'location_preference', 'status', 'consent_given', 'consented_at'];
	protected function casts(): array { return ['sectors' => 'array', 'preferred_location_ids' => 'array', 'consent_given' => 'boolean', 'consented_at' => 'datetime']; }
}
