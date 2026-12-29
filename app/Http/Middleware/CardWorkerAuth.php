<?php

namespace App\Http\Middleware;

use App\Models\FbCardWorker;
use App\Support\Api;
use Closure;
use Illuminate\Http\Request;

/**
 * 绑卡插件（card-binding）鉴权：Header X-Card-Bind-Key（64 位 hex），
 * 库里只存 sha256(key)。
 */
class CardWorkerAuth
{
    public function handle(Request $request, Closure $next)
    {
        $key = trim((string) $request->header('X-Card-Bind-Key', ''));
        if ($key === '') {
            return Api::fail('缺少 X-Card-Bind-Key', 7, 401);
        }

        $worker = FbCardWorker::query()->where('key_hash', hash('sha256', $key))->first();
        if (! $worker) {
            return Api::fail('绑卡密钥无效', 7, 401);
        }

        $worker->last_seen_at = now();
        $worker->save();

        $request->attributes->set('cardWorkerUser', (int) $worker->user_id);
        $request->attributes->set('cardWorkerClient', mb_substr(trim((string) $request->header('X-Card-Bind-Client', '')), 0, 80));

        return $next($request);
    }
}