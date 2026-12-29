<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CoachingTopic extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'default_price_chf',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'default_price_chf' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}

