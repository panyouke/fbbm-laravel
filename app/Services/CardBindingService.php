<?php

namespace App\Services;

use App\Models\FbAdAccount;
use App\Models\FbCardBinding;
use App\Models\FbCardOpening;
use App\Models\FbCardSession;
use App\Models\FbPayCard;
use App\Models\FbPayWay;
use App\Support\Api;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 绑卡链路：开卡 → 预留 → worker 领取 → 回传结果。
 * 对齐 Go：api/v1/example/fb_card_start.go（ManualCardStart）、service/example/fb_card.go
 * （ReserveNewCardBinding / ReportCardBinding）、api/v1/example/fb_card.go（CardWorkerPending）。
 */
class CardBindingService
{
    public function __construct()
    {
    }

    // ---------------------------------------------------------------------
    // 后台：批量开卡并派发绑卡任务
    // ---------------------------------------------------------------------

    /**
     * @param  string[]  $accountIds
     * @return array{dispatched:array<int,int>,skipped:array<int,array>,autoEnabled:bool}
     */
    public function start(int $userId, array $accountIds, int $limit, string $timezone): array
    {
        $session = FbCardSession::query()->where('user_id', $userId)->where('enabled', true)->first();
        if (! $session) {
            throw new \RuntimeException('请先启用一个绑卡会话');
        }

        $limit = $limit > 0 ? min($limit, 100) : 20;

        $lock = Cache::lock('fb-card-start-' . $userId, 600);
        if (! $lock->get()) {
            throw new \RuntimeException('当前账号正在开卡，请稍后再试');
        }

        try {
            // 有未决开卡流水时禁止再开，防止重复开卡
            $pendingOpening = FbCardOpening::query()
                ->where('user_id', $userId)
                ->whereIn('status', ['submitted', 'uncertain'])
                ->exists();
            if ($pendingOpening) {
                throw new \RuntimeException('存在未完成的开卡记录（结果待核对），请先核对后再开卡，避免重复扣费');
            }

            $ids = [];
            foreach ($accountIds as $raw) {
                $id = preg_replace('/^act_/', '', strtolower(trim((string) $raw))) ?? '';
                if ($id !== '') {
                    $ids[$id] = true;
                }
            }
            $ids = array_slice(array_keys($ids), 0, $limit);
            $ids = array_map('strval', $ids);
            if (count($ids) === 0) {
                throw new \RuntimeException('请选择要绑卡的广告账户');
            }

            $dispatched = [];
            $skipped = [];
            foreach ($ids as $accountId) {
                $account = FbAdAccount::query()->where('user_id', $userId)->where('account_id', $accountId)->first();
                if (! $account) {
                    $skipped[] = ['accountId' => $accountId, 'reason' => '账户不存在'];
                    continue;
                }
                if ($account->account_status !== 1 || $account->allocation_blocked) {
                    $skipped[] = ['accountId' => $accountId, 'reason' => '账户不可用'];
                    continue;
                }
                if (empty($account->partner_bms)) {
                    $skipped[] = ['accountId' => $accountId, 'reason' => '尚未确认 BM 授权，不能绑卡'];
                    continue;
                }

                $existing = FbCardBinding::query()->where('user_id', $userId)->where('account_id', $accountId)->first();
                if ($existing) {
                    if (in_array($existing->status, ['bound', 'binding'], true)) {
                        $skipped[] = ['accountId' => $accountId, 'reason' => '已有任务在进行或已完成'];
                        continue;
                    }
                    if ($existing->status === 'failed') {
                        $skipped[] = ['accountId' => $accountId, 'reason' => '上次绑卡失败，请先在 Meta 核对后重试'];
                        continue;
                    }
                }

                try {
                    $card = $this->openOneCard($userId, $timezone);
                    $binding = $this->reserve($userId, $accountId, (int) $card->id, $timezone);
                    $dispatched[] = (int) $binding->id;
                } catch (\Throwable $e) {
                    $skipped[] = ['accountId' => $accountId, 'reason' => Api::scrub($e->getMessage())];
                }
            }

            return ['dispatched' => $dispatched, 'skipped' => $skipped, 'autoEnabled' => false];
        } finally {
            $lock->release();
        }
    }

