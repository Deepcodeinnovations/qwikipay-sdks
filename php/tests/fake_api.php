<?php
// php -S router for the test: a POST fails after a charge was made, a GET finds it paid.
header('QwikiPay-Request-Id: req_abc');
file_put_contents(sys_get_temp_dir() . '/qp_seen.json', json_encode([
    'path' => $_SERVER['REQUEST_URI'], 'business' => $_SERVER['HTTP_QWIKIPAY_BUSINESS'] ?? null, 'body' => file_get_contents('php://input')]));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(502);
    echo json_encode(['error' => ['code' => 'payments_unavailable', 'message' => 'Slow', 'charge_created' => true, 'charge_id' => 'ch_9']]);
} else {
    echo json_encode(['id' => 'ch_9', 'status' => 'successful']);
}
