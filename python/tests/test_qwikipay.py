import hashlib
import hmac
import json
import threading
import time
from http.server import BaseHTTPRequestHandler, HTTPServer

import pytest

from qwikipay import Client, QwikiPayError, verify_webhook

SECRET = "whsec_test"


def signed(body: bytes, t: int | None = None) -> str:
    t = t or int(time.time())
    return f"t={t},v1=" + hmac.new(SECRET.encode(), f"{t}.".encode() + body, hashlib.sha256).hexdigest()


def test_webhooks_verify_only_the_exact_body():
    body = b'{"type":"charge.succeeded","data":{"id":"ch_1"}}'
    assert verify_webhook(body, signed(body), SECRET)["type"] == "charge.succeeded"
    with pytest.raises(ValueError):
        verify_webhook(body.replace(b"ch_1", b"ch_2"), signed(body), SECRET)
    with pytest.raises(ValueError):
        verify_webhook(body, signed(body, int(time.time()) - 600), SECRET)


@pytest.fixture
def api():
    seen = []

    class Fake(BaseHTTPRequestHandler):
        def do_POST(self):
            seen.append((self.path, {k.lower(): v for k, v in self.headers.items()}, json.loads(self.rfile.read(int(self.headers["Content-Length"])))))
            self.answer(502, {"error": {"code": "payments_unavailable", "message": "Slow", "charge_created": True, "charge_id": "ch_9"}})

        def do_GET(self):
            seen.append((self.path, {k.lower(): v for k, v in self.headers.items()}, None))
            self.answer(200, {"id": "ch_9", "status": "successful"})

        def answer(self, status, payload):
            self.send_response(status)
            self.send_header("QwikiPay-Request-Id", "req_abc")
            self.end_headers()
            self.wfile.write(json.dumps(payload).encode())

        def log_message(self, *_):
            pass
    server = HTTPServer(("127.0.0.1", 0), Fake)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    yield f"http://127.0.0.1:{server.server_port}", seen
    server.shutdown()


def test_errors_say_whether_a_charge_exists(api):
    url, seen = api
    qp = Client("qp_sk_test_x", business="qp_biz_test_1", api=url)
    with pytest.raises(QwikiPayError) as e:
        qp.charges.create(reference="ORDER-1", amount="1000", currency="KES", customer={}, method={"type": "card", "card_token": "ct_1"})
    assert (e.value.code, e.value.charge_created, e.value.charge_id, e.value.request_id) == ("payments_unavailable", True, "ch_9", "req_abc")
    assert qp.charges.retrieve("ch_9")["status"] == "successful"
    path, headers, body = seen[0]
    assert path == "/v1/charges" and headers["authorization"] == "Bearer qp_sk_test_x" and headers["qwikipay-business"] == "qp_biz_test_1"
    assert body["method"]["card_token"] == "ct_1"


def test_a_public_key_is_refused():
    with pytest.raises(ValueError):
        Client("qp_pk_test_x")
