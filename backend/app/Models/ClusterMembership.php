<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClusterMembership extends Model
{
	protected $fillable = ['participant_id', 'cluster_id', 'reviewed_by', 'status', 'review_reason', 'requested_at', 'reviewed_at'];

	public function participant() { return $this->belongsTo(Participant::class); }
	public function cluster() { return $this->belongsTo(Cluster::class); }
	protected function casts(): array { return ['requested_at' => 'datetime', 'reviewed_at' => 'datetime']; }
}
