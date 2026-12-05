import { createHmac } from 'node:crypto'
import { createServer } from 'node:http'
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { QwikiPay, QwikiPayError, verifyWebhook } from '../src/index.ts'

const SECRET = 'whsec_test'
const sign = (body: string, t = Math.floor(Date.now() / 1000)) => `t=${t},v1=${createHmac('sha256', SECRET).update(`${t}.${body}`).digest('hex')}`

test('webhooks verify only the exact body', () => {
  const body = '{"type":"charge.succeeded","data":{"id":"ch_1"}}'
  assert.equal(verifyWebhook(body, sign(body), SECRET).type, 'charge.succeeded')
  assert.throws(() => verifyWebhook(body.replace('ch_1', 'ch_2'), sign(body), SECRET))
  assert.throws(() => verifyWebhook(body, sign(body, Math.floor(Date.now() / 1000) - 600), SECRET))
})

test('errors say whether a charge exists', async () => {
  const seen: { url?: string; headers: Record<string, unknown>; body: string }[] = []
  const server = createServer((req, res) => {
    let body = ''
    req.on('data', (c) => (body += c))
    req.on('end', () => {
      seen.push({ url: req.url, headers: req.headers, body })
      res.setHeader('QwikiPay-Request-Id', 'req_abc')
      res.writeHead(req.method === 'POST' ? 502 : 200)
      res.end(JSON.stringify(req.method === 'POST'
        ? { error: { code: 'payments_unavailable', message: 'Slow', charge_created: true, charge_id: 'ch_9' } }
        : { id: 'ch_9', status: 'successful' }))
    })
  })
  await new Promise<void>((ok) => server.listen(0, '127.0.0.1', ok))
  const { port } = server.address() as { port: number }
  const qp = new QwikiPay('qp_sk_test_x', { business: 'qp_biz_test_1', api: `http://127.0.0.1:${port}` })
  await assert.rejects(qp.charges.create({ reference: 'ORDER-1', method: { type: 'card', card_token: 'ct_1' } }), (e: QwikiPayError) =>
    e.code === 'payments_unavailable' && e.chargeCreated === true && e.chargeId === 'ch_9' && e.requestId === 'req_abc')
  assert.equal((await qp.charges.retrieve('ch_9')).status, 'successful')
  assert.equal(seen[0]!.url, '/v1/charges')
  assert.equal(seen[0]!.headers['qwikipay-business'], 'qp_biz_test_1')
  assert.equal(JSON.parse(seen[0]!.body).method.card_token, 'ct_1')
  server.close()
})

test('a public key is refused', () => {
  assert.throws(() => new QwikiPay('qp_pk_test_x'))
})
