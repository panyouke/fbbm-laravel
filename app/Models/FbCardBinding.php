<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbCardBinding extends Model
{
    protected $table = 'fb_card_bindings';
    protected $guarded = [];

    protected $casts = [
        'bound_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function card()
    {
        return $this->belongsTo(FbPayCard::class, 'card_id');
    }

    public function account()
    {
        return $this->belongsTo(FbAdAccount::class, 'account_id', 'account_id');
    }
}