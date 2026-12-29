<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbCardBinding;
use App\Models\FbCardWorker;
use App\Models\FbPayCard;
use App\Services\CardBindingService;
use App\Support\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * 后台：绑卡任务管理。
 */
class CardBindingController extends Controller
{
    public function __construct(private CardBindingService $service)
    {
    }

    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('userId', 0);
    }

    /** GET /cardBindings */
    public function index(Request $request)
    {
        $query = FbCardBinding::query()->where('user_id', $this->userId($request));

        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        if ($account = trim((string) $request->query('accountId', ''))) {
            $query->where('account_id', preg_replace('/^act_/', '', $account));
        }

        $pageSize = min(max((int) $request->query('pageSize', 20), 1), 100);
        $rows = $query->orderByDesc('id')->paginate($pageSize);

        $cardIds = collect($rows->items())->pluck('card_id')->filter()->unique()->all();
        $cards = FbPayCard::query()->whereIn('id', $cardIds)->get()->keyBy('id');

        return Api::ok([
            'list' => collect($rows->items())->map(fn (FbCardBinding $b) => [
                'id' => $b->id,
                'accountId' => $b->account_id,
                'cardId' => $b->card_id,
                'last4' => $b->expected_last4,
                'status' => $b->status,
                'targetTimezone' => $b->target_timezone,
                'workerClient' => $b->worker_client,
                'attempts' => $b->attempts,
                'errorMessage' => $b->error_message,
                'boundAt' => $b->bound_at?->toIso8601String(),
                'handledAt' => $b->updated_at?->toIso8601String(),
                'cardMask' => $cards->get($b->card_id)?->card_no,
            ])->all(),
            'total' => $rows->total(),
            'page' => $rows->currentPage(),
            'pageSize' => $rows->perPage(),
        ]);
    }

    /** POST /cardBindings/start —— 批量开卡并派发 */
    public function start(Request $request)
    {
        $data = $request->validate([
            'accountIds' => 'required|array|min:1|max:100',
            'accountIds.*' => 'string',
            'limit' => 'nullable|integer|min:1|max:100',
            'timezone' => 'nullable|string|max:64',
        ]);

        $tz = (string) ($data['timezone'] ?? '');
        if (! CardBindingService::validTimezone($tz)) {
            return Api::fail('请选择有效的 Etc/GMT 时区');
        }

        try {
            $out = $this->service->start($this->userId($request), $data['accountIds'], (int) ($data['limit'] ?? 20), $tz);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok($out);
    }

    /** POST /cardBindings/reserve —— 用指定新卡预留一条绑卡任务 */
    public function reserve(Request $request)
    {
        $data = $request->validate([
            'accountId' => 'required|string',
            'cardId' => 'required|integer',
            'timezone' => 'nullable|string|max:64',
        ]);
        $tz = (string) ($data['timezone'] ?? '');
        if (! CardBindingService::validTimezone($tz)) {
            return Api::fail('请选择有效的 Etc/GMT 时区');
        }
        try {
            $binding = $this->service->reserve($this->userId($request), $data['accountId'], (int) $data['cardId'], $tz);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok(['bindingId' => (int) $binding->id]);
    }

    /** POST /cardBindings/retry */
    public function retry(Request $request)
    {
        $data = $request->validate(['bindingId' => 'required|integer']);
        try {
            $this->service->retry($this->userId($request), (int) $data['bindingId']);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok(['bindingId' => (int) $data['bindingId']]);
    }

    /** POST /cardBindings/timezone */
    public function timezone(Request $request)
    {
        $data = $request->validate([
            'accountId' => 'required|string',
            'timezone' => 'required|string|max:64',
        ]);
        try {
            $this->service->saveTimezone($this->userId($request), $data['accountId'], $data['timezone']);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok(['accountId' => $data['accountId'], 'timezone' => $data['timezone']]);
    }

    /** GET /cardPool */
    public function pool(Request $request)
    {
        $query = FbPayCard::query()->where('user_id', $this->userId($request));
        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        $pageSize = min(max((int) $request->query('pageSize', 20), 1), 100);
        $rows = $query->orderByDesc('id')->paginate($pageSize);

        return Api::ok([
            'list' => collect($rows->items())->map(fn (FbPayCard $c) => [
                'id' => $c->id,
                'cardNo' => $c->card_no,
                'last4' => $c->last4,
                'scheme' => $c->scheme,
                'currency' => $c->currency,
                'status' => $c->status,
                'boundAt' => $c->bound_at?->toIso8601String(),
                'createdAt' => $c->created_at?->toIso8601String(),
            ])->all(),
            'total' => $rows->total(),
            'page' => $rows->currentPage(),
            'pageSize' => $rows->perPage(),
        ]);
    }

    /** POST /cardBindings/workerKey —— 生成/轮换绑卡插件密钥 */
    public function workerKey(Request $request)
    {
        $userId = $this->userId($request);
        $plain = Str::random(64);
        FbCardWorker::create([
            'user_id' => $userId,
            'name' => mb_substr((string) $request->input('name', 'default'), 0, 40),
            'key_hash' => hash('sha256', $plain),
        ]);
        return Api::ok(['key' => $plain]);
    }

    /** GET /cardWorkers */
    public function workers(Request $request)
    {
        $rows = FbCardWorker::query()->where('user_id', $this->userId($request))->orderByDesc('id')->get();
        return Api::ok(collect($rows)->map(fn (FbCardWorker $w) => [
            'id' => $w->id,
            'name' => $w->name,
            'lastSeenAt' => $w->last_seen_at?->toIso8601String(),
            'createdAt' => $w->created_at?->toIso8601String(),
        ])->all());
    }
}