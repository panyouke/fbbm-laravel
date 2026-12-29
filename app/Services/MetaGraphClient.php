<?php

namespace App\Services;

use App\Support\Api;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta Graph API 客户端。
 * 对齐 Go 版 facebookRequest / facebookEndpoint：
 *  - token 走 Authorization: Bearer，不放 URL
 *  - 网络层错误重试（默认 3 次），写接口（开业务/开广告户/授权）只 1 次
 *  - 错误文案里抹掉 token
 */
class MetaGraphClient
{
    private string $base;
    private string $version;
    private int $timeout;
    private int $maxAttempts;

    public function __construct()
    {
        $this->base = rtrim((string) config('fbops.meta.base', 'https://graph.facebook.com'), '/');
        $this->version = (string) config('fbops.meta.version', 'v22.0') ?: 'v22.0';
        $this->timeout = (int) config('fbops.meta.timeout', 25);
        $this->maxAttempts = max(1, (int) config('fbops.meta.max_attempts', 3));
    }

    public function endpoint(string $path): string
    {
        $path = ltrim($path, '/');
        if (! str_starts_with($path, $this->version . '/')) {
            $path = $this->version . '/' . $path;
        }
        return $this->base . '/' . $path;
    }

    public function get(string $token, string $path, array $query = []): array
    {
        return $this->request('GET', $token, $path, $query, null);
    }

    public function post(string $token, string $path, array $body = []): array
    {
        return $this->request('POST', $token, $path, [], $body);
    }

    /**
     * @return array 解码后的 JSON
     * @throws \RuntimeException 带可读中文错误
     */
    public function request(string $method, string $token, string $path, array $query = [], ?array $body = null): array
    {
        if (trim($token) === '') {
            throw new \RuntimeException('缺少 Meta 访问令牌');
        }

        // 写接口只重试 0 次
        $isWrite = $method !== 'GET';
        $attempts = $isWrite ? 1 : $this->maxAttempts;

        $url = $this->endpoint($path);
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ];

        $lastError = null;
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $client = Http::withHeaders($headers)->timeout($this->timeout);
                $proxy = (string) config('fbops.meta.proxy', '');
                if ($proxy !== '') {
                    $client = $client->withOptions(['proxy' => $proxy]);
                }

                /** @var Response $resp */
                $resp = $method === 'GET'
                    ? $client->get($url, $query)
                    : $client->asJson()->post($url . ($query ? '?' . http_build_query($query) : ''), $body ?? []);

                $json = json_decode($resp->body(), true);
                if (! is_array($json)) {
                    $lastError = new \RuntimeException(Api::scrub("Meta 返回非 JSON（HTTP {$resp->status()}）"));
                    if (! $resp->serverError() && $resp->status() < 500) {
                        break;
                    }
                    continue;
                }

                if (isset($json['error'])) {
                    $err = (array) $json['error'];
                    $msg = (string) ($err['error_user_msg'] ?? $err['message'] ?? '未知错误');
                    $code = (int) ($err['code'] ?? 0);
                    $sub = (int) ($err['error_subcode'] ?? 0);
                    $text = Api::scrub("Meta 错误（code {$code}" . ($sub ? "/{$sub}" : '') . "）：{$msg}");
                    throw new MetaApiException($text, $code, $sub, $err);
                }

                return $json;
            } catch (MetaApiException $e) {
                throw $e;
            } catch (ConnectionException $e) {
                $lastError = new \RuntimeException(Api::scrub('Meta 网络连接失败：' . $e->getMessage()));
            } catch (\Throwable $e) {
                $lastError = new \RuntimeException(Api::scrub($e->getMessage()));
            }

            if ($i < $attempts) {
                usleep(300000 * $i);
            }
        }

        throw $lastError ?: new \RuntimeException('Meta 请求失败');
    }
}