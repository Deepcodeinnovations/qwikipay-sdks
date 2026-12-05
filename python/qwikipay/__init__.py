"""QwikiPay for Python servers. Standard library only.

    qp = Client(secret_key, business="qp_biz_test_...")
    charge = qp.charges.create(reference=order.id, amount="50000", currency="UGX",
                               customer={"email": ..., "name": ...}, method={"type": "card", "card_token": token})

Only a GET decides that something is paid: charges.retrieve(id) or payments.retrieve(reference), never a redirect.
"""
import hashlib
import hmac
import json
import time
import urllib.error
import urllib.parse
import urllib.request

__all__ = ["Client", "QwikiPayError", "verify_webhook"]
API = "https://api.qwikipay.com"


class QwikiPayError(Exception):
    """An answer with an error. charge_created says whether a charge exists anyway: check it before trying again."""

    def __init__(self, status: int, error: dict):
        super().__init__(error.get("message") or f"HTTP {status}")
        self.status, self.code, self.message = status, error.get("code", "error"), error.get("message", "")
        self.request_id = error.get("request_id")
        self.charge_created, self.charge_id = error.get("charge_created"), error.get("charge_id")
        self.error = error


class Client:
    def __init__(self, secret_key: str, business: str | None = None, api: str = API, timeout: float = 30):
        if not secret_key.startswith("qp_sk_"):
            raise ValueError("Use your secret key (qp_sk_...) on your server.")
        self.secret_key, self.business, self.api, self.timeout = secret_key, business, api.rstrip("/"), timeout
        self.charges, self.payments = _Charges(self), _Payments(self)

    def request(self, method: str, path: str, body: dict | None = None, query: dict | None = None, headers: dict | None = None) -> dict:
        url = f"{self.api}/v1{path}" + (f"?{urllib.parse.urlencode(query)}" if query else "")
        sent = {"Authorization": f"Bearer {self.secret_key}", "Accept": "application/json", **(headers or {})}
        if self.business:
            sent["QwikiPay-Business"] = self.business
        data = json.dumps(body).encode() if body is not None else None
        if data is not None:
            sent["Content-Type"] = "application/json"
        try:
            with urllib.request.urlopen(urllib.request.Request(url, data=data, headers=sent, method=method), timeout=self.timeout) as r:
                return json.loads(r.read() or b"{}")
        except urllib.error.HTTPError as e:
            try:
                error = json.loads(e.read()).get("error") or {}
            except ValueError:
                error = {}
            error.setdefault("request_id", e.headers.get("QwikiPay-Request-Id"))
            raise QwikiPayError(e.code, error) from None

    def account(self) -> dict:
        return self.request("GET", "/account")

    def balance(self) -> dict:
        return self.request("GET", "/balance")

    def rates(self) -> dict:
        return self.request("GET", "/rates")

    def convert(self, amount: str, currency: str) -> dict:
        return self.request("GET", "/convert", query={"amount": str(amount), "currency": currency})


class _Charges:
    def __init__(self, client: Client):
        self._c = client

    def create(self, **charge) -> dict:
        # the reference is the idempotency key: sending the same order again returns the same charge
        return self._c.request("POST", "/charges", charge)

    def authorize(self, charge_id: str, pin: str | None = None, otp: str | None = None) -> dict:
        return self._c.request("POST", f"/charges/{charge_id}/authorize", {k: v for k, v in {"pin": pin, "otp": otp}.items() if v})

    def retrieve(self, charge_id: str) -> dict:
        return self._c.request("GET", f"/charges/{charge_id}")


class _Payments:
    def __init__(self, client: Client):
        self._c = client

    def create(self, idempotency_key: str, **payment) -> dict:
        return self._c.request("POST", "/payments", payment, headers={"Idempotency-Key": idempotency_key})

    def retrieve(self, reference: str) -> dict:
        return self._c.request("GET", f"/payments/{urllib.parse.quote(reference, safe='')}")


def verify_webhook(raw_body: bytes, header: str, secret: str, tolerance: int = 300) -> dict:
    """The event, if QwikiPay signed this exact body in the last `tolerance` seconds. Pass the raw bytes, before any
    JSON parsing: re-serialising changes them and the signature no longer matches."""
    parts = dict(p.split("=", 1) for p in (header or "").split(",") if "=" in p)
    if "t" not in parts or "v1" not in parts or not parts["t"].isdigit():
        raise ValueError("Missing or malformed QwikiPay-Signature header.")
    if abs(time.time() - int(parts["t"])) > tolerance:
        raise ValueError("Webhook timestamp is too old.")
    expected = hmac.new(secret.encode(), parts["t"].encode() + b"." + raw_body, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, parts["v1"]):
        raise ValueError("Webhook signature doesn't match.")
    return json.loads(raw_body)
