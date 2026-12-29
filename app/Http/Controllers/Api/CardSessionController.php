<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbCardSession;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * 绑卡会话：保存 Facebook 登录态（cookie 加密），绑卡插件执行前必须有启用会话。
 */
class CardSessionController extends Controller
{
    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('userId', 0);
    }

    public function index(Request $request)
    {
        $rows = FbCardSession::query()->where('user_id', $this->userId($request))->orderByDesc('id')->get();
        return Api::ok(collect($rows)->map(fn (FbCardSession $s) => [
            'id' => $s->id,
            'facebookId' => $s->facebook_id,
            'name' => $s->name,
            'enabled' => $s->enabled,
            'lastCheckedAt' => $s->last_checked_at?->toIso8601String(),
            'lastError' => $s->last_error,
            'createdAt' => $s->created_at?->toIso8601String(),
        ])->all());
    }

    /** POST /cardSessions  {facebookId, name, cookie, userAgent, enabled} */
    public function store(Request $request)
    {
        $data = $request->validate([
            'facebookId' => 'required|string|max:64',
            'name' => 'nullable|string|max:60',
            'cookie' => 'required|string',
            'userAgent' => 'nullable|string|max:300',
            'enabled' => 'nullable|boolean',
        ]);

        // cookie 里必须带 c_user，且与 facebookId 一致，避免把别人号绑进来
        $cookie = (string) $data['cookie'];
        if (preg_match('/(?:^|;\s*)c_user=(\d+)/', $cookie, $m)) {
            if ($m[1] !== (string) $data['facebookId']) {
                return Api::fail('cookie 里的 c_user 与填写的 Facebook ID 不一致');
            }
        } else {
            return Api::fail('cookie 里没有 c_user，无法确认登录身份');
        }

        $session = FbCardSession::create([
            'user_id' => $this->userId($request),
            'facebook_id' => (string) $data['facebookId'],
            'name' => (string) ($data['name'] ?? ''),
            'credentials' => FbCardSession::encodeCredentials([
                'cookie' => $cookie,
                'userAgent' => (string) ($data['userAgent'] ?? ''),
            ]),
            'enabled' => (bool) ($data['enabled'] ?? true),
        ]);

        return Api::ok(['id' => $session->id]);
    }

    public function update(Request $request, int $id)
    {
        $session = FbCardSession::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $session) {
            return Api::fail('会话不存在');
        }
        $data = $request->validate([
            'name' => 'nullable|string|max:60',
            'cookie' => 'nullable|string',
            'userAgent' => 'nullable|string|max:300',
            'enabled' => 'nullable|boolean',
        ]);

        if (isset($data['name'])) {
            $session->name = $data['name'];
        }
        if (isset($data['enabled'])) {
            $session->enabled = (bool) $data['enabled'];
        }
        if (! empty($data['cookie'])) {
            if (preg_match('/(?:^|;\s*)c_user=(\d+)/', $data['cookie'], $m) && $m[1] !== (string) $session->facebook_id) {
                return Api::fail('cookie 里的 c_user 与记录的 Facebook ID 不一致');
            }
            $cred = $session->credentials();
            $cred['cookie'] = $data['cookie'];
            if (! empty($data['userAgent'])) {
                $cred['userAgent'] = $data['userAgent'];
            }
            $session->credentials = FbCardSession::encodeCredentials($cred);
        }
        $session->save();

        return Api::ok(['id' => $session->id]);
    }

    public function destroy(Request $request, int $id)
    {
        $session = FbCardSession::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $session) {
            return Api::fail('会话不存在');
        }
        $session->delete();
        return Api::ok(true);
    }
}