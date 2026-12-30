<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClusterNeedResource extends Model
{
	protected $table = 'cluster_needs_resources';
	protected $fillable = ['cluster_id', 'kind', 'title', 'description', 'status', 'created_by'];
}
