<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbAdAccount extends Model
{
    protected $table = 'fb_ad_accounts';
    protected $guarded = [];

    protected $casts = [
        'partner_bms' => 'array',
        'allocation_blocked' => 'boolean',
        'account_status' => 'integer',
        'disable_reason' => 'integer',
    ];

    public function hasConfirmedPartner(): bool
    {
        return ! empty($this->partner_bms);
    }
}