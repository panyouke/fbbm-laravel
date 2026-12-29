<?php

namespace App\Services;

class MetaApiException extends \RuntimeException
{
    public int $metaCode;
    public int $metaSubcode;
    public array $detail;

    public function __construct(string $message, int $code = 0, int $subcode = 0, array $detail = [])
    {
        parent::__construct($message);
        $this->metaCode = $code;
        $this->metaSubcode = $subcode;
        $this->detail = $detail;
    }

    /** 应用没有该接口调用资格 */
    public function isAppDenied(): bool
    {
        return $this->metaCode === 3;
    }

    /** 令牌失效 */
    public function isTokenInvalid(): bool
    {
        return in_array($this->metaCode, [190, 102], true);
    }
}