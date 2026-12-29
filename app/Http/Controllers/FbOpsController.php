<?php

namespace App\Http\Controllers;

use App\Models\FbAdAccount;
use App\Models\FbBusiness;
use App\Models\FbCardBinding;
use App\Models\FbCardSession;
use App\Models\FbCardSms;
use App\Models\FbCardWorker;
use App\Models\FbPayCard;
use App\Models\FbPayWay;
use App\Services\BmShareService;
use App\Services\CardBindingService;
use App\Support\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * 后台页面控制器（Inertia + Vue）。
 * 每个方法对应一个页面或表单提交，页面组件在 resources/js/pages 下。
 */
class FbOpsController extends Controller
{
    public function __construct(
        private CardBindingService $cards,
        private BmShareService $share,
    ) {
    }

    private function uid(Request $request): int
    {
        return (int) $request->user()->id;
    }

    // ---------------- 概览 ----------------

    public function dashboard(Request $request)
    {
        $uid = $this->uid($request);

        return Inertia::render('Dashboard', [
            'stats' => [
                'accounts' => FbAdAccount::where('user_id', $uid)->count(),
                'pendingShare' => FbAdAccount::where('user_id', $uid)->whereNull('partner_bms')->count(),
                'bindings' => FbCardBinding::where('user_id', $uid)->count(),
                'cards' => FbPayCard::where('user_id', $uid)->where('status', 'available')->count(),
            ],
            'recent' => FbCardBinding::where('user_id', $uid)
                ->orderByDesc('id')->limit(8)->get()
                ->map(fn (FbCardBinding $b) => [
                    'id' => $b->id,
                    'accountId' => $b->account_id,
                    'status' => $b->status,
                    'last4' => $b->expected_last4,
                    'updatedAt' => $b->updated_at?->format('Y-m-d H:i'),
                ]),
            'ready' => [
                'hasPayWay' => FbPayWay::where('user_id', $uid)->where('enabled', true)->exists(),
                'hasSession' => FbCardSession::where('user_id', $uid)->where('enabled', true)->exists(),
                'hasBusiness' => FbBusiness::where('user_id', $uid)->exists(),
            ],
        ]);
    }

    // ---------------- BM ----------------

    public function bms(Request $request)
    {
        $uid = $this->uid($request);
        $list = FbBusiness::where('user_id', $uid)->orderByDesc('id')->get();
        $byBusinessId = $list->keyBy('business_id');

        return Inertia::render('Bms/Index', [
            'bms' => $list->map(fn (FbBusiness $b) => [
                'id' => $b->id,
                'businessId' => $b->business_id,
                'name' => $b->name,
                'kind' => $b->kind,
                'supplierName' => $b->supplier_name,
                'managerName' => $b->manager_name,
                'hasManagerToken' => $b->hasSecret('manager_token'),
                'appId' => $b->app_id,
                'hasAppSecret' => $b->hasSecret('app_secret'),
                'maxAdAccounts' => (int) $b->max_ad_accounts,
                'availableAccounts' => (int) $b->available_accounts,
                'parentBusinessId' => $b->parent_business_id,
                'parentName' => $byBusinessId->get($b->parent_business_id)?->name ?? '',
                'childCount' => $list->where('parent_business_id', $b->business_id)->count(),
                'status' => $b->status,
                'restrictionReason' => $b->restriction_reason,
                'lastError' => $b->last_error,
                'tokenKind' => $b->token_kind,
                'hasToken' => $b->getAccessToken() !== '',
                'accountCount' => FbAdAccount::where('user_id', $b->user_id)->where('business_id', $b->business_id)->count(),
                'createdAt' => $b->created_at?->format('Y-m-d H:i'),
            ]),
            'supplierOptions' => FbBusiness::where('user_id', $uid)
                ->where('supplier_name', '!=', '')
                ->distinct()
                ->pluck('supplier_name')
                ->values(),
            'parents' => $list->where('kind', 'parent')
                ->map(fn (FbBusiness $b) => ['businessId' => $b->business_id, 'name' => $b->name])
                ->values(),
        ]);
    }

