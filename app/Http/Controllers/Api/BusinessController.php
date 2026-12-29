<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbBusiness;
use App\Services\MetaGraphClient;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * BM 与广告账户同步：把 Meta 上真实存在的广告账户落到本地库，
 * 后续绑 BM / 绑卡都以本地记录为准。
 */
class BusinessController extends Controller
{
    public function __construct(private MetaGraphClient $meta)
    {
    }

    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('userId', 0);
    }

    /** GET /fbBusinesses */
    public function index(Request $request)
    {
        $rows = FbBusiness::query()->where('user_id', $this->userId($request))->orderByDesc('id')->get();
        return Api::ok(collect($rows)->map(fn (FbBusiness $b) => [
            'id' => $b->id,
            'businessId' => $b->business_id,
            'name' => $b->name,
            'kind' => $b->kind,
            'status' => $b->status,
            'hasToken' => $b->getAccessToken() !== '',
            'createdAt' => $b->created_at?->toIso8601String(),
        ])->all());
    }

    /** POST /fbBusinesses —— 新增一个 BM（带长期令牌） */
    public function store(Request $request)
    {
        $data = $request->validate([
            'businessId' => 'required|string|max:64',
            'name' => 'nullable|string|max:120',
            'kind' => 'nullable|in:parent,child',
            'accessToken' => 'required|string',
        ]);

        $business = FbBusiness::query()->firstOrNew([
            'user_id' => $this->userId($request),
            'business_id' => (string) $data['businessId'],
        ]);
        $business->name = (string) ($data['name'] ?? $business->name ?? '');
        $business->kind = (string) ($data['kind'] ?? $business->kind ?? 'parent');
        $business->setAccessToken((string) $data['accessToken']);
        $business->save();

        return Api::ok(['id' => $business->id, 'businessId' => $business->business_id]);
    }

    /** DELETE /fbBusinesses/{id} */
    public function destroy(Request $request, int $id)
    {
        $business = FbBusiness::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $business) {
            return Api::fail('BM 不存在');
        }
        $business->delete();
        return Api::ok(true);
    }

    /** POST /fbBusinesses/{id}/sync —— 同步该 BM 下所有广告账户 */
    public function sync(Request $request, int $id)
    {
        $userId = $this->userId($request);
        $business = FbBusiness::query()->where('user_id', $userId)->whereKey($id)->first();
        if (! $business) {
            return Api::fail('BM 不存在');
        }
        $token = $business->getAccessToken();
        if ($token === '') {
            return Api::fail('该 BM 没有可用令牌');
        }

        $bizId = (string) $business->business_id;
        $fields = 'id,account_id,name,account_status,disable_reason';
        $written = 0;
        $errors = [];

        foreach ([$bizId . '/owned_ad_accounts', $bizId . '/client_ad_accounts'] as $edge) {
            $after = '';
            $seen = [];
            try {
                do {
                    $query = ['fields' => $fields, 'limit' => 100];
                    if ($after !== '') {
                        $query['after'] = $after;
                    }
                    $res = $this->meta->get($token, $edge, $query);
                    foreach ((array) ($res['data'] ?? []) as $row) {
                        $accountId = (string) ($row['account_id'] ?? '');
                        $accountId = preg_replace('/^act_/', '', $accountId) ?? $accountId;
                        if ($accountId === '') {
                            continue;
                        }
                        \App\Models\FbAdAccount::query()->updateOrCreate(
                            ['user_id' => $userId, 'account_id' => $accountId],
                            [
                                'business_row_id' => $business->id,
                                'business_id' => $bizId,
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

        return Api::ok(['synced' => $written, 'errors' => $errors]);
    }
}