<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbPayWay extends Model
{
    protected $table = 'fb_pay_ways';
    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    /**
     * 解出 PhotonPay 凭证。sandbox=true 时优先读 sandbox_ 前缀字段。
     */
    public function config(): array
    {
        $raw = [];
        try {
            $raw = json_decode((string) decrypt($this->payload), true) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        if (! empty($raw['sandbox'])) {
            foreach (['api_url', 'app_id', 'app_secret', 'public_key'] as $k) {
                if (! empty($raw['sandbox_' . $k])) {
                    $raw[$k] = $raw['sandbox_' . $k];
                }
            }
        }
        return $raw;
    }

    public static function encodePayload(array $payload): string
    {
        return encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}