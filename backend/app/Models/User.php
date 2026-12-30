<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
	use HasApiTokens, HasFactory, HasRoles, Notifiable;

	protected $fillable = ['name', 'email', 'password', 'role', 'participant_id'];
	protected $hidden = ['password', 'remember_token'];
	protected function casts(): array { return ['email_verified_at' => 'datetime', 'password' => 'hashed']; }

	public function participant() { return $this->belongsTo(Participant::class); }
	public function locationScopes() { return $this->belongsToMany(Location::class, 'user_location_scopes'); }

	public function sendPasswordResetNotification($token): void
	{
		$this->notify(new ResetPasswordNotification($token));
	}
}
