// Run with: dart run test/qwikipay_test.dart (no test framework needed)
import 'dart:convert';
import 'dart:io';

import '../lib/qwikipay.dart';

void check(bool ok, String what) {
  if (!ok) {
    stderr.writeln('FAIL: $what');
    exit(1);
  }
  print('ok: $what');
}

Future<void> main() async {
  final seen = <String, String?>{};
  final server = await HttpServer.bind('127.0.0.1', 0);
  server.listen((req) async {
    seen['path'] = req.uri.path;
    seen['app'] = req.headers.value('QwikiPay-App');
    seen['auth'] = req.headers.value('Authorization');
    final body = jsonDecode(await utf8.decoder.bind(req).join()) as Map;
    req.response.headers.set('QwikiPay-Request-Id', 'req_abc');
    if (body['number'] == '4242424242424241') {
      req.response.statusCode = 422;
      req.response.write(jsonEncode({'error': {'code': 'invalid_card', 'message': 'Check the card number.'}}));
    } else {
      req.response.statusCode = 201;
      req.response.write(jsonEncode({'id': 'ct_${'a' * 24}', 'brand': 'visa', 'last4': '4242'}));
    }
    await req.response.close();
  });
  final qp = QwikiPay(publicKey: 'qp_pk_test_x', business: 'qp_biz_test_1', app: 'android com.amina.bags', api: 'http://127.0.0.1:${server.port}');

  final token = await qp.tokenizeCard(number: '4242424242424242', expiryMonth: '12', expiryYear: '30', cvv: '123');
  check(token.id.startsWith('ct_') && token.last4 == '4242', 'a card becomes a token');
  check(seen['path'] == '/v1/card-tokens' && seen['app'] == 'android com.amina.bags' && seen['auth'] == 'Bearer qp_pk_test_x',
      'the app names itself with the public key');
  try {
    await qp.tokenizeCard(number: '4242424242424241', expiryMonth: '12', expiryYear: '30', cvv: '123');
    check(false, 'a bad card throws');
  } on QwikiPayError catch (e) {
    check(e.code == 'invalid_card' && e.requestId == 'req_abc', 'a bad card says why, with the request id');
  }
  var refused = false;
  try {
    QwikiPay(publicKey: 'qp_sk_test_x', business: 'b', app: 'android a');
  } on ArgumentError {
    refused = true;
  }
  check(refused, 'a secret key is refused in an app');
  final step = NextStep({'type': 'pin', 'message': 'Wrong PIN. 2 tries left.', 'attempts_left': 2});
  check(step.needsPin && step.attemptsLeft == 2 && NextStep(null).done, 'next steps read plainly');
  await server.close(force: true);
}