    /** 新增 / 更新 BM（同一个入口，按 BM ID upsert） */
    public function bmStore(Request $request)
    {
        $data = $request->validate([
            'businessId' => 'required|string|max:64|regex:/^\d+$/',
            'name' => 'nullable|string|max:120',
            'kind' => 'nullable|in:parent,child',
            'supplierName' => 'nullable|string|max:60',
            'managerName' => 'nullable|string|max:120',
            'managerToken' => 'nullable|string|max:2000',
            'appId' => 'nullable|string|max:64',
            'appSecret' => 'nullable|string|max:2000',
            'maxAdAccounts' => 'nullable|integer|min:-1',
            'availableAccounts' => 'nullable|integer|min:-1',
            'parentBusinessId' => 'nullable|string|max:64',
            'accessToken' => 'nullable|string|max:4000',
        ], [], [
            'businessId' => 'BM 编号',
            'managerToken' => 'BM 系统用户口令',
            'appSecret' => '应用密钥',
            'accessToken' => '访问令牌',
        ]);

        $business = FbBusiness::firstOrNew([
            'user_id' => $this->uid($request),
            'business_id' => $data['businessId'],
        ]);

        $business->name = $data['name'] ?? '';
        $business->kind = ($data['parentBusinessId'] ?? '') !== '' ? 'child' : ($data['kind'] ?? 'parent');
        $business->supplier_name = $data['supplierName'] ?? '';
        $business->manager_name = $data['managerName'] ?? '';
        $business->app_id = $data['appId'] ?? '';
        $business->max_ad_accounts = (int) ($data['maxAdAccounts'] ?? -1);
        $business->available_accounts = (int) ($data['availableAccounts'] ?? -1);
        $business->parent_business_id = $data['parentBusinessId'] ?? '';
        $business->setSecret('manager_token', $data['managerToken'] ?? null);
        $business->setSecret('app_secret', $data['appSecret'] ?? null);
        // 系统用户口令本身就是调用 Graph 的令牌，同步存一份到 access_token 供授权/同步复用
        if (($data['managerToken'] ?? '') !== '') {
            $business->setAccessToken((string) $data['managerToken']);
        } elseif (($data['accessToken'] ?? '') !== '') {
            $business->setAccessToken($data['accessToken']);
        }
        $business->save();

        return back()->with('success', 'BM 已保存');
    }

    /** 编辑 BM：口令与密钥留空表示保持原值 */
    public function bmUpdate(Request $request, int $id)
    {
        $business = FbBusiness::where('user_id', $this->uid($request))->whereKey($id)->firstOrFail();

        $data = $request->validate([
            'name' => 'nullable|string|max:120',
            'kind' => 'nullable|in:parent,child',
            'supplierName' => 'nullable|string|max:60',
            'managerName' => 'nullable|string|max:120',
            'managerToken' => 'nullable|string|max:2000',
            'appId' => 'nullable|string|max:64',
            'appSecret' => 'nullable|string|max:2000',
            'maxAdAccounts' => 'nullable|integer|min:-1',
            'availableAccounts' => 'nullable|integer|min:-1',
            'parentBusinessId' => 'nullable|string|max:64',
            'accessToken' => 'nullable|string|max:4000',
        ], [], [
            'managerToken' => 'BM 系统用户口令',
            'appSecret' => '应用密钥',
        ]);

        $business->name = $data['name'] ?? $business->name;
        $business->kind = $data['kind'] ?? $business->kind;
        $business->supplier_name = $data['supplierName'] ?? $business->supplier_name;
        $business->manager_name = $data['managerName'] ?? $business->manager_name;
        $business->app_id = $data['appId'] ?? $business->app_id;
        $business->max_ad_accounts = (int) ($data['maxAdAccounts'] ?? $business->max_ad_accounts);
        $business->available_accounts = (int) ($data['availableAccounts'] ?? $business->available_accounts);
        $business->parent_business_id = $data['parentBusinessId'] ?? $business->parent_business_id;
        $business->setSecret('manager_token', $data['managerToken'] ?? null);
        $business->setSecret('app_secret', $data['appSecret'] ?? null);
        if (($data['managerToken'] ?? '') !== '') {
            $business->setAccessToken((string) $data['managerToken']);
        } elseif (($data['accessToken'] ?? '') !== '') {
            $business->setAccessToken($data['accessToken']);
        }
        $business->save();

        return back()->with('success', 'BM 已更新');
    }

