<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperatingHour extends Model
{
    protected $table = 'operating_hours';

    protected $fillable = ['room_id', 'day_of_week', 'starts_at', 'ends_at'];
}
