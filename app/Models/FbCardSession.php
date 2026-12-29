<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbCardSession extends Model
{
    protected $table = 'fb_card_sessions';
    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'last_checked_at' => 'datetime',
    ];

    public function credentials(): array
    {
        try {
            return json_decode((string) decrypt($this->credentials), true) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function encodeCredentials(array $data): string
    {
        return encrypt(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}