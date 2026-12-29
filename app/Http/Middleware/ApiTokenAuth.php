<?php

namespace App\Http\Middleware;

use App\Support\Api;
use Closure;
use Illuminate\Http\Request;

/**
 * 后台接口鉴权。
 * 用 X-Api-Token（或 Authorization: Bearer）匹配配置里的 token → user_id 映射，
 * 例如 .env 里：
 *   FBOPS_API_TOKENS="tok_a:1,tok_b:2"
 * 一个 token 对应一个 user_id，后续要接飞书登录/JWT 时只换这里。
 */
class ApiTokenAuth
{
    public function handle(Request $request, Closure $next)
    {
        $token = trim((string) $request->header('X-Api-Token', ''));
        if ($token === '') {
            $bearer = (string) $request->header('Authorization', '');
            if (stripos($bearer, 'Bearer ') === 0) {
                $token = trim(substr($bearer, 7));
            }
        }
        if ($token === '') {
            return Api::fail('未登录或缺少访问令牌', 7, 401);
        }

        $map = [];
        foreach (explode(',', (string) env('FBOPS_API_TOKENS', '')) as $pair) {
            $pair = trim($pair);
            if ($pair === '' || ! str_contains($pair, ':')) {
                continue;
            }
            [$t, $uid] = explode(':', $pair, 2);
            $map[trim($t)] = (int) trim($uid);
        }

        if (! isset($map[$token])) {
            return Api::fail('访问令牌无效', 7, 401);
        }

        $request->attributes->set('userId', $map[$token]);
        return $next($request);
    }
}