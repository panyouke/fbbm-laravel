<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbAdAccount;
use App\Services\BmShareService;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * 绑 BM：把广告账户授权给合作伙伴 BM。
 * 对应老 bm-share 插件走服务端授权（/act_{id}/agencies）的那条链路。
 */
class BmShareController extends Controller
{
    public function __construct(private BmShareService $service)
    {
    }

    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('userId', 0);
    }

    /** GET /fbBusiness/adAccounts —— 待授权 / 已授权账户列表 */
    public function accounts(Request $request)
    {
        $query = FbAdAccount::query()->where('user_id', $this->userId($request));

        if ($keyword = trim((string) $request->query('keyword', ''))) {
            $query->where(fn ($q) => $q->where('account_id', 'like', "%{$keyword}%")->orWhere('name', 'like', "%{$keyword}%"));
        }
        if ($request->query('confirmed') === '1') {
            $query->whereNotNull('partner_bms');
        } elseif ($request->query('confirmed') === '0') {
            $query->whereNull('partner_bms');
        }

        $pageSize = min(max((int) $request->query('pageSize', 20), 1), 200);
        $rows = $query->orderByDesc('id')->paginate($pageSize);

        return Api::ok([
            'list' => collect($rows->items())->map(fn (FbAdAccount $a) => [
                'id' => $a->id,
                'businessId' => $a->business_id,
                'accountId' => $a->account_id,
                'actAccountId' => 'act_' . $a->account_id,
                'name' => $a->name,
                'accountStatus' => $a->account_status,
                'disableReason' => $a->disable_reason,
                'partnerBMs' => $a->partner_bms ?: [],
                'cardBinding' => $a->card_binding,
                'bindingTimezone' => $a->binding_timezone,
                'allocationBlocked' => $a->allocation_blocked,
            ])->all(),
            'total' => $rows->total(),
            'page' => $rows->currentPage(),
            'pageSize' => $rows->perPage(),
        ]);
    }

    /** POST /fbBusiness/shareAdAccounts —— 批量授权 */
    public function share(Request $request)
    {
        $data = $request->validate([
            'accountIds' => 'required|array|min:1|max:100',
            'accountIds.*' => 'string',
            'businessId' => 'required|string|max:32',
            'access' => 'required|in:analyze,advertise,manage',
        ]);

        try {
            $results = $this->service->share(
                $this->userId($request),
                $data['accountIds'],
                (string) $data['businessId'],
                (string) $data['access'],
            );
        } catch (\InvalidArgumentException $e) {
            return Api::fail($e->getMessage());
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }

        return Api::ok([
            'results' => $results,
            'summary' => [
                'granted' => count(array_filter($results, fn ($r) => $r['status'] === 'granted')),
                'existing' => count(array_filter($results, fn ($r) => $r['status'] === 'existing')),
                'pending' => count(array_filter($results, fn ($r) => $r['status'] === 'pending')),
                'submitted' => count(array_filter($results, fn ($r) => $r['status'] === 'submitted')),
                'unverified' => count(array_filter($results, fn ($r) => $r['status'] === 'unverified')),
                'failed' => count(array_filter($results, fn ($r) => $r['status'] === 'failed')),
                'appDenied' => count(array_filter($results, fn ($r) => $r['status'] === 'app_denied')),
            ],
        ]);
    }

    /** GET /fbBusiness/adAccounts/{accountId}/partners —— 实时查 Meta 合作伙伴 */
    public function partners(Request $request, string $accountId)
    {
        try {
            $list = $this->service->partners($this->userId($request), $accountId);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok($list);
    }
}