    public function bmDestroy(Request $request, int $id)
    {
        FbBusiness::where('user_id', $this->uid($request))->whereKey($id)->delete();
        return back()->with('success', 'BM 已删除');
    }

    public function bmSync(Request $request, int $id)
    {
        $business = FbBusiness::where('user_id', $this->uid($request))->whereKey($id)->firstOrFail();
        $token = $business->getAccessToken();
        if ($token === '') {
            $token = $business->secret('manager_token');
        }
        if ($token === '') {
            return back()->with('error', '该 BM 没有可用令牌，请编辑 BM 填写系统用户口令');
        }

        $meta = app(\App\Services\MetaGraphClient::class);
        $fields = 'id,account_id,name,account_status,disable_reason';
        $written = 0;
        $errors = [];

        foreach (['owned_ad_accounts', 'client_ad_accounts'] as $edge) {
            $path = $business->business_id . '/' . $edge;
            $after = '';
            $seen = [];
            try {
                do {
                    $query = ['fields' => $fields, 'limit' => 100];
                    if ($after !== '') {
                        $query['after'] = $after;
                    }
                    $res = $meta->get($token, $path, $query);
                    foreach ((array) ($res['data'] ?? []) as $row) {
                        $accountId = preg_replace('/^act_/', '', (string) ($row['account_id'] ?? '')) ?? '';
                        if ($accountId === '') {
                            continue;
                        }
                        FbAdAccount::updateOrCreate(
                            ['user_id' => $business->user_id, 'account_id' => $accountId],
                            [
                                'business_row_id' => $business->id,
                                'business_id' => (string) $business->business_id,
                                'name' => (string) ($row['name'] ?? ''),
                                'account_status' => (int) ($row['account_status'] ?? 0),
                                'disable_reason' => (int) ($row['disable_reason'] ?? 0),
                            ]
                        );
                        $written++;
                    }
                    $next = (string) ($res['paging']['next'] ?? '');
                    $after = (string) ($res['paging']['cursors']['after'] ?? '');
                    if ($next === '' || $after === '' || isset($seen[$after])) {
                        break;
                    }
                    $seen[$after] = true;
                } while (true);
            } catch (\Throwable $e) {
                $errors[] = Api::scrub($e->getMessage());
            }
        }

        $msg = "同步完成：{$written} 个账户";
        if ($errors) {
            return back()->with('error', $msg . '，' . count($errors) . ' 个接口报错：' . $errors[0]);
        }
        return back()->with('success', $msg);
    }

    // ---------------- 广告账户 ----------------

    public function accounts(Request $request)
    {
        $query = FbAdAccount::where('user_id', $this->uid($request));

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(fn ($q) => $q->where('account_id', 'like', "%{$keyword}%")->orWhere('name', 'like', "%{$keyword}%"));
        }
        $confirmed = $request->query('confirmed');
        if ($confirmed === '0') {
            $query->whereNull('partner_bms');
        } elseif ($confirmed === '1') {
            $query->whereNotNull('partner_bms');
        }

        $rows = $query->orderByDesc('id')->paginate(30)->withQueryString();
        $bmNames = FbBusiness::where('user_id', $this->uid($request))->pluck('name', 'business_id');

