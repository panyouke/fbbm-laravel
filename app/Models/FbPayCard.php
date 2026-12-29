<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbPayCard extends Model
{
    protected $table = 'fb_pay_cards';
    protected $guarded = [];

    protected $casts = [
        'bound_at' => 'datetime',
    ];
}