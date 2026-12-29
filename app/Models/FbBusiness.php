<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbBusiness extends Model
{
    protected $table = 'fb_businesses';
    protected $guarded = [];

    protected $casts = [
        'token_expires_at' => 'datetime',
    ];

    public function getAccessToken(): string
    {
        if (! $this->access_token) {
            return '';
        }
        try {
            return (string) decrypt($this->access_token);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function setAccessToken(string $token): void
    {
        $this->access_token = $token === '' ? null : encrypt($token);
    }

    /** 读取加密字段（manager_token / app_secret） */
    public function secret(string $field): string
    {
        $raw = $this->getAttribute($field);
        if (! $raw) {
            return '';
        }
        try {
            return (string) decrypt($raw);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** 写入加密字段；传空字符串表示保持原值不变 */
    public function setSecret(string $field, ?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $this->setAttribute($field, encrypt($value));
    }

    public function hasSecret(string $field): bool
    {
        return (bool) $this->getAttribute($field);
    }

    public function parent(): ?self
    {
        if ($this->parent_business_id === '') {
            return null;
        }

        return static::where('user_id', $this->user_id)
            ->where('business_id', $this->parent_business_id)
            ->first();
    }
}