    /** 开一张共享卡，返回可用卡记录 */
    public function openOneCard(int $userId, string $timezone = ''): FbPayCard
    {
        $way = FbPayWay::query()->where('user_id', $userId)->where('enabled', true)->orderBy('id')->first();
        if (! $way) {
            throw new \RuntimeException('请先添加并启用一个支付方式');
        }
        $cfg = $way->config();
        if (empty($cfg)) {
            throw new \RuntimeException('支付方式凭证无法解密，请重新填写');
        }
        $cfg['private_key_file'] = $cfg['private_key_file'] ?? config('fbops.photon.private_key_file', '');

        $client = new PhotonClient($cfg);

        // 1. 选卡 BIN
        $bins = $client->cardBins();
        $bin = null;
        foreach ($bins as $row) {
            $cardType = strtolower((string) ($row['cardType'] ?? ''));
            $scheme = strtolower((string) ($row['scheme'] ?? ''));
            $remain = (int) ($row['remainingAvailableCard'] ?? 0);
            if (! str_contains($cardType, 'share')) {
                continue;
            }
            if (! (str_contains($scheme, 'master') || str_contains($scheme, 'visa'))) {
                continue;
            }
            if ($remain < 1) {
                continue;
            }
            $bin = $row;
            break;
        }
        if (! $bin) {
            throw new \RuntimeException('没有可用的共享卡 BIN（余额不足或不支持）');
        }

        // 2. 选持卡人
        $holder = null;
        foreach ($client->cardholders() as $row) {
            if (trim((string) ($row['matrixAccount'] ?? '')) !== '') {
                continue;
            }
            if (trim((string) ($row['cardholderId'] ?? '')) === '') {
                continue;
            }
            $holder = $row;
            break;
        }
        if (! $holder) {
            throw new \RuntimeException('没有可用的已审核持卡人');
        }

        $requestId = bin2hex(random_bytes(16));
        $opening = FbCardOpening::create([
            'user_id' => $userId,
            'pay_way_id' => $way->id,
            'request_id' => $requestId,
            'card_bin' => (string) ($bin['cardBin'] ?? $bin['cardBinNo'] ?? ''),
            'cardholder_id' => (string) $holder['cardholderId'],
            'status' => 'submitted',
        ]);

        try {
            $res = $client->openShared([
                'memberId' => (string) ($cfg['merchant_id'] ?? ''),
                'requestId' => $requestId,
                'cardBin' => (string) ($bin['cardBin'] ?? $bin['cardBinNo'] ?? ''),
                'cardCurrency' => config('fbops.photon.card_currency', 'USD'),
                'cardType' => config('fbops.photon.card_type', 'share'),
                'cardholderId' => (string) $holder['cardholderId'],
                'maxOnMonthly' => (int) config('fbops.photon.monthly_limit', 500),
            ]);
        } catch (\Throwable $e) {
            $opening->update(['status' => 'uncertain', 'error_message' => Api::scrub($e->getMessage())]);
            throw new \RuntimeException('开卡结果待核对，勿重复开卡：' . Api::scrub($e->getMessage()));
        }

        $data = (array) ($res['data'] ?? []);
        $providerCardId = (string) ($data['cardId'] ?? '');
        if ($providerCardId === '') {
            $opening->update(['status' => 'uncertain', 'error_message' => '开卡返回缺少 cardId']);
            throw new \RuntimeException('开卡返回缺少 cardId，结果待核对，勿重复开卡');
        }

        $masked = (string) ($data['maskCardNo'] ?? $data['cardNo'] ?? '');
        $last4 = substr(preg_replace('/\D/', '', $masked) ?? '', -4);

        $card = FbPayCard::create([
            'user_id' => $userId,
            'pay_way_id' => $way->id,
            'provider_card_id' => $providerCardId,
            'card_no' => $masked,
            'last4' => $last4,
            'scheme' => (string) ($bin['scheme'] ?? ''),
            'currency' => (string) ($data['cardCurrency'] ?? config('fbops.photon.card_currency', 'USD')),
            'status' => 'available',
        ]);

        $opening->update(['status' => 'done', 'card_id' => $card->id]);
        return $card;
    }

