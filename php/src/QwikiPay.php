<?php
// QwikiPay for PHP servers (8.1+). Needs only the curl extension.
// Only a GET decides that something is paid: charge($id) or payment($reference), never a redirect.
declare(strict_types=1);

namespace QwikiPay;

/** An answer with an error. $chargeCreated says whether a charge exists anyway: check it before trying again. */
final class QwikiPayError extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $requestId = null,
        public readonly ?bool $chargeCreated = null,
        public readonly ?string $chargeId = null,
        public readonly array $error = [],
    ) {
        parent::__construct($message !== '' ? $message : "HTTP $status");
    }
}

final class Client
{
    private string $api;

    public function __construct(private string $secretKey, private ?string $business = null, string $api = 'https://api.qwikipay.com')
    {
        if (!str_starts_with($secretKey, 'qp_sk_')) {
            throw new \InvalidArgumentException('Use your secret key (qp_sk_...) on your server.');
        }
        $this->api = rtrim($api, '/');
    }

    /** The reference is the idempotency key: sending the same order again returns the same charge. */
    public function createCharge(array $charge): array { return $this->request('POST', '/charges', $charge); }
    public function authorize(string $chargeId, ?string $pin = null, ?string $otp = null): array
    {
        return $this->request('POST', "/charges/$chargeId/authorize", array_filter(['pin' => $pin, 'otp' => $otp]));
    }
    public function charge(string $chargeId): array { return $this->request('GET', "/charges/$chargeId"); }
    public function createPayment(array $payment, string $idempotencyKey): array
    {
        return $this->request('POST', '/payments', $payment, ["Idempotency-Key: $idempotencyKey"]);
    }
    public function payment(string $reference): array { return $this->request('GET', '/payments/' . rawurlencode($reference)); }
    public function account(): array { return $this->request('GET', '/account'); }
    public function balance(): array { return $this->request('GET', '/balance'); }
    public function rates(): array { return $this->request('GET', '/rates'); }
    public function convert(string $amount, string $currency): array
    {
        return $this->request('GET', '/convert?' . http_build_query(['amount' => $amount, 'currency' => $currency]));
    }

    public function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $sent = ["Authorization: Bearer {$this->secretKey}", 'Accept: application/json', ...$headers];
        if ($this->business) $sent[] = "QwikiPay-Business: {$this->business}";
        $requestId = null;
        $curl = curl_init("{$this->api}/v1$path");
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$requestId) {
                if (stripos($line, 'qwikipay-request-id:') === 0) $requestId = trim(substr($line, 20));
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            $sent[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        curl_setopt($curl, CURLOPT_HTTPHEADER, $sent);
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($raw === false) {
            throw new QwikiPayError(0, 'network_error', curl_error($curl));
        }
        $answer = json_decode((string) $raw, true) ?: [];
        if ($status >= 400) {
            $e = $answer['error'] ?? [];
            throw new QwikiPayError($status, $e['code'] ?? 'error', $e['message'] ?? '', $e['request_id'] ?? $requestId,
                $e['charge_created'] ?? null, $e['charge_id'] ?? null, $e);
        }
        return $answer;
    }
}

/**
 * The event, if QwikiPay signed this exact body in the last $tolerance seconds. Pass file_get_contents('php://input'),
 * before any json_decode: re-encoding changes the bytes and the signature no longer matches.
 */
function verify_webhook(string $rawBody, string $header, string $secret, int $tolerance = 300): array
{
    $parts = [];
    foreach (explode(',', $header) as $part) {
        [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
        $parts[$k] = $v;
    }
    if (!ctype_digit($parts['t'] ?? '') || ($parts['v1'] ?? '') === '') {
        throw new \UnexpectedValueException('Missing or malformed QwikiPay-Signature header.');
    }
    if (abs(time() - (int) $parts['t']) > $tolerance) {
        throw new \UnexpectedValueException('Webhook timestamp is too old.');
    }
    if (!hash_equals(hash_hmac('sha256', $parts['t'] . '.' . $rawBody, $secret), $parts['v1'])) {
        throw new \UnexpectedValueException("Webhook signature doesn't match.");
    }
    return json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
}
