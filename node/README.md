# @qwikipay/node

```ts
import { QwikiPay, verifyWebhook } from '@qwikipay/node'

const qp = new QwikiPay(process.env.QWIKIPAY_SECRET_KEY!, { business: 'qp_biz_test_...' })
const charge = await qp.charges.create({ reference: orderId, amount: '50000', currency: 'UGX',
  customer: { email: 'joan@example.com', name: 'Joan' }, method: { type: 'card', card_token: token } })
const paid = (await qp.charges.retrieve(charge.id as string)).status === 'successful' // only this decides

app.post('/qwikipay/webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const event = verifyWebhook(req.body, req.get('QwikiPay-Signature')!, process.env.QWIKIPAY_WEBHOOK_SECRET!)
  res.sendStatus(200)
})
```
