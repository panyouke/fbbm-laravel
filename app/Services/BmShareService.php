<?php

namespace App\Services;

use App\Models\FbAdAccount;
use App\Models\FbBusiness;
use App\Support\Api;
use Illuminate\Support\Facades\DB;

/**
 * 绑 BM（把广告账户授权给合作伙伴 BM）。
 * 对齐 Go 版 service/example/fb_ad_account_sharing.go：
 *  - endpoint = /act_{adAccountId}/agencies
 *  - 先查现有合作伙伴（GET ?fields=id,name,permitted_tasks,access_status&limit=100，按 paging.cursors.after 翻页）
 *  - 已确认且有权限 → existing；有权限但缺任务 → 合并后 POST；pending → pending
 *  - POST {business: target, permitted_tasks: tasks}；requires_admin_approval → pending
 *  - Meta code 3 → app_denied
 */
class BmShareService
{
    public function __construct(private MetaGraphClient $meta)
    {
    }

    /** analyze / advertise / manage → 权限任务列表 */
    public static function tasksFor(string $access): array
    {
        $tasks = ['ANALYZE'];
        return match ($access) {
            'analyze' => $tasks,
            'advertise' => array_merge($tasks, ['ADVERTISE']),
            'manage' => array_merge($tasks, ['ADVERTISE', 'MANAGE']),
            default => throw new \InvalidArgumentException('授权权限无效'),
        };
    }

    /**
     * 批量把广告账户授权给目标 BM。
     *
     * @param  int  $userId
     * @param  string[]  $accountIds
     * @return array<int,array{accountId:string,status:string,message:string}>
     */
    public function share(int $userId, array $accountIds, string $targetBm, string $access): array
    {
        $targetBm = trim($targetBm);
        if (! preg_match('/^\d+$/', $targetBm)) {
            throw new \InvalidArgumentException('请输入有效的目标 BM ID');
        }
        $tasks = self::tasksFor($access);

        $ids = [];
        foreach ($accountIds as $raw) {
            $id = strtolower(trim((string) $raw));
            $id = preg_replace('/^act_/', '', $id) ?? $id;
            if (! preg_match('/^\d+$/', $id)) {
                throw new \InvalidArgumentException('广告账户 ID 必须是数字或 act_ 加数字');
            }
            $ids[$id] = true;
        }
        $ids = array_keys($ids);
        // 数字字符串作数组键会变成 int，这里强制回字符串，避免回传给插件时类型不一致
        $ids = array_map('strval', $ids);
        if (count($ids) === 0 || count($ids) > 100) {
            throw new \InvalidArgumentException('每批请选择 1 到 100 个广告账户');
        }

        $accounts = FbAdAccount::query()
            ->where('user_id', $userId)
            ->whereIn('account_id', $ids)
            ->get()
            ->keyBy('account_id');

        // 子 BM 令牌：账户所属 business 的 access_token
        $businessTokens = FbBusiness::query()
            ->where('user_id', $userId)
            ->get()
            ->mapWithKeys(fn (FbBusiness $b) => [(string) $b->business_id => $b->getAccessToken()])
            ->all();

        $results = [];
        foreach ($ids as $id) {
            $account = $accounts->get($id);
            if (! $account) {
                $results[] = ['accountId' => $id, 'status' => 'failed', 'message' => '没有找到当前用户拥有的广告账户'];
                continue;
            }
            $token = (string) ($businessTokens[(string) $account->business_id] ?? '');
            [$status, $message] = $this->grant($account, $token, $targetBm, $tasks);
            $results[] = ['accountId' => $id, 'status' => $status, 'message' => $message];
        }
        return $results;
    }

