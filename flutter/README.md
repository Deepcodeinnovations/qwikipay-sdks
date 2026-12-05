# qwikipay (Flutter)

```dart
final qp = QwikiPay(publicKey: 'qp_pk_test_...', business: 'qp_biz_test_...', app: 'android com.amina.bags');
final token = await qp.tokenizeCard(number: n, expiryMonth: m, expiryYear: y, cvv: c);
// send token.id to your server; it charges and returns the charge's next_step
final step = NextStep(chargeFromYourServer['next_step']);
if (step.needsPin) { /* ask for the PIN, send it to your server */ }
if (step.opensBank) { /* launchUrl(Uri.parse(step.url!)), then ask your server again */ }
```
