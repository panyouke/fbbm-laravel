<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbCardSession;
use App\Services\CardBindingService;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * 绑卡插件（card-binding）调用的接口。
 * 契约与 Go 版 /v1/card-bindings/* 一致：
 *  - pending 返回 data 为**数组**（插件按数组消费）
 *  - session 为 POST 上传登录态，返回 data.session_id
 */
class CardWorkerController extends Controller
{
    public function __construct(private CardBindingService $service)
    {
    }

    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('cardWorkerUser', 0);
    }

    /** GET pending —— 取一条待绑卡任务，返回数组（最多 1 条，避免多条被占住超时） */
    public function pending(Request $request)
    {
        try {
            $payload = $this->service->pending(
                $this->userId($request),
                (string) $request->attributes->get('cardWorkerClient', ''),
                trim((string) $request->header('X-Card-Bind-Capabilities', '')),
            );
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok($payload ? [$payload] : []);
    }

    /** GET timezone?bindingId= */
    public function timezone(Request $request)
    {
        $bindingId = (int) $request->query('bindingId', 0);
        if ($bindingId <= 0) {
            return Api::fail('缺少 bindingId');
        }
        try {
            $data = $this->service->workerTimezone($this->userId($request), $bindingId);
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok($data);
    }

    /** POST report */
    public function report(Request $request)
    {
        $data = $request->validate([
            'binding_id' => 'required|integer',
            'fb_account_id' => 'required|string',
            'last4' => 'required|string|size:4',
            'result' => 'required|in:bound,failed',
            'funding_source_id' => 'nullable|string|max:64',
            'message' => 'nullable|string|max:500',
        ]);

        try {
            $this->service->report(
                $this->userId($request),
                (int) $data['binding_id'],
                (string) $data['fb_account_id'],
                (string) $data['last4'],
                (string) $data['result'],
                (string) ($data['funding_source_id'] ?? ''),
                (string) ($data['message'] ?? ''),
            );
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        return Api::ok(['binding_id' => (int) $data['binding_id'], 'result' => $data['result']]);
    }

    /**
     * POST session —— 插件上传登录态 {fbid, cookie, fb_dtsg, name}
     * GET  session —— 读当前启用的会话（不带 cookie 明文）
     */
    public function session(Request $request)
    {
        $userId = $this->userId($request);

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'fbid' => 'required|string|max:64',
                'cookie' => 'required|string',
                'fb_dtsg' => 'nullable|string|max:200',
                'name' => 'nullable|string|max:60',
            ]);

            $cookie = (string) $data['cookie'];
            if (preg_match('/(?:^|;\s*)c_user=(\d+)/', $cookie, $m) && $m[1] !== (string) $data['fbid']) {
                return Api::fail('cookie 里的 c_user 与 fbid 不一致');
            }

            $session = FbCardSession::query()
                ->where('user_id', $userId)
                ->where('facebook_id', (string) $data['fbid'])
                ->first();

            $cred = $session ? $session->credentials() : [];
            $cred['cookie'] = $cookie;
            if (! empty($data['fb_dtsg'])) {
                $cred['fb_dtsg'] = $data['fb_dtsg'];
            }

            if ($session) {
                $session->credentials = FbCardSession::encodeCredentials($cred);
                $session->name = (string) ($data['name'] ?? $session->name);
                $session->enabled = true;
                $session->last_checked_at = now();
                $session->save();
            } else {
                $session = FbCardSession::create([
                    'user_id' => $userId,
                    'facebook_id' => (string) $data['fbid'],
                    'name' => (string) ($data['name'] ?? ('扩展-' . $data['fbid'])),
                    'credentials' => FbCardSession::encodeCredentials($cred),
                    'enabled' => true,
                    'last_checked_at' => now(),
                ]);
                // 同一账号只保留最新一条启用会话
                FbCardSession::query()
                    ->where('user_id', $userId)
                    ->where('id', '<>', $session->id)
                    ->update(['enabled' => false]);
            }

            return Api::ok(['session_id' => (int) $session->id]);
        }

        $session = FbCardSession::query()->where('user_id', $userId)->where('enabled', true)->first();
        if (! $session) {
            return Api::ok(null);
        }
        $cred = $session->credentials();
        return Api::ok([
            'session_id' => (int) $session->id,
            'fbid' => (string) $session->facebook_id,
            'name' => (string) $session->name,
            'hasCookie' => ! empty($cred['cookie']),
            'lastCheckedAt' => $session->last_checked_at?->toIso8601String(),
        ]);
    }
}