    /** @return array{0:string,1:string} [status, message] */
    public function grant(FbAdAccount $account, string $token, string $target, array $tasks): array
    {
        if ((string) $account->business_id === $target) {
            return ['failed', '目标 BM 已是广告账户的所有者'];
        }
        if ($account->allocation_blocked || $account->account_status === 2 || $account->account_status >= 100) {
            return ['failed', '账户不可分配：' . ($account->allocation_blocked ? '已标记受限' : '账户状态异常')];
        }
        if (trim($token) === '' || (string) $account->account_id === '') {
            return ['failed', '缺少子 BM 凭据或广告账户 ID'];
        }

        $path = 'act_' . $account->account_id . '/agencies';

        try {
            $agencies = $this->agencies($path, $token);
        } catch (MetaApiException $e) {
            return $this->apiError($e, '读取合作伙伴失败，尚未提交');
        } catch (\Throwable $e) {
            return ['unverified', Api::scrub('读取合作伙伴失败，尚未提交：' . $e->getMessage())];
        }

        $agency = null;
        foreach ($agencies as $row) {
            if ((string) ($row['id'] ?? '') === $target) {
                $agency = $row;
                break;
            }
        }

        if ($agency !== null) {
            $status = strtoupper((string) ($agency['access_status'] ?? ''));
            $existing = array_values(array_map('strval', (array) ($agency['permitted_tasks'] ?? [])));
            $confirmed = in_array($status, ['CONFIRMED', 'ACTIVE'], true);

            if (! $confirmed || count($existing) === 0) {
                if (str_contains($status, 'PENDING')) {
                    return ['pending', '目标 BM 已有待审批请求'];
                }
                return ['unverified', 'Meta 已列出目标 BM，现有权限待核对'];
            }
            if ($this->hasTasks($existing, $tasks)) {
                return $this->saveConfirmed($account, $agency, 'existing', 'Meta 已核实目标 BM 已有所选权限');
            }
            // 追加任务时保留原有权限
            foreach ($existing as $task) {
                if (! in_array($task, $tasks, true)) {
                    $tasks[] = $task;
                }
            }
        }

        try {
            $res = $this->meta->post($token, $path, [
                'business' => $target,
                'permitted_tasks' => array_values($tasks),
            ]);
        } catch (MetaApiException $e) {
            return $this->apiError($e, 'Meta 拒绝授权');
        } catch (\Throwable $e) {
            return ['unverified', Api::scrub('未收到有效响应，请刷新合作伙伴核对本次授权：' . $e->getMessage())];
        }

        if (isset($res['error'])) {
            $err = (array) $res['error'];
            $e = new MetaApiException(Api::scrub((string) ($err['message'] ?? 'Meta 拒绝授权')), (int) ($err['code'] ?? 0));
            return $this->apiError($e, 'Meta 拒绝授权');
        }
        if (empty($res['success'])) {
            return ['failed', 'Meta 未确认授权'];
        }
        if (! empty($res['requires_admin_approval'])) {
            return ['pending', '等待 Meta 管理员审批'];
        }

        // 回查一次
        try {
            $agencies = $this->agencies($path, $token);
        } catch (\Throwable $e) {
            return ['submitted', 'Meta 已接受请求，目标 BM 的所选权限待核对'];
        }
        foreach ($agencies as $row) {
            if ((string) ($row['id'] ?? '') !== $target) {
                continue;
            }
            $status = strtoupper((string) ($row['access_status'] ?? ''));
            $now = array_values(array_map('strval', (array) ($row['permitted_tasks'] ?? [])));
            if (str_contains($status, 'PENDING')) {
                return ['pending', '等待 Meta 管理员审批'];
            }
            if (! $this->hasTasks($now, $tasks)) {
                return ['submitted', 'Meta 已接受请求，目标 BM 的所选权限待核对'];
            }
            return $this->saveConfirmed($account, $row, 'granted', 'Meta 已核实目标 BM 和所选权限');
        }
        return ['submitted', 'Meta 已接受请求，目标 BM 的所选权限待核对'];
    }

    /**
     * 读取某广告账户现有合作伙伴（用于后台展示）。
     *
     * @return array<int,array{id:string,name:string,permission:string,accessStatus:string}>
     */
    public function partners(int $userId, string $accountId): array
    {
        $accountId = preg_replace('/^act_/', '', trim($accountId)) ?? $accountId;
        $account = FbAdAccount::query()->where('user_id', $userId)->where('account_id', $accountId)->first();
        if (! $account) {
            throw new \RuntimeException('账户不存在或无权查看');
        }
        $token = FbBusiness::query()
            ->where('user_id', $userId)
            ->where('business_id', (string) $account->business_id)
            ->first()?->getAccessToken() ?? '';
        $agencies = $this->agencies('act_' . $account->account_id . '/agencies', (string) $token);

        return array_map(function (array $row) {
            $status = strtoupper((string) ($row['access_status'] ?? ''));
            $tasks = array_values(array_map('strval', (array) ($row['permitted_tasks'] ?? [])));
            return [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'permission' => ($status === '' || in_array($status, ['CONFIRMED', 'ACTIVE'], true))
                    ? self::permissionOf($tasks) : '',
                'accessStatus' => $status,
            ];
        }, $agencies);
    }