    // ---------------------------------------------------------------------
    // 预留（只接受本次刚开的卡）
    // ---------------------------------------------------------------------

    public function reserve(int $userId, string $accountId, int $cardId, string $timezone = ''): FbCardBinding
    {
        if ($cardId === 0) {
            throw new \RuntimeException('缺少本次新开卡记录');
        }
        $accountId = preg_replace('/^act_/', '', trim($accountId)) ?? $accountId;

        return DB::transaction(function () use ($userId, $accountId, $cardId, $timezone) {
            $account = FbAdAccount::query()
                ->where('user_id', $userId)->where('account_id', $accountId)
                ->lockForUpdate()->first();
            if (! $account) {
                throw new \RuntimeException('账户不存在或无权操作');
            }
            if ($account->account_status !== 1 || $account->allocation_blocked) {
                throw new \RuntimeException('账户不可用，不能绑卡');
            }
            if (empty($account->partner_bms)) {
                throw new \RuntimeException('该广告账户尚未确认合作伙伴 BM 授权，不能绑卡');
            }

            $old = FbCardBinding::query()->where('user_id', $userId)->where('account_id', $accountId)->first();
            if ($old) {
                return $old;
            }

            $card = FbPayCard::query()
                ->where('id', $cardId)->where('user_id', $userId)->where('status', 'available')
                ->lockForUpdate()->first();
            if (! $card) {
                throw new \RuntimeException('本次新开卡记录不可用，未使用其他旧卡替代');
            }

            $binding = FbCardBinding::create([
                'user_id' => $userId,
                'account_id' => $accountId,
                'card_id' => $card->id,
                'status' => 'pending',
                'expected_last4' => (string) $card->last4,
                'target_timezone' => $timezone,
            ]);
            $card->status = 'reserved';
            $card->save();

            if ($timezone !== '') {
                $account->binding_timezone = $timezone;
                $account->save();
            }

            return $binding;
        });
    }

    // ---------------------------------------------------------------------
    // worker：出队
    // ---------------------------------------------------------------------

    /** 超时仍 binding 的任务标记失败 */
    public function expire(int $userId): int
    {
        $deadline = now()->subMinutes((int) config('fbops.binding_timeout_minutes', 15));
        return FbCardBinding::query()
            ->where('user_id', $userId)
            ->where('status', 'binding')
            ->where('updated_at', '<', $deadline)
            ->update([
                'status' => 'failed',
                'error_message' => '执行中断或结果未回传，请核对 Meta 后重试（保留原卡）',
                'updated_at' => now(),
            ]);
    }

