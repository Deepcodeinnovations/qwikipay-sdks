/// QwikiPay for Flutter apps (Android and iOS). Public key only: an app can be taken apart, so the secret key and
/// every decision about payment stay on your server. No dependencies beyond dart:io.
library qwikipay;

import 'dart:convert';
import 'dart:io';

/// An answer with an error.
class QwikiPayError implements Exception {
  QwikiPayError(this.status, Map<String, dynamic> error)
      : code = error['code'] as String? ?? 'error',
        message = error['message'] as String? ?? 'HTTP $status',
        requestId = error['request_id'] as String?;
  final int status;
  final String code;
  final String message;
  final String? requestId;
  @override
  String toString() => 'QwikiPayError($code): $message';
}

/// A card token: send only [id] to your server, which charges it with method.card_token. Works once, for 15 minutes.
class CardToken {
  CardToken(Map<String, dynamic> j)
      : id = j['id'] as String,
        brand = j['brand'] as String,
        last4 = j['last4'] as String;
  final String id;
  final String brand;
  final String last4;
}

/// What the payer does next, from a charge your server got back from QwikiPay.
class NextStep {
  NextStep(Map<String, dynamic>? j)
      : type = j?['type'] as String? ?? 'none',
        message = j?['message'] as String?,
        url = j?['url'] as String?,
        attemptsLeft = j?['attempts_left'] as int?;
  final String type; // pin, otp, redirect, approve_on_phone, wait or none
  final String? message;
  final String? url; // for redirect: open it (url_launcher), then ask your server for the charge again
  final int? attemptsLeft; // after a wrong PIN or code

  bool get needsPin => type == 'pin';
  bool get needsCode => type == 'otp';
  bool get opensBank => type == 'redirect';
  bool get waits => type == 'approve_on_phone' || type == 'wait';
  bool get done => type == 'none';
}

class QwikiPay {
  /// [app] is how the business's page names your app: "android com.amina.bags" or "ios com.amina.bags".
  QwikiPay({required this.publicKey, required this.business, required this.app, this.api = 'https://api.qwikipay.com'}) {
    if (!publicKey.startsWith('qp_pk_')) {
      throw ArgumentError('Apps use the public key (qp_pk_...). The secret key stays on your server.');
    }
  }
  final String publicKey;
  final String business;
  final String app;
  final String api;

  /// The card goes from the app straight to QwikiPay; your server never holds the number.
  Future<CardToken> tokenizeCard({required String number, required String expiryMonth, required String expiryYear, required String cvv}) async =>
      CardToken(await _post('/v1/card-tokens', {'number': number, 'expiry_month': expiryMonth, 'expiry_year': expiryYear, 'cvv': cvv}));

  /// A hosted checkout page for this order; open checkout_url in a browser tab. Confirm on your server afterwards.
  Future<Map<String, dynamic>> checkoutSession(Map<String, dynamic> order) => _post('/v1/checkout-sessions', order);

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> body) async {
    final client = HttpClient();
    try {
      final req = await client.postUrl(Uri.parse('$api$path'));
      req.headers
        ..set('Authorization', 'Bearer $publicKey')
        ..set('QwikiPay-Business', business)
        ..set('QwikiPay-App', app)
        ..contentType = ContentType.json;
      req.write(jsonEncode(body));
      final res = await req.close();
      final text = await res.transform(utf8.decoder).join();
      final answer = text.isEmpty ? <String, dynamic>{} : jsonDecode(text) as Map<String, dynamic>;
      if (res.statusCode >= 400) {
        final error = Map<String, dynamic>.from(answer['error'] as Map? ?? {});
        error['request_id'] ??= res.headers.value('QwikiPay-Request-Id');
        throw QwikiPayError(res.statusCode, error);
      }
      return answer;
    } finally {
      client.close();
    }
  }
}
