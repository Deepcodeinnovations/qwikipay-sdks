<?php
declare(strict_types=1);
require __DIR__ . '/../src/QwikiPay.php';

use QwikiPay\{Client, QwikiPayError};
use function QwikiPay\verify_webhook;

function check(bool $ok, string $what): void { if (!$ok) { fwrite(STDERR, "FAIL: $what\n"); exit(1); } echo "ok: $what\n"; }
function throws(callable $f): bool { try { $f(); return false; } catch (\Throwable) { return true; } }

$secret = 'whsec_test';
$body = '{"type":"charge.succeeded","data":{"id":"ch_1"}}';
$sign = fn (string $b, ?int $t = null) => 't=' . ($t ??= time()) . ',v1=' . hash_hmac('sha256', "$t.$b", $secret);
check(verify_webhook($body, $sign($body), $secret)['type'] === 'charge.succeeded', 'a signed webhook verifies');
check(throws(fn () => verify_webhook(str_replace('ch_1', 'ch_2', $body), $sign($body), $secret)), 'a changed body is refused');
check(throws(fn () => verify_webhook($body, $sign($body, time() - 600), $secret)), 'an old webhook is refused');
check(throws(fn () => new Client('qp_pk_test_x')), 'a public key is refused');

$port = 18000 + random_int(0, 999);
$server = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/fake_api.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(400000);
$qp = new Client('qp_sk_test_x', 'qp_biz_test_1', "http://127.0.0.1:$port");
try {
    $qp->createCharge(['reference' => 'ORDER-1', 'method' => ['type' => 'card', 'card_token' => 'ct_1']]);
    check(false, 'a failed charge throws');
} catch (QwikiPayError $e) {
    check($e->errorCode === 'payments_unavailable' && $e->chargeCreated === true && $e->chargeId === 'ch_9' && $e->requestId === 'req_abc',
        'errors say whether a charge exists');
}
$seen = json_decode(file_get_contents(sys_get_temp_dir() . '/qp_seen.json'), true);
check($seen['path'] === '/v1/charges' && $seen['business'] === 'qp_biz_test_1' && json_decode($seen['body'], true)['method']['card_token'] === 'ct_1',
    'the charge is sent with the business and the token');
check($qp->charge('ch_9')['status'] === 'successful', 'a charge is retrieved');
proc_terminate($server);
