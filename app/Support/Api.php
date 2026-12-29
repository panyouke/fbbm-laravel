<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * 与现有 Go 后端（gin-vue-admin）保持一致的响应包：
 * {"code":0,"data":...,"msg":"success"}
 */
class Api
{
    public const OK = 0;
    public const FAIL = 7;

    public static function ok($data = null, string $msg = 'success'): JsonResponse
    {
        return response()->json(['code' => self::OK, 'data' => $data, 'msg' => $msg]);
    }

    public static function fail(string $msg, int $code = self::FAIL, int $status = 200): JsonResponse
    {
        return response()->json(['code' => $code, 'data' => null, 'msg' => $msg], $status);
    }

    /** 把 token 之类的敏感串从错误文案里抹掉 */
    public static function scrub(string $text): string
    {
        $text = preg_replace('/access_token=[^&\s]+/', 'access_token=[已隐藏]', $text) ?? $text;
        $text = preg_replace('/EAA[A-Za-z0-9]{10,}/', '[已隐藏]', $text) ?? $text;
        return $text;
    }
}