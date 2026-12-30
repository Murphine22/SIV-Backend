<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HousingEoi extends Model
{
	use HasUuids;
	protected $table = 'housing_eois';
	protected $fillable = ['participant_id', 'location_id', 'housing_category', 'household_status', 'arrangement', 'household_size', 'status', 'consent_given', 'consented_at'];
	protected function casts(): array { return ['consent_given' => 'boolean', 'consented_at' => 'datetime']; }
}
