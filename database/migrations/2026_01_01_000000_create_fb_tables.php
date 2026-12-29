<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // BM（母 / 子业务主体）
        Schema::create('fb_businesses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('business_id', 64)->index();          // Meta business id
            $t->string('name')->default('');
            $t->string('kind', 16)->default('parent');        // parent|child
            $t->text('access_token')->nullable();             // 加密存储
            $t->timestamp('token_expires_at')->nullable();
            $t->string('status', 24)->default('active');      // active|restricted|banned
            $t->string('restriction_reason')->default('');
            $t->timestamps();
            $t->unique(['user_id', 'business_id']);
        });

        // 广告账户
        Schema::create('fb_ad_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('business_row_id')->nullable()->index();
            $t->string('business_id', 64)->default('');
            $t->string('account_id', 64)->index();            // 不带 act_ 前缀
            $t->string('name')->default('');
            $t->integer('account_status')->default(0);
            $t->integer('disable_reason')->default(0);
            $t->json('partner_bms')->nullable();              // 已确认授权到的合作伙伴 BM
            $t->string('card_binding', 16)->default('');      // ''|pending|bound|failed
            $t->string('binding_timezone')->default('');
            $t->boolean('allocation_blocked')->default(false);
            $t->timestamps();
            $t->unique(['user_id', 'account_id']);
        });

        // PhotonPay 支付方式（凭证加密）
        Schema::create('fb_pay_ways', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('name')->default('');
            $t->text('payload');                              // 加密 JSON
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });

        // 卡池
        Schema::create('fb_pay_cards', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('pay_way_id')->nullable()->index();
            $t->string('provider_card_id', 64)->default('');
            $t->string('card_no', 32)->default('');           // 完整或掩码
            $t->string('last4', 4)->default('');
            $t->string('scheme', 16)->default('');
            $t->string('currency', 8)->default('USD');
            $t->string('status', 16)->default('available');    // available|reserved|bound|dead
            $t->timestamp('bound_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        // 开卡流水（幂等）
        Schema::create('fb_card_openings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('pay_way_id')->nullable();
            $t->string('request_id', 40)->index();
            $t->string('card_bin', 32)->default('');
            $t->string('cardholder_id', 64)->default('');
            $t->string('status', 16)->default('submitted');    // submitted|done|uncertain|failed
            $t->unsignedBigInteger('card_id')->nullable();
            $t->text('error_message')->nullable();
            $t->timestamps();
        });

        // 绑卡任务
        Schema::create('fb_card_bindings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('account_id', 64)->index();
            $t->unsignedBigInteger('card_id')->nullable();
            $t->string('status', 16)->default('pending');       // pending|binding|bound|failed
            $t->string('expected_last4', 4)->default('');
            $t->string('target_timezone', 64)->default('');
            $t->string('worker_client', 80)->default('');
            $t->integer('attempts')->default(0);
            $t->string('funding_source_id', 64)->default('');
            $t->string('error_message', 500)->default('');
            $t->timestamp('bound_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'account_id']);
            $t->index(['status', 'user_id']);
        });

        // worker 密钥（只存 hash）
        Schema::create('fb_card_workers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('name')->default('');
            $t->string('key_hash', 64)->index();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        // 绑卡会话（登录态 cookie，加密）
        Schema::create('fb_card_sessions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('facebook_id', 64)->default('');
            $t->string('name')->default('');
            $t->text('credentials');                            // 加密 JSON
            $t->boolean('enabled')->default(true);
            $t->timestamp('last_checked_at')->nullable();
            $t->string('last_error')->default('');
            $t->timestamps();
        });

        // 短信 / OTP 回调
        Schema::create('fb_card_sms', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('pay_way_id')->nullable()->index();
            $t->string('event_key', 64)->unique();
            $t->string('member_no', 64)->default('');
            $t->string('card_id', 64)->default('');
            $t->string('mask_card_no', 40)->default('');
            $t->string('currency', 8)->default('USD');
            $t->string('amount', 20)->default('0.00');
            $t->string('merchant_name')->default('');
            $t->string('code', 32)->default('');
            $t->string('card_type', 24)->default('');
            $t->boolean('is_otp')->default(false);
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'fb_card_sms', 'fb_card_sessions', 'fb_card_workers', 'fb_card_bindings',
            'fb_card_openings', 'fb_pay_cards', 'fb_pay_ways', 'fb_ad_accounts', 'fb_businesses',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};