<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbPayWay;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * PhotonPay 支付方式管理（凭证加密存储）。
 * payload 字段：api_url / app_id / app_secret / merchant_id / public_key / private_key_file / sandbox
 */
class PayWayController extends Controller
{
    private function userId(Request $request): int
    {
        return (int) $request->attributes->get('userId', 0);
    }

    public function index(Request $request)
    {
        $rows = FbPayWay::query()->where('user_id', $this->userId($request))->orderBy('id')->get();
        return Api::ok(collect($rows)->map(function (FbPayWay $w) {
            $cfg = $w->config();
            return [
                'id' => $w->id,
                'name' => $w->name,
                'enabled' => $w->enabled,
                'apiUrl' => $cfg['api_url'] ?? '',
                'appId' => $cfg['app_id'] ?? '',
                'merchantId' => $cfg['merchant_id'] ?? '',
                'sandbox' => (bool) ($cfg['sandbox'] ?? false),
                'hasSecret' => ! empty($cfg['app_secret']),
                'hasPublicKey' => ! empty($cfg['public_key']),
                'createdAt' => $w->created_at?->toIso8601String(),
            ];
        })->all());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'apiUrl' => 'required|string|max:200',
            'appId' => 'required|string|max:120',
            'appSecret' => 'required|string|max:200',
            'merchantId' => 'nullable|string|max:64',
            'publicKey' => 'nullable|string',
            'privateKeyFile' => 'nullable|string|max:300',
            'sandbox' => 'nullable|boolean',
            'enabled' => 'nullable|boolean',
        ]);

        $payload = [
            'status' => true,
            'api_url' => $data['apiUrl'],
            'app_id' => $data['appId'],
            'app_secret' => $data['appSecret'],
            'merchant_id' => (string) ($data['merchantId'] ?? ''),
            'public_key' => (string) ($data['publicKey'] ?? ''),
            'private_key_file' => (string) ($data['privateKeyFile'] ?? config('fbops.photon.private_key_file', '')),
            'sandbox' => (bool) ($data['sandbox'] ?? false),
        ];

        $way = FbPayWay::create([
            'user_id' => $this->userId($request),
            'name' => $data['name'],
            'payload' => FbPayWay::encodePayload($payload),
            'enabled' => (bool) ($data['enabled'] ?? true),
        ]);

        return Api::ok(['id' => $way->id]);
    }

    public function update(Request $request, int $id)
    {
        $way = FbPayWay::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $way) {
            return Api::fail('支付方式不存在');
        }
        $data = $request->validate([
            'name' => 'nullable|string|max:60',
            'enabled' => 'nullable|boolean',
            'apiUrl' => 'nullable|string|max:200',
            'appId' => 'nullable|string|max:120',
            'appSecret' => 'nullable|string|max:200',
            'merchantId' => 'nullable|string|max:64',
            'publicKey' => 'nullable|string',
            'privateKeyFile' => 'nullable|string|max:300',
            'sandbox' => 'nullable|boolean',
        ]);

        $payload = $way->config();
        foreach ([
            'apiUrl' => 'api_url',
            'appId' => 'app_id',
            'appSecret' => 'app_secret',
            'merchantId' => 'merchant_id',
            'publicKey' => 'public_key',
            'privateKeyFile' => 'private_key_file',
            'sandbox' => 'sandbox',
        ] as $in => $out) {
            if ($request->has($in) && $data[$in] !== null && $data[$in] !== '') {
                $payload[$out] = $data[$in];
            }
        }

        if (isset($data['name'])) {
            $way->name = $data['name'];
        }
        if (isset($data['enabled'])) {
            $way->enabled = (bool) $data['enabled'];
        }
        $way->payload = FbPayWay::encodePayload($payload);
        $way->save();

        return Api::ok(['id' => $way->id]);
    }

    public function destroy(Request $request, int $id)
    {
        $way = FbPayWay::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $way) {
            return Api::fail('支付方式不存在');
        }
        $way->delete();
        return Api::ok(true);
    }

    /** POST /payWays/{id}/test —— 校验凭证能否取到卡 BIN */
    public function test(Request $request, int $id)
    {
        $way = FbPayWay::query()->where('user_id', $this->userId($request))->whereKey($id)->first();
        if (! $way) {
            return Api::fail('支付方式不存在');
        }
        $cfg = $way->config();
        $cfg['private_key_file'] = $cfg['private_key_file'] ?? config('fbops.photon.private_key_file', '');
        try {
            $client = new \App\Services\PhotonClient($cfg);
            $bins = $client->cardBins();
        } catch (\Throwable $e) {
            return Api::fail(Api::scrub($e->getMessage()));
        }
        $available = array_values(array_filter($bins, fn ($b) => (int) ($b['remainingAvailableCard'] ?? 0) > 0));
        return Api::ok(['ok' => true, 'bins' => count($bins), 'availableBins' => count($available)]);
    }
}