    /**
     * 取一条待执行任务，并返回卡详情。
     *
     * @return array|null 任务载荷；无任务返回 null
     */
    public function pending(int $userId, string $clientKey, string $capabilities): ?array
    {
        $this->expire($userId);

        $binding = DB::transaction(function () use ($userId, $clientKey) {
            $query = FbCardBinding::query()
                ->where('user_id', $userId)
                ->whereIn('status', ['pending', 'binding'])
                ->orderByRaw("FIELD(status,'binding','pending')")
                ->orderBy('updated_at');

            /** @var FbCardBinding|null $row */
            $row = $query->lockForUpdate()->first();
            if (! $row) {
                return null;
            }
            $row->status = 'binding';
            $row->worker_client = $clientKey;
            $row->attempts = (int) $row->attempts + 1;
            $row->save();
            return $row;
        });

        if (! $binding) {
            return null;
        }

        if ($binding->target_timezone !== '' && $capabilities !== 'timezone-v1') {
            $binding->status = 'failed';
            $binding->error_message = '插件版本过低（不支持时区设置），请升级到 1.3.0+';
            $binding->save();
            throw new \RuntimeException('绑卡插件版本过低（不支持时区设置），请升级到 1.3.0+');
        }

        $card = FbPayCard::query()->where('id', $binding->card_id)->first();
        if (! $card) {
            $binding->status = 'failed';
            $binding->error_message = '绑卡记录关联的卡不存在';
            $binding->save();
            throw new \RuntimeException('该任务关联的卡不存在，已置为失败');
        }

        $way = $card->pay_way_id ? FbPayWay::query()->where('id', $card->pay_way_id)->first() : null;
        $cfg = $way ? $way->config() : [];
        if (! empty($cfg)) {
            $cfg['private_key_file'] = $cfg['private_key_file'] ?? config('fbops.photon.private_key_file', '');
            $client = new PhotonClient($cfg);
            $detail = $client->cardDetail((string) $card->provider_card_id);
            $number = preg_replace('/\s+/', '', (string) ($detail['cardNo'] ?? '')) ?? '';
            $cvv = (string) ($detail['cvv'] ?? '');
            $exp = (string) ($detail['expirationDate'] ?? ''); // MM/YYYY
            if ($number === '' || $cvv === '' || $exp === '') {
                $binding->status = 'failed';
                $binding->error_message = '取卡详情失败（卡号/CVV/有效期缺失）';
                $binding->save();
                throw new \RuntimeException('取卡详情失败，任务已置为失败');
            }
            if (substr($number, -4) !== (string) $binding->expected_last4) {
                $binding->status = 'failed';
                $binding->error_message = '卡号后四位与预留记录不一致';
                $binding->save();
                throw new \RuntimeException('卡号后四位与预留记录不一致，任务已置为失败');
            }
            [$month, $year] = array_pad(explode('/', $exp), 2, '');
        } else {
            $number = (string) $card->card_no;
            $cvv = '';
            $exp = '';
            $month = '';
            $year = '';
        }

        return [
            'binding_id' => (int) $binding->id,
            'pay_card_id' => (int) $card->id,
            'ad_account_id' => (string) $binding->account_id,
            'fb_account_id' => 'act_' . (string) $binding->account_id,
            'expected_last4' => (string) $binding->expected_last4,
            'ready_for_extension' => true,
            'cardholder_name' => 'Card Holder',
            'target_timezone' => (string) $binding->target_timezone,
            'target_country' => 'US',
            'zip' => '',
            'card_number' => $number,
            'cvv' => $cvv,
            'expiry_month' => (string) $month,
            'expiry_year' => (string) $year,
        ];
    }

    // ---------------------------------------------------------------------
    // worker：回传结果
    // ---------------------------------------------------------------------

    public function report(int $userId, int $bindingId, string $accountId, string $last4, string $status, string $funding = '', string $message = ''): void
    {
        if (! in_array($status, ['bound', 'failed'], true)) {
            throw new \RuntimeException('无效绑卡结果');
        }

        DB::transaction(function () use ($userId, $bindingId, $accountId, $last4, $status, $funding, $message) {
            /** @var FbCardBinding $b */
            $b = FbCardBinding::query()->where('id', $bindingId)->where('user_id', $userId)->lockForUpdate()->first();
            if (! $b) {
                throw new \RuntimeException('绑卡任务不存在');
            }
            $normalized = preg_replace('/^act_/', '', trim($accountId)) ?? $accountId;
            if ($b->account_id !== $normalized || $b->expected_last4 !== $last4) {
                throw new \RuntimeException('账户或卡号后四位与预留记录不一致');
            }

            if ($status === 'bound' || $b->status === 'bound') {
                FbAdAccount::query()
                    ->where('user_id', $userId)->where('account_id', $b->account_id)
                    ->update(['card_binding' => 'bound']);
            }
            if ($b->status === 'bound') {
                return;
            }

            $b->status = $status;
            $b->funding_source_id = $funding;
            if ($status === 'failed') {
                $b->error_message = mb_substr($message, 0, 500);
            }
            if ($status === 'bound') {
                $b->bound_at = now();
                FbPayCard::query()->where('id', $b->card_id)->where('user_id', $userId)->update(['status' => 'bound']);
            }
            $b->save();
        });
    }

