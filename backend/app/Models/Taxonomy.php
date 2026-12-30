<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Taxonomy extends Model
{
	protected $fillable = ['type', 'code', 'label', 'is_active'];
}
