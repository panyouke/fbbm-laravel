<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbCardSms extends Model
{
    protected $table = 'fb_card_sms';
    protected $guarded = [];

    protected $casts = [
        'is_otp' => 'boolean',
        'received_at' => 'datetime',
    ];
}