<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 对齐 Go 版后台的 BM 录入字段与广告户字段。
 * 新增列表都是 nullable / 有默认值，不动历史数据。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fb_businesses', function (Blueprint $t) {
            $t->string('supplier_name', 60)->default('')->after('name');       // 供应商
            $t->string('manager_name', 120)->default('')->after('supplier_name'); // BM 系统用户名
            $t->text('manager_token')->nullable()->after('manager_name');        // BM 系统用户口令（加密）
            $t->string('app_id', 64)->default('')->after('manager_token');       // 应用 ID
            $t->text('app_secret')->nullable()->after('app_id');                 // 应用密钥（加密）
            $t->integer('max_ad_accounts')->default(-1)->after('app_secret');    // 最大开户数，-1 不限
            $t->integer('available_accounts')->default(-1)->after('max_ad_accounts'); // 可创建账户数，-1 不限
            $t->string('parent_business_id', 64)->default('')->after('available_accounts'); // 上级 BM 的 Meta ID
            $t->string('token_kind', 24)->default('system_user')->after('parent_business_id');
            $t->string('last_error', 500)->default('')->after('restriction_reason');
        });

        Schema::table('fb_ad_accounts', function (Blueprint $t) {
            $t->string('currency', 8)->default('USD')->after('name');
            $t->integer('timezone_id')->default(0)->after('currency');
            $t->string('timezone_name', 64)->default('')->after('timezone_id');
            $t->string('parent_business_id', 64)->default('')->after('business_id');
            $t->string('parent_name')->default('')->after('parent_business_id');
            $t->boolean('share_verification_failed')->default(false)->after('allocation_blocked');
            $t->string('allocation_reason', 500)->default('')->after('share_verification_failed');
        });

        Schema::table('fb_pay_ways', function (Blueprint $t) {
            $t->string('provider', 32)->default('photonpay')->after('user_id');
            $t->string('pay_company', 60)->default('')->after('name');
            $t->string('account_name', 120)->default('')->after('pay_company');
        });
    }

    public function down(): void
    {
        Schema::table('fb_businesses', function (Blueprint $t) {
            $t->dropColumn([
                'supplier_name', 'manager_name', 'manager_token', 'app_id', 'app_secret',
                'max_ad_accounts', 'available_accounts', 'parent_business_id', 'token_kind', 'last_error',
            ]);
        });

        Schema::table('fb_ad_accounts', function (Blueprint $t) {
            $t->dropColumn([
                'currency', 'timezone_id', 'timezone_name', 'parent_business_id',
                'parent_name', 'share_verification_failed', 'allocation_reason',
            ]);
        });

        Schema::table('fb_pay_ways', function (Blueprint $t) {
            $t->dropColumn(['provider', 'pay_company', 'account_name']);
        });
    }
};
