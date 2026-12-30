<?php

namespace App\Models;

use App\Services\ProtectedValue;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
	use HasUuids;

	protected $fillable = ['full_name', 'phone_encrypted', 'phone_hash', 'email_encrypted', 'location_id', 'status', 'verification_status', 'phone_verified_at', 'siv_id', 'siv_id_issued_at'];
	protected function casts(): array { return ['phone_verified_at' => 'datetime', 'siv_id_issued_at' => 'datetime']; }

	public function setFullNameAttribute(string $value): void { $this->attributes['full_name'] = app(ProtectedValue::class)->encrypt($value); }
	public function getFullNameAttribute(string $value): string { return app(ProtectedValue::class)->decrypt($value); }
	public function consents() { return $this->hasMany(ParticipantConsent::class); }
	public function location() { return $this->belongsTo(Location::class); }
	public function user() { return $this->hasOne(User::class, 'participant_id', 'id'); }
	public function taxonomies() { return $this->belongsToMany(Taxonomy::class, 'participant_taxonomies')->withTimestamps(); }
	public function profile() { return $this->hasOne(ParticipantProfile::class); }
	public function identities() { return $this->hasMany(ParticipantIdentity::class); }
}