        return Inertia::render('Accounts/Index', [
            'accounts' => $rows->through(fn (FbAdAccount $a) => [
                'id' => $a->id,
                'accountId' => $a->account_id,
                'name' => $a->name,
                'businessId' => $a->business_id,
                'businessName' => $bmNames->get($a->business_id, ''),
                'parentBusinessId' => $a->parent_business_id,
                'parentName' => $a->parent_name,
                'currency' => $a->currency,
                'timezoneId' => $a->timezone_id,
                'timezoneName' => $a->timezone_name,
                'accountStatus' => $a->account_status,
                'partnerBMs' => $a->partner_bms ?: [],
                'cardBinding' => $a->card_binding,
                'bindingTimezone' => $a->binding_timezone,
                'allocationBlocked' => (bool) $a->allocation_blocked,
                'allocationReason' => $a->allocation_reason,
                'shareVerificationFailed' => (bool) $a->share_verification_failed,
            ]),
            'filters' => ['keyword' => $keyword, 'confirmed' => $confirmed ?? ''],
            'bms' => FbBusiness::where('user_id', $this->uid($request))->orderBy('name')->get()
                ->map(fn (FbBusiness $b) => ['businessId' => $b->business_id, 'name' => $b->name])
                ->values(),
        ]);
    }

    /** 手动补录广告户（产户在 Go 那边，这里允许手工补一条） */
    public function accountStore(Request $request)
    {
        $uid = $this->uid($request);

        $data = $request->validate([
            'accountId' => 'required|string|max:64',
            'name' => 'nullable|string|max:120',
            'businessId' => 'nullable|string|max:64',
            'currency' => 'nullable|string|max:8',
            'timezoneId' => 'nullable|integer|min:0|max:1000',
            'timezoneName' => 'nullable|string|max:64',
            'accountStatus' => 'nullable|integer',
        ], [], [
            'accountId' => '广告账户 ID',
        ]);

        $accountId = preg_replace('/^act_/', '', trim((string) $data['accountId'])) ?? '';
        if ($accountId === '' || ! ctype_digit($accountId)) {
            return back()->withErrors(['accountId' => '广告账户 ID 必须是纯数字（可带 act_ 前缀）']);
        }

        $bm = null;
        if (($data['businessId'] ?? '') !== '') {
            $bm = FbBusiness::where('user_id', $uid)->where('business_id', $data['businessId'])->first();
        }

        FbAdAccount::updateOrCreate(
            ['user_id' => $uid, 'account_id' => $accountId],
            [
                'business_row_id' => $bm?->id,
                'business_id' => $data['businessId'] ?? '',
                'name' => $data['name'] ?? '',
                'currency' => $data['currency'] ?? 'USD',
                'timezone_id' => (int) ($data['timezoneId'] ?? 0),
                'timezone_name' => $data['timezoneName'] ?? '',
                'account_status' => (int) ($data['accountStatus'] ?? 1),
                'parent_business_id' => $bm?->parent_business_id ?? '',
                'parent_name' => $bm?->parent_business_id
                    ? (string) FbBusiness::where('user_id', $uid)->where('business_id', $bm->parent_business_id)->value('name')
                    : '',
            ]
        );

        return back()->with('success', '广告户 ' . $accountId . ' 已保存');
    }

    /** 解除分配标记 / 解除授权未核实 */
    public function accountClearBlock(Request $request, int $id)
    {
        $account = FbAdAccount::where('user_id', $this->uid($request))->whereKey($id)->firstOrFail();
        $data = $request->validate(['kind' => 'nullable|in:clear_block,clear_verification']);

        if (($data['kind'] ?? 'clear_block') === 'clear_verification') {
            $account->share_verification_failed = false;
        } else {
            $account->allocation_blocked = false;
            $account->allocation_reason = '';
        }
        $account->save();

        return back()->with('success', '已解除标记');
    }

    public function accountDestroy(Request $request, int $id)
    {
        FbAdAccount::where('user_id', $this->uid($request))->whereKey($id)->delete();
        return back()->with('success', '广告户记录已删除');
    }

    // ---------------- 绑 BM 授权 ----------------

    public function sharePage(Request $request)
    {
        $uid = $this->uid($request);
        $rows = FbAdAccount::where('user_id', $uid)->whereNull('partner_bms')->orderByDesc('id')->limit(200)->get();

        return Inertia::render('Share/Index', [
            'candidates' => $rows->map(fn (FbAdAccount $a) => [
                'accountId' => $a->account_id,
                'name' => $a->name,
                'businessId' => $a->business_id,
            ]),
            'lastResults' => session('shareResults'),
        ]);
    }

    public function shareStore(Request $request)
    {
        $data = $request->validate([
            'accountIds' => 'required|array|min:1|max:100',
            'accountIds.*' => 'string',
            'businessId' => 'required|string|max:32|regex:/^\d+$/',
            'access' => 'required|in:analyze,advertise,manage',
        ], [], [
            'accountIds' => '广告账户',
            'businessId' => '目标 BM ID',
            'access' => '授权权限',
        ]);

        try {
            $results = $this->share->share($this->uid($request), $data['accountIds'], $data['businessId'], $data['access']);
        } catch (\Throwable $e) {
            return back()->with('error', Api::scrub($e->getMessage()));
        }

        $ok = count(array_filter($results, fn ($r) => in_array($r['status'], ['granted', 'existing'], true)));
        $pending = count(array_filter($results, fn ($r) => $r['status'] === 'pending'));

        return back()
            ->with('shareResults', $results)
            ->with($ok > 0 ? 'success' : 'error', "完成：成功 {$ok} 个，待审批 {$pending} 个，共 " . count($results) . ' 个');
    }

    // ---------------- 绑卡 ----------------

    public function cards(Request $request)
    {
        $uid = $this->uid($request);

        $status = trim((string) $request->query('status', ''));
        $keyword = trim((string) $request->query('keyword', ''));
        $perPage = (int) $request->query('perPage', 20);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;

        // 以广告户为主体，带出绑卡任务状态（Go 版绑卡页就是这个视角）
        $accounts = FbAdAccount::where('user_id', $uid)
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('account_id', 'like', "%{$keyword}%")
                ->orWhere('name', 'like', "%{$keyword}%")))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $bindings = FbCardBinding::where('user_id', $uid)
            ->whereIn('account_id', collect($accounts->items())->pluck('account_id')->all())
            ->get()
            ->keyBy('account_id');
        $cardIds = $bindings->pluck('card_id')->filter()->unique()->all();
        $cards = FbPayCard::whereIn('id', $cardIds)->get()->keyBy('id');

        $timezones = [['value' => 'Etc/GMT', 'label' => 'Etc/GMT (GMT+00:00)']];
        for ($i = 1; $i <= 12; $i++) {
            $timezones[] = ['value' => "Etc/GMT+{$i}", 'label' => "Etc/GMT+{$i} (GMT-" . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . ':00)'];
        }
        for ($i = 1; $i <= 14; $i++) {
            $timezones[] = ['value' => "Etc/GMT-{$i}", 'label' => "Etc/GMT-{$i} (GMT+" . str_pad((string) $i, 2, '0', STR_PAD_LEFT) . ':00)'];
        }

        return Inertia::render('Cards/Index', [
            'rows' => $accounts->through(function (FbAdAccount $a) use ($bindings, $cards) {
                $b = $bindings->get($a->account_id);

                return [
                    'id' => $a->id,
                    'accountId' => $a->account_id,
                    'name' => $a->name,
                    'cardMask' => $b && $cards->get($b->card_id) ? $cards->get($b->card_id)->card_no : '',
                    'last4' => $b?->expected_last4 ?? '',
                    'bindingTimezone' => $b?->target_timezone ?: $a->binding_timezone,
                    'timezoneName' => $a->timezone_name,
                    'status' => $b?->status ?? 'none',           // none|pending|binding|bound|failed
                    'bindingId' => $b?->id,
                    'attempts' => $b?->attempts ?? 0,
                    'error' => $b?->error_message ?? '',
                    'allocationBlocked' => (bool) $a->allocation_blocked,
                    'updatedAt' => $b?->updated_at?->format('Y-m-d H:i'),
                ];
            }),
            'timezones' => $timezones,
            'payWays' => FbPayWay::where('user_id', $uid)->orderBy('id')->get()->map(fn (FbPayWay $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'payCompany' => (string) $w->pay_company,
                'accountName' => (string) $w->account_name,
                'apiUrl' => (string) ($w->config()['api_url'] ?? ''),
                'appId' => (string) ($w->config()['app_id'] ?? ''),
                'sandbox' => (bool) ($w->config()['sandbox'] ?? false),
                'enabled' => $w->enabled,
                'hasSecret' => ! empty($w->config()['app_secret']),
            ]),
            'sessions' => FbCardSession::where('user_id', $uid)->orderByDesc('id')->get()->map(fn (FbCardSession $s) => [
                'id' => $s->id,
                'facebookId' => $s->facebook_id,
                'name' => $s->name,
                'enabled' => $s->enabled,
                'lastCheckedAt' => $s->last_checked_at?->format('Y-m-d H:i'),
            ]),
            'filters' => ['status' => $status, 'keyword' => $keyword, 'perPage' => $perPage],
        ]);
    }

    public function cardStart(Request $request)
    {
        $data = $request->validate([
            'accountIds' => 'required',
            'timezone' => 'nullable|string|max:64',
            'timezones' => 'nullable|array',
        ], [], ['accountIds' => '广告账户']);

        $raw = $data['accountIds'];
        $ids = is_array($raw)
            ? array_map('strval', $raw)
            : (preg_split('/[,，\s]+/', (string) $raw) ?: []);
        $ids = array_values(array_filter($ids, fn ($v) => $v !== ''));

        if (count($ids) === 0) {
            return back()->with('error', '请先勾选要绑卡的广告户');
        }

        try {
            $out = $this->cards->start($this->uid($request), $ids, count($ids), (string) ($data['timezone'] ?? ''));
        } catch (\Throwable $e) {
            return back()->with('error', Api::scrub($e->getMessage()));
        }

        $msg = '已派发 ' . count($out['dispatched']) . ' 个';
        if ($out['skipped']) {
            $msg .= '，跳过 ' . count($out['skipped']) . ' 个（' . $out['skipped'][0]['reason'] . '）';
        }
        return back()->with(count($out['dispatched']) > 0 ? 'success' : 'error', $msg);
    }

    /** 逐户保存绑卡时区 */
    public function cardTimezone(Request $request)
    {
        $data = $request->validate([
            'accountId' => 'required|string|max:64',
            'timezone' => 'nullable|string|max:64',
        ]);

        $uid = $this->uid($request);
        $tz = (string) ($data['timezone'] ?? '');

        FbAdAccount::where('user_id', $uid)
            ->where('account_id', $data['accountId'])
            ->update(['binding_timezone' => $tz]);

        FbCardBinding::where('user_id', $uid)
            ->where('account_id', $data['accountId'])
            ->update(['target_timezone' => $tz]);

        return response()->json(['ok' => true]);
    }

    public function cardRetry(Request $request)
    {
        $data = $request->validate(['bindingId' => 'required|integer']);
        try {
            $this->cards->retry($this->uid($request), (int) $data['bindingId']);
        } catch (\Throwable $e) {
            return back()->with('error', Api::scrub($e->getMessage()));
        }
        return back()->with('success', '已重置为待执行');
    }

    public function payWayStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'apiUrl' => 'required|string|max:200',
            'appId' => 'required|string|max:120',
            'appSecret' => 'required|string|max:200',
            'merchantId' => 'nullable|string|max:64',
            'publicKey' => 'nullable|string',
            'privateKeyFile' => 'nullable|string|max:300',
            'sandbox' => 'nullable|boolean',
            'payCompany' => 'nullable|string|max:60',
            'accountName' => 'nullable|string|max:120',
        ], [], [
            'apiUrl' => '接口地址',
            'appId' => 'App ID',
            'appSecret' => 'App Secret',
        ]);

        FbPayWay::create([
            'user_id' => $this->uid($request),
            'provider' => 'photonpay',
            'name' => $data['name'],
            'pay_company' => (string) ($data['payCompany'] ?? 'PhotonPay'),
            'account_name' => (string) ($data['accountName'] ?? ''),
            'enabled' => true,
            'payload' => FbPayWay::encodePayload([
                'status' => true,
                'api_url' => $data['apiUrl'],
                'app_id' => $data['appId'],
                'app_secret' => $data['appSecret'],
                'merchant_id' => (string) ($data['merchantId'] ?? ''),
                'public_key' => (string) ($data['publicKey'] ?? ''),
                'private_key_file' => (string) ($data['privateKeyFile'] ?? config('fbops.photon.private_key_file', '')),
                'sandbox' => (bool) ($data['sandbox'] ?? false),
            ]),
        ]);

        return back()->with('success', '支付方式已添加');
    }

    public function payWayDestroy(Request $request, int $id)
    {
        FbPayWay::where('user_id', $this->uid($request))->whereKey($id)->delete();
        return back()->with('success', '已删除');
    }

    public function payWayTest(Request $request, int $id)
    {
        $way = FbPayWay::where('user_id', $this->uid($request))->whereKey($id)->firstOrFail();
        $cfg = $way->config();
        $cfg['private_key_file'] = $cfg['private_key_file'] ?? config('fbops.photon.private_key_file', '');
        try {
            $client = new \App\Services\PhotonClient($cfg);
            $bins = $client->cardBins();
        } catch (\Throwable $e) {
            return back()->with('error', '测试失败：' . Api::scrub($e->getMessage()));
        }
        $available = count(array_filter($bins, fn ($b) => (int) ($b['remainingAvailableCard'] ?? 0) > 0));
        return back()->with('success', "连接正常：BIN 共 " . count($bins) . " 个，可用 {$available} 个");
    }

    // ---------------- 卡池 ----------------

    public function pool(Request $request)
    {
        $status = trim((string) $request->query('status', ''));
        $rows = FbPayCard::where('user_id', $this->uid($request))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return Inertia::render('Pool/Index', [
            'cards' => $rows->through(fn (FbPayCard $c) => [
                'id' => $c->id,
                'cardNo' => $c->card_no,
                'last4' => $c->last4,
                'scheme' => $c->scheme,
                'currency' => $c->currency,
                'status' => $c->status,
                'boundAt' => $c->bound_at?->format('Y-m-d H:i'),
                'createdAt' => $c->created_at?->format('Y-m-d H:i'),
            ]),
            'filters' => ['status' => $status],
        ]);
    }

    // ---------------- 验证码 ----------------

    public function sms(Request $request)
    {
        $cardNo = trim((string) $request->query('card_no', ''));
        $rows = FbCardSms::where('user_id', $this->uid($request))
            ->when($cardNo !== '', fn ($q) => $q->where('mask_card_no', 'like', "%{$cardNo}%"))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return Inertia::render('Sms/Index', [
            'items' => $rows->through(fn (FbCardSms $s) => [
                'id' => $s->id,
                'maskCardNo' => $s->mask_card_no,
                'cardId' => $s->card_id,
                'code' => $s->code,
                'merchantName' => $s->merchant_name,
                'currency' => $s->currency,
                'amount' => $s->amount,
                'isOtp' => $s->is_otp,
                'receivedAt' => $s->received_at?->format('Y-m-d H:i:s'),
            ]),
            'filters' => ['card_no' => $cardNo],
        ]);
    }

    // ---------------- 设置：插件密钥 ----------------

    public function settings(Request $request)
    {
        $uid = $this->uid($request);

        return Inertia::render('Settings/Api', [
            'workers' => FbCardWorker::where('user_id', $uid)->orderByDesc('id')->get()->map(fn (FbCardWorker $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'lastSeenAt' => $w->last_seen_at?->format('Y-m-d H:i'),
                'createdAt' => $w->created_at?->format('Y-m-d H:i'),
            ]),
            'newKey' => session('newWorkerKey'),
            'apiBase' => url('/'),
        ]);
    }

    public function keyStore(Request $request)
    {
        $plain = Str::random(64);
        $name = trim((string) $request->input('name', ''));
        FbCardWorker::create([
            'user_id' => $this->uid($request),
            'name' => mb_substr($name !== '' ? $name : '未命名', 0, 40),
            'key_hash' => hash('sha256', $plain),
        ]);

        return back()->with('newWorkerKey', $plain)->with('success', '新密钥已生成，只显示这一次');
    }
}