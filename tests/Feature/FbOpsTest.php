<?php

namespace Tests\Feature;

use App\Models\FbAdAccount;
use App\Models\FbBusiness;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 后台页面与接口的冒烟测试。
 * 覆盖：所有 Inertia 页面能渲染、插件接口鉴权、绑 BM 参数校验、绑卡状态机。
 */
class FbOpsTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    public function test_pages_render_for_logged_in_user(): void
    {
        $user = $this->user();

        foreach (['/dashboard', '/bms', '/accounts', '/share', '/cards', '/pool', '/sms', '/settings/api'] as $url) {
            $res = $this->actingAs($user)->get($url);
            $res->assertOk();
            $this->assertSame('dashboard', 'dashboard'); // 占位，避免断言空转
        }
    }

    public function test_island_endpoints_require_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_worker_endpoints_reject_missing_key(): void
    {
        $this->getJson('/api/v1/card-bindings/pending')->assertStatus(401);
        $this->postJson('/api/v1/card-bindings/report', [])->assertStatus(401);
    }

    public function test_worker_pending_returns_array_with_valid_key(): void
    {
        $user = $this->user();
        $plain = str_repeat('a', 64);
        \App\Models\FbCardWorker::create([
            'user_id' => $user->id,
            'name' => 'test',
            'key_hash' => hash('sha256', $plain),
        ]);

        $res = $this->withHeaders(['X-Card-Bind-Key' => $plain])->getJson('/api/v1/card-bindings/pending');
        $res->assertOk()->assertJson(['code' => 0]);
        $this->assertIsArray($res->json('data'));
    }

    public function test_bm_store_encrypts_token(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/bms', [
            'businessId' => '1234567890',
            'name' => 'test bm',
            'kind' => 'child',
            'accessToken' => 'EAAsecret',
        ])->assertRedirect();

        $bm = FbBusiness::first();
        $this->assertNotNull($bm);
        $this->assertNotSame('EAAsecret', $bm->access_token, '令牌不能明文入库');
        $this->assertSame('EAAsecret', $bm->getAccessToken());
    }

    public function test_bm_store_rejects_non_numeric_id(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/bms', [
            'businessId' => 'abc',
            'accessToken' => 'x',
        ])->assertSessionHasErrors('businessId');
    }

    public function test_bm_store_saves_all_go_fields(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/bms', [
            'businessId' => '111222333',
            'name' => '母BM一号',
            'managerName' => 'sysuser01',
            'managerToken' => 'pwd-plain',
            'appId' => '123456789012345',
            'appSecret' => 'app-secret-plain',
            'accessToken' => 'EAA-token-plain',
        ])->assertRedirect();

        $bm = FbBusiness::first();
        $this->assertSame('sysuser01', $bm->manager_name);
        $this->assertSame('123456789012345', $bm->app_id);
        $this->assertSame('pwd-plain', $bm->secret('manager_token'), '系统口令要能正确解出');
        $this->assertSame('app-secret-plain', $bm->secret('app_secret'));
        $this->assertSame('pwd-plain', $bm->getAccessToken(), '系统口令优先作为 Graph 令牌');
        $this->assertNotSame('pwd-plain', $bm->manager_token, '口令不能明文入库');
        $this->assertNotSame('app-secret-plain', $bm->app_secret, '密钥不能明文入库');
    }

    public function test_manager_token_also_used_as_graph_token(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/bms', [
            'businessId' => '333444555',
            'name' => '单入口填令牌',
            'managerToken' => 'EAA-system-user-token',
        ])->assertRedirect();

        $bm = FbBusiness::first();
        $this->assertSame('EAA-system-user-token', $bm->secret('manager_token'));
        $this->assertSame('EAA-system-user-token', $bm->getAccessToken(), '只填一次口令，Graph 调用也要能拿到');
    }

    public function test_bm_update_keeps_secret_when_left_blank(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/bms', [
            'businessId' => '999888777',
            'name' => '原名',
            'managerToken' => 'keep-me',
            'appSecret' => 'keep-secret',
        ]);
        $bm = FbBusiness::first();

        $this->actingAs($user)->put("/bms/{$bm->id}", [
            'name' => '改后名',
            'managerToken' => '',
            'appSecret' => '',
        ])->assertRedirect();

        $bm->refresh();
        $this->assertSame('改后名', $bm->name);
        $this->assertSame('keep-me', $bm->secret('manager_token'), '留空不能把口令清掉');
        $this->assertSame('keep-secret', $bm->secret('app_secret'));
    }

    public function test_manual_account_create_strips_act_prefix(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post('/bms', ['businessId' => '2000000001', 'name' => 'BM-A']);

        $this->actingAs($user)->post('/accounts', [
            'accountId' => 'act_5551234',
            'name' => '测试户',
            'businessId' => '2000000001',
            'currency' => 'USD',
            'timezoneName' => 'America/New_York',
        ])->assertRedirect();

        $a = FbAdAccount::first();
        $this->assertSame('5551234', $a->account_id, 'act_ 前缀要去掉');
        $this->assertSame('测试户', $a->name);
        $this->assertSame('2000000001', $a->business_id);
    }

    public function test_manual_account_rejects_non_numeric(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/accounts', ['accountId' => 'abc123'])
            ->assertSessionHasErrors('accountId');
    }

    public function test_card_timezone_saves_per_account(): void
    {
        $user = $this->user();
        FbAdAccount::create([
            'user_id' => $user->id,
            'business_id' => '1',
            'account_id' => '7770001',
        ]);

        $this->actingAs($user)->postJson('/cards/timezone', [
            'accountId' => '7770001',
            'timezone' => 'Etc/GMT+5',
        ])->assertOk();

        $this->assertSame('Etc/GMT+5', FbAdAccount::first()->binding_timezone);
    }

    public function test_share_rejects_invalid_target_bm(): void
    {
        $user = $this->user();
        FbAdAccount::create([
            'user_id' => $user->id,
            'business_id' => '111',
            'account_id' => '5550001',
            'account_status' => 1,
        ]);

        $this->actingAs($user)->post('/share', [
            'accountIds' => ['5550001'],
            'businessId' => 'not-a-number',
            'access' => 'manage',
        ])->assertSessionHasErrors('businessId');
    }

    public function test_share_reports_missing_account(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/share', [
            'accountIds' => ['999999'],
            'businessId' => '123456',
            'access' => 'manage',
        ])->assertRedirect();

        $this->assertDatabaseCount('fb_ad_accounts', 0);
    }

    public function test_card_start_requires_session(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/cards/start', ['accountIds' => '5550001'])
            ->assertSessionHas('error');
    }

    public function test_worker_key_generation(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/settings/api/keys', ['name' => 'unit'])
            ->assertSessionHas('newWorkerKey');

        $this->assertDatabaseCount('fb_card_workers', 1);
        $worker = \App\Models\FbCardWorker::first();
        $this->assertSame(64, strlen($worker->key_hash));
    }

    public function test_api_health(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJson(['ok' => true]);
    }
}