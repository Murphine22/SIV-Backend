<?php

namespace App\Models;

use App\Services\ProtectedValue;
use Illuminate\Database\Eloquent\Model;

class ParticipantProfile extends Model
{
	protected $fillable = ['participant_id', 'education_level', 'occupation', 'employment_status', 'community_needs'];
	protected $hidden = ['education_level', 'occupation', 'employment_status'];
	protected function casts(): array { return ['community_needs' => 'array']; }
	public function setEducationLevelAttribute(?string $value): void { $this->attributes['education_level'] = $value === null ? null : app(ProtectedValue::class)->encrypt($value); }
	public function setOccupationAttribute(?string $value): void { $this->attributes['occupation'] = $value === null ? null : app(ProtectedValue::class)->encrypt($value); }
	public function setEmploymentStatusAttribute(?string $value): void { $this->attributes['employment_status'] = $value === null ? null : app(ProtectedValue::class)->encrypt($value); }
	public function getEducationLevelAttribute(?string $value): ?string { return $value === null ? null : app(ProtectedValue::class)->decrypt($value); }
	public function getOccupationAttribute(?string $value): ?string { return $value === null ? null : app(ProtectedValue::class)->decrypt($value); }
	public function getEmploymentStatusAttribute(?string $value): ?string { return $value === null ? null : app(ProtectedValue::class)->decrypt($value); }
}
