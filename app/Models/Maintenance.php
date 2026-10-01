<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Maintenance extends Model
{
    protected $fillable = ['vehicle_id', 'user_id', 'title', 'description', 'due_on', 'blocked_from', 'blocked_until', 'started_at', 'completed_at', 'status'];
}
