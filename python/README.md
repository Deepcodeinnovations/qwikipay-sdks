# qwikipay (Python)

```python
from qwikipay import Client, QwikiPayError, verify_webhook

qp = Client("qp_sk_test_...", business="qp_biz_test_...")
charge = qp.charges.create(reference=order_id, amount="50000", currency="UGX",
                           customer={"email": "joan@example.com", "name": "Joan"},
                           method={"type": "card", "card_token": token_from_the_browser})
paid = qp.charges.retrieve(charge["id"])["status"] == "successful"   # only this decides

event = verify_webhook(request.body, request.headers["QwikiPay-Signature"], webhook_secret)
```
