<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FbCardSms;
use App\Models\FbPayWay;
use App\Support\Api;
use Illuminate\Http\Request;

/**
 * PhotonPay 短信 / OTP 回调。
 * 对齐 Go 版 api/v1/example/fb_card_sms.go：
 *  - Header X-PD-SIGN，用支付方式里存的 public_key 做 RSA PKCS1v15 + MD5 验签（对原始 body 字节）
 *  - X-PD-NOTIFICATION-CATAGORY / X-PD-NOTIFICATION-TYPE 决定字段：
 *      otp/issuing_otp                                       → cardKey, otp
 *      issuing/paypal_facebook_verify_code_webhook           → cardId, otpCode
 *  - event_key = sha256(category + ":" + kind + ":" + body)，幂等
 */
class PhotonWebhookController extends Controller
{
    public function sms(Request $request)
    {
        $raw = $request->getContent();
        $signature = (string) $request->header('X-PD-SIGN', '');
        if ($raw === '' || $signature === '') {
            return Api::fail('缺少签名或请求体', 7, 422);
        }
        $sig = base64_decode($signature, true);
        if ($sig === false) {
            return Api::fail('签名格式无效', 7, 422);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return Api::fail('请求体不是合法 JSON', 7, 422);
        }

        $category = strtolower(trim((string) $request->header('X-PD-NOTIFICATION-CATOGORY', $request->header('X-PD-NOTIFICATION-CATAGORY', ''))));
        $kind = strtolower(trim((string) $request->header('X-PD-NOTIFICATION-TYPE', '')));
        $key = $category . '/' . $kind;
        $allowed = ['otp/issuing_otp', 'issuing/paypal_facebook_verify_code_webhook'];
        if (! in_array($key, $allowed, true)) {
            return Api::fail('不支持的通知类型：' . $key, 7, 422);
        }

        $memberNo = (string) ($payload['memberNo'] ?? $payload['member_no'] ?? '');
        $owner = null;
        foreach (FbPayWay::query()->orderBy('id')->get() as $way) {
            $cfg = $way->config();
            $publicKey = (string) ($cfg['public_key'] ?? '');
            if ($publicKey === '') {
                continue;
            }
            if ($memberNo !== '' && (string) ($cfg['merchant_id'] ?? '') !== '' && $memberNo !== (string) $cfg['merchant_id']) {
                continue;
            }
            $pem = $publicKey;
            if (! str_contains($pem, 'BEGIN')) {
                $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($pem, 64, "\n") . "-----END PUBLIC KEY-----\n";
            }
            $pub = openssl_pkey_get_public($pem);
            if ($pub === false) {
                continue;
            }
            if (openssl_verify($raw, $sig, $pub, OPENSSL_ALGO_MD5) === 1) {
                $owner = $way;
                break;
            }
        }

        if (! $owner) {
            return Api::fail('验签失败', 7, 401);
        }

        $eventKey = hash('sha256', $category . ':' . $kind . ':' . $raw);
        $isOtp = $kind === 'issuing_otp';
        $code = $isOtp ? (string) ($payload['otp'] ?? '') : (string) ($payload['otpCode'] ?? '');
        $cardId = $isOtp ? (string) ($payload['cardKey'] ?? '') : (string) ($payload['cardId'] ?? '');
        if ($code === '') {
            return Api::fail('通知里没有验证码', 7, 422);
        }

        FbCardSms::query()->firstOrCreate(
            ['event_key' => $eventKey],
            [
                'user_id' => $owner->user_id,
                'pay_way_id' => $owner->id,
                'member_no' => $memberNo,
                'card_id' => $cardId,
                'mask_card_no' => (string) ($payload['maskCardNo'] ?? $payload['cardNo'] ?? ''),
                'currency' => (string) ($payload['currency'] ?? 'USD'),
                'amount' => (string) ($payload['amount'] ?? '0.00'),
                'merchant_name' => (string) ($payload['merchantName'] ?? ''),
                'code' => $code,
                'card_type' => (string) ($payload['cardType'] ?? ''),
                'is_otp' => $isOtp,
                'received_at' => now(),
            ]
        );

        return Api::ok(['eventKey' => $eventKey]);
    }

    /** GET /cardSMS —— 后台查验证码 */
    public function list(Request $request)
    {
        $userId = (int) $request->attributes->get('userId', 0);
        $query = FbCardSms::query()->where('user_id', $userId);

        if ($payWayId = (int) $request->query('payWayId', 0)) {
            $query->where('pay_way_id', $payWayId);
        }
        if ($cardNo = trim((string) $request->query('card_no', ''))) {
            $query->where('mask_card_no', 'like', "%{$cardNo}%");
        }
        if ($start = trim((string) $request->query('start_time', ''))) {
            $query->where('received_at', '>=', $start);
        }
        if ($end = trim((string) $request->query('end_time', ''))) {
            $query->where('received_at', '<=', $end);
        }

        $pageSize = min(max((int) $request->query('pageSize', 20), 1), 100);
        $rows = $query->orderByDesc('id')->paginate($pageSize);

        return Api::ok([
            'list' => collect($rows->items())->map(fn (FbCardSms $s) => [
                'id' => $s->id,
                'payWayId' => $s->pay_way_id,
                'cardId' => $s->card_id,
                'maskCardNo' => $s->mask_card_no,
                'currency' => $s->currency,
                'amount' => $s->amount,
                'merchantName' => $s->merchant_name,
                'code' => $s->code,
                'cardType' => $s->card_type,
                'isOtp' => $s->is_otp,
                'receivedAt' => $s->received_at?->toIso8601String(),
            ])->all(),
            'total' => $rows->total(),
            'page' => $rows->currentPage(),
            'pageSize' => $rows->perPage(),
        ]);
    }
}