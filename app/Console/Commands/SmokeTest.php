<?php

namespace App\Console\Commands;

use App\Models\FbAdAccount;
use App\Models\FbBusiness;
use App\Models\FbCardBinding;
use App\Models\FbCardSession;
use App\Models\FbPayCard;
use App\Services\CardBindingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 端到端自检：不依赖 Meta / PhotonPay，用本地假数据跑一遍
 * 预留 → worker 出队 → 回传 bound 的完整状态机。
 */
class SmokeTest extends Command
{
    protected $signature = 'fbops:smoke {--keep : 保留测试数据}';
    protected $description = '绑卡链路端到端自检';

    public function handle(CardBindingService $service): int
    {
        $userId = 999001;
        $accountId = '5550001' . random_int(100, 999);
        $ok = 0;
        $fail = 0;

        $check = function (string $name, bool $cond) use (&$ok, &$fail) {
            if ($cond) {
                $this->line("  <fg=green>✓</> {$name}");
                $ok++;
            } else {
                $this->line("  <fg=red>✗</> {$name}");
                $fail++;
            }
        };

        DB::beginTransaction();
        try {
            $this->info('1. 准备数据');
            $biz = FbBusiness::create([
                'user_id' => $userId,
                'business_id' => '7000001',
                'name' => 'smoke-bm',
                'kind' => 'child',
            ]);
            $biz->setAccessToken('fake-token');
            $biz->save();

            $account = FbAdAccount::create([
                'user_id' => $userId,
                'business_row_id' => $biz->id,
                'business_id' => '7000001',
                'account_id' => $accountId,
                'name' => 'smoke-account',
                'account_status' => 1,
                'partner_bms' => [['id' => '999888777', 'name' => 'target-bm', 'permission' => 'full']],
            ]);
            $check('BM 与广告账户写入成功', $account->exists && $biz->exists);

            $card = FbPayCard::create([
                'user_id' => $userId,
                'provider_card_id' => 'photon-' . $accountId,
                'card_no' => '5555555555558888',
                'last4' => '8888',
                'scheme' => 'mastercard',
                'status' => 'available',
            ]);

            $this->info('2. 预留绑卡任务');
            $binding = $service->reserve($userId, $accountId, (int) $card->id, 'Etc/GMT-8');
            $check('任务状态为 pending', $binding->status === 'pending');
            $check('卡被置为 reserved', FbPayCard::find($card->id)->status === 'reserved');
            $check('账户时区已记录', FbAdAccount::where('account_id', $accountId)->first()->binding_timezone === 'Etc/GMT-8');

            $this->info('3. worker 出队');
            $payload = $service->pending($userId, 'smoke-client', 'timezone-v1');
            $check('取到任务', is_array($payload));
            $check('任务 ID 匹配', (int) ($payload['binding_id'] ?? 0) === (int) $binding->id);
            $check('账户 ID 匹配', ($payload['ad_account_id'] ?? '') === $accountId);
            $check('期望后四位正确', ($payload['expected_last4'] ?? '') === '8888');
            $check('状态变为 binding', FbCardBinding::find($binding->id)->status === 'binding');
            $check('attempts 累加', (int) FbCardBinding::find($binding->id)->attempts === 1);

            $this->info('4. worker 回传成功');
            $service->report($userId, (int) $binding->id, 'act_' . $accountId, '8888', 'bound', 'funding-123');
            $check('任务状态为 bound', FbCardBinding::find($binding->id)->status === 'bound');
            $check('卡状态为 bound', FbPayCard::find($card->id)->status === 'bound');
            $check('账户 card_binding = bound', FbAdAccount::where('account_id', $accountId)->first()->card_binding === 'bound');

            $this->info('5. 回传不一致应被拒绝');
            $binding2 = FbCardBinding::create([
                'user_id' => $userId,
                'account_id' => $accountId . '9',
                'card_id' => $card->id,
                'status' => 'pending',
                'expected_last4' => '1234',
            ]);
            $rejected = false;
            try {
                $service->report($userId, (int) $binding2->id, 'act_wrong', '0000', 'bound');
            } catch (\Throwable $e) {
                $rejected = str_contains($e->getMessage(), '不一致');
            }
            $check('后四位/账户不匹配被拒绝', $rejected);

            $this->info('6. 缺少 BM 授权时不允许绑卡');
            $account2 = FbAdAccount::create([
                'user_id' => $userId,
                'business_id' => '7000001',
                'account_id' => $accountId . '8',
                'account_status' => 1,
                'partner_bms' => [],
            ]);
            $blocked = false;
            try {
                $service->reserve($userId, (string) $account2->account_id, (int) $card->id);
            } catch (\Throwable $e) {
                $blocked = str_contains($e->getMessage(), '尚未确认');
            }
            $check('未确认 BM 授权的账户被拦截', $blocked);

            $this->info('7. 会话 cookie 校验');
            $session = FbCardSession::create([
                'user_id' => $userId,
                'facebook_id' => '100001234',
                'credentials' => FbCardSession::encodeCredentials(['cookie' => 'c_user=100001234; xs=abc']),
            ]);
            $check('会话 cookie 可解密', ($session->credentials()['cookie'] ?? '') !== '');
        } finally {
            if ($this->option('keep')) {
                DB::commit();
                $this->warn('已保留测试数据（user_id=' . $userId . '）');
            } else {
                DB::rollBack();
            }
        }

        $this->newLine();
        $this->info("通过 {$ok} 项，失败 {$fail} 项");
        return $fail === 0 ? self::SUCCESS : self::FAILURE;
    }
}