    public static function permissionOf(array $tasks): string
    {
        $permission = '';
        foreach ($tasks as $task) {
            switch ($task) {
                case 'MANAGE':
                case 'MANAGE_ADS':
                case 'MANAGE_AD_ACCOUNT':
                case 'FULL_CONTROL':
                    return 'full';
                case 'ADVERTISE':
                case 'ANALYZE':
                case 'DRAFT':
                case 'AA_ANALYZE':
                case 'VIEW_PERFORMANCE':
                case 'VIEW_INSIGHTS':
                    $permission = 'partial';
            }
        }
        return $permission;
    }

    /** @return array<int,array> */
    private function agencies(string $path, string $token): array
    {
        $all = [];
        $after = '';
        $seen = [];
        $guard = 0;
        do {
            $query = [
                'fields' => 'id,name,permitted_tasks,access_status',
                'limit' => 100,
            ];
            if ($after !== '') {
                $query['after'] = $after;
            }
            $res = $this->meta->get($token, $path, $query);
            if (! isset($res['data']) || ! is_array($res['data'])) {
                throw new \RuntimeException('Meta 未返回合作伙伴列表');
            }
            foreach ($res['data'] as $row) {
                $all[] = (array) $row;
            }
            $next = (string) ($res['paging']['next'] ?? '');
            $after = (string) ($res['paging']['cursors']['after'] ?? '');
            if ($next === '') {
                return $all;
            }
            if ($after === '' || isset($seen[$after])) {
                throw new \RuntimeException('Meta 合作伙伴分页无效');
            }
            $seen[$after] = true;
        } while (++$guard < 20);

        return $all;
    }

    private function hasTasks(array $permitted, array $need): bool
    {
        foreach ($need as $task) {
            if (! in_array($task, $permitted, true)) {
                return false;
            }
        }
        return true;
    }

    /** @return array{0:string,1:string} */
    private function apiError(MetaApiException $e, string $action): array
    {
        $message = Api::scrub($e->getMessage());
        if ($e->isAppDenied()) {
            return ['app_denied', 'Meta 应用缺少此接口的调用资格：' . $message];
        }
        return ['failed', $action . '：' . $message];
    }

    /** 把已确认的合作伙伴写回 fb_ad_accounts.partner_bms */
    private function saveConfirmed(FbAdAccount $account, array $agency, string $status, string $message): array
    {
        $id = (string) ($agency['id'] ?? '');
        if ($id === '') {
            return [$status, $message];
        }
        try {
            DB::transaction(function () use ($account, $agency, $id) {
                /** @var FbAdAccount $fresh */
                $fresh = FbAdAccount::query()->whereKey($account->getKey())->lockForUpdate()->first();
                if (! $fresh) {
                    return;
                }
                $partners = is_array($fresh->partner_bms) ? $fresh->partner_bms : [];
                $entry = [
                    'id' => $id,
                    'name' => (string) ($agency['name'] ?? ''),
                    'permission' => self::permissionOf(array_values(array_map('strval', (array) ($agency['permitted_tasks'] ?? [])))),
                ];
                $replaced = false;
                foreach ($partners as $i => $p) {
                    if ((string) ($p['id'] ?? '') === $id) {
                        $partners[$i] = $entry;
                        $replaced = true;
                        break;
                    }
                }
                if (! $replaced) {
                    $partners[] = $entry;
                }
                $fresh->partner_bms = $partners;
                $fresh->save();
            });
        } catch (\Throwable $e) {
            return [$status, $message . '，本地记录更新失败'];
        }
        return [$status, $message];
    }
}