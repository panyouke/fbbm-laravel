<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbCardWorker extends Model
{
    protected $table = 'fb_card_workers';
    protected $guarded = [];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];
}