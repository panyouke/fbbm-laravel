<?php

namespace App\Services;

use App\Support\Api;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * PhotonPay 开放接口客户端。
 * 对齐 Go 版 service/example/photon_client.go：
 *  - 取 token: POST {base}/oauth2/token/accessToken, Header Authorization: Basic base64(app_id/app_secret)
 *  - 业务请求: Header X-PD-TOKEN
 *  - 签名: body 的 MD5 digest 用 RSA 私钥 PKCS1v15 签名, base64 放 X-PD-SIGN
 *  - 成功判定: HTTP 200 且 code === "0000"
 */
class PhotonClient
{
    private string $base;
    private string $appId;
    private string $appSecret;
    private string $privateKeyFile;
    private string $token = '';

    public function __construct(array $cfg)
    {
        $this->base = rtrim((string) ($cfg['api_url'] ?? ''), '/');
        $this->appId = (string) ($cfg['app_id'] ?? '');
        $this->appSecret = (string) ($cfg['app_secret'] ?? '');
        $this->privateKeyFile = (string) ($cfg['private_key_file'] ?? config('fbops.photon.private_key_file', ''));

        if ($this->base === '') {
            $this->base = rtrim((string) config('fbops.photon.base', ''), '/');
        }
        if ($this->appId === '') {
            $this->appId = (string) config('fbops.photon.app_id', '');
            $this->appSecret = (string) config('fbops.photon.app_secret', '');
        }
        if ($this->base === '' || $this->appId === '' || $this->appSecret === '') {
            throw new \RuntimeException('PhotonPay 未配置（缺少 api_url / app_id / app_secret）');
        }
    }

    public function baseUrl(): string
    {
        return $this->base;
    }

    /** 取访问令牌（进程内缓存） */
    public function token(): string
    {
        if ($this->token !== '') {
            return $this->token;
        }
        $basic = base64_encode($this->appId . '/' . $this->appSecret);
        $resp = Http::withHeaders([
            'Authorization' => 'Basic ' . $basic,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->timeout(30)->withBody('{}', 'application/json')
            ->post($this->base . '/oauth2/token/accessToken');

        $json = $this->decode($resp, '/oauth2/token/accessToken');
        $token = (string) ($json['data']['token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('PhotonPay 未返回令牌');
        }
        $this->token = $token;
        return $this->token;
    }

    /**
     * 查询可用卡 BIN。
     * @return array<int,array>
     */
    public function cardBins(string $currency = 'USD', string $cardType = 'share'): array
    {
        $json = $this->request('GET', '/vcc/openApi/v4/getCardBin', [
            'cardCurrency' => $currency,
            'cardType' => $cardType,
            'cardFormFactor' => 'virtual_card',
        ]);
        return (array) ($json['data'] ?? []);
    }

    /**
     * 查询已审核通过的持卡人。
     * @return array<int,array>
     */
    public function cardholders(int $pageSize = 100): array
    {
        $json = $this->request('GET', '/vcc/openApi/v4/pagingVccCardholder', [
            'status' => 'normal',
            'pageIndex' => 1,
            'pageSize' => $pageSize,
        ]);
        return (array) ($json['data'] ?? []);
    }

    /**
     * 开共享卡。
     */
    public function openShared(array $payload): array
    {
        return $this->request('POST', '/vcc/openApi/v4/openCard', $payload);
    }

    /**
     * 取卡详情（卡号 / CVV / 有效期）。
     */
    public function cardDetail(string $cardId): array
    {
        $json = $this->request('GET', '/vcc/openApi/v4/getCvv', ['cardId' => $cardId]);
        return (array) ($json['data'] ?? []);
    }

    /**
     * 分页查卡。
     */
    public function pagingCards(int $pageSize = 50, int $pageIndex = 1): array
    {
        $json = $this->request('GET', '/vcc/openApi/v4/pagingVccCard', [
            'pageIndex' => $pageIndex,
            'pageSize' => $pageSize,
        ]);
        return (array) ($json['data'] ?? []);
    }

    private function request(string $method, string $path, array $data = []): array
    {
        $url = $this->base . $path;
        $headers = [
            'X-PD-TOKEN' => $this->token(),
            'Accept' => 'application/json',
        ];

        if ($method === 'GET') {
            $resp = Http::withHeaders($headers)->timeout(40)->get($url, $data);
        } else {
            $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers['Content-Type'] = 'application/json';
            $headers['X-PD-SIGN'] = $this->sign($body);
            $resp = Http::withHeaders($headers)->timeout(40)->withBody($body, 'application/json')->post($url);
        }

        return $this->decode($resp, $path);
    }

    /** body → MD5 digest → RSA(PKCS1v15) 签名 → base64 */
    public function sign(string $body): string
    {
        if ($this->privateKeyFile === '' || ! is_file($this->privateKeyFile)) {
            throw new \RuntimeException('未配置 PhotonPay 私钥文件（PHOTONPAY_PRIVATE_KEY_FILE）');
        }
        $pem = (string) file_get_contents($this->privateKeyFile);
        $key = openssl_pkey_get_private($pem);
        if ($key === false) {
            throw new \RuntimeException('PhotonPay 私钥无法解析');
        }
        $digest = md5($body, true);
        $sig = '';
        if (! openssl_sign($digest, $sig, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('PhotonPay 请求签名失败');
        }
        return base64_encode($sig);
    }

    private function decode(Response $resp, string $path): array
    {
        $text = $resp->body();
        $json = json_decode($text, true);
        if (! is_array($json)) {
            throw new \RuntimeException(Api::scrub("PhotonPay {$path} 返回非 JSON（HTTP {$resp->status()}）"));
        }
        $code = (string) ($json['code'] ?? '');
        if ($resp->status() !== 200 || $code !== '0000') {
            $msg = (string) ($json['message'] ?? $json['msg'] ?? ('HTTP ' . $resp->status()));
            throw new \RuntimeException(Api::scrub("PhotonPay {$path} 失败：{$msg}"));
        }
        return $json;
    }
}