    /** 重试：把 failed 的绑卡任务重新置为 pending（保留原卡） */
    public function retry(int $userId, int $bindingId): void
    {
        DB::transaction(function () use ($userId, $bindingId) {
            $b = FbCardBinding::query()->where('id', $bindingId)->where('user_id', $userId)->lockForUpdate()->first();
            if (! $b) {
                throw new \RuntimeException('绑卡任务不存在');
            }
            if ($b->status === 'bound') {
                throw new \RuntimeException('该任务已完成，无需重试');
            }
            $b->status = 'pending';
            $b->error_message = '';
            $b->worker_client = '';
            $b->save();
            FbPayCard::query()->where('id', $b->card_id)->update(['status' => 'reserved']);
        });
    }

    /** 保存时区（不改 Meta） */
    public function saveTimezone(int $userId, string $accountId, string $timezone): void
    {
        if (! self::validTimezone($timezone)) {
            throw new \RuntimeException('请选择有效的 Etc/GMT 时区');
        }
        $accountId = preg_replace('/^act_/', '', trim($accountId)) ?? $accountId;

        DB::transaction(function () use ($userId, $accountId, $timezone) {
            $account = FbAdAccount::query()->where('user_id', $userId)->where('account_id', $accountId)->lockForUpdate()->first();
            if (! $account) {
                throw new \RuntimeException('账户不存在或无权修改');
            }
            if (empty($account->partner_bms)) {
                throw new \RuntimeException('该账户尚未确认 BM 授权');
            }
            $binding = FbCardBinding::query()->where('user_id', $userId)->where('account_id', $accountId)->lockForUpdate()->first();
            if ($binding) {
                if (in_array($binding->status, ['binding', 'bound'], true)) {
                    throw new \RuntimeException('当前任务正在绑卡或已经完成，不能中途修改时区');
                }
                $binding->target_timezone = $timezone;
                $binding->save();
            }
            $account->binding_timezone = $timezone;
            $account->save();
        });
    }

    public static function validTimezone(string $name): bool
    {
        if ($name === '' || $name === 'Etc/GMT') {
            return true;
        }
        if (! preg_match('/^Etc\/GMT[+-][0-9]{1,2}$/', $name)) {
            return false;
        }
        $n = (int) substr($name, 8);
        return $name[7] === '+' ? $n <= 12 : $n <= 14;
    }

    /** 读 Meta 上广告账户的真实时区 */
    public function readMetaTimezone(int $userId, string $accountId): string
    {
        $accountId = preg_replace('/^act_/', '', trim($accountId)) ?? $accountId;
        $account = FbAdAccount::query()->where('user_id', $userId)->where('account_id', $accountId)->first();
        if (! $account) {
            throw new \RuntimeException('账户不存在或无权查看');
        }
        $token = \App\Models\FbBusiness::query()
            ->where('user_id', $userId)->where('business_id', (string) $account->business_id)
            ->first()?->getAccessToken() ?? '';
        $res = app(MetaGraphClient::class)->get((string) $token, 'act_' . $account->account_id, ['fields' => 'timezone_name']);
        return (string) ($res['timezone_name'] ?? '');
    }

    /** worker 校验时区 */
    public function workerTimezone(int $userId, int $bindingId): array
    {
        $binding = FbCardBinding::query()->where('id', $bindingId)->where('user_id', $userId)->first();
        if (! $binding) {
            throw new \RuntimeException('任务不存在');
        }
        $actual = $this->readMetaTimezone($userId, (string) $binding->account_id);
        return [
            'verified' => $binding->target_timezone === '' || $actual === $binding->target_timezone,
            'timezone' => $actual,
            'targetTimezone' => (string) $binding->target_timezone,
        ];
    }

    public function log(string $text, array $context = []): void
    {
        Log::info('[card-binding] ' . $text, $context);
    }
}