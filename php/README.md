# qwikipay/qwikipay-php

```php
$qp = new QwikiPay\Client(getenv('QWIKIPAY_SECRET_KEY'), 'qp_biz_test_...');
$charge = $qp->createCharge(['reference' => $orderId, 'amount' => '50000', 'currency' => 'UGX',
    'customer' => ['email' => 'joan@example.com', 'name' => 'Joan'],
    'method' => ['type' => 'card', 'card_token' => $token]]);
$paid = $qp->charge($charge['id'])['status'] === 'successful'; // only this decides

$event = QwikiPay\verify_webhook(file_get_contents('php://input'), $_SERVER['HTTP_QWIKIPAY_SIGNATURE'], getenv('QWIKIPAY_WEBHOOK_SECRET'));
```
