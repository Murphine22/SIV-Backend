<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cluster extends Model
{
	protected $fillable = ['name', 'category', 'location_id', 'manager_user_id', 'description', 'status'];
	public function memberships() { return $this->hasMany(ClusterMembership::class); }
	public function location() { return $this->belongsTo(Location::class); }
}
