<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaunchUsageCounter extends Model
{
    protected $fillable = [
        'user_id',
        'usage_date',
        'analyses_used',
        'questions_used',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'analyses_used' => 'integer',
        'questions_used' => 'integer',
    ];
}

