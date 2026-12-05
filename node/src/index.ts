// QwikiPay for Node servers (18+). No dependencies: uses the built-in fetch and crypto.
// Only a GET decides that something is paid: charges.retrieve(id) or payments.retrieve(reference), never a redirect.
import { createHmac, timingSafeEqual } from 'node:crypto'

const API = 'https://api.qwikipay.com'

export type ApiError = { code: string; message: string; request_id?: string; charge_created?: boolean; charge_id?: string; [k: string]: unknown }

/** An answer with an error. chargeCreated says whether a charge exists anyway: check it before trying again. */
export class QwikiPayError extends Error {
  status: number
  code: string
  requestId?: string
  chargeCreated?: boolean
  chargeId?: string
  error: ApiError

  constructor(status: number, error: ApiError) {
    super(error.message || `HTTP ${status}`)
    this.name = 'QwikiPayError'
    this.status = status
    this.code = error.code
    this.requestId = error.request_id
    this.chargeCreated = error.charge_created
    this.chargeId = error.charge_id
    this.error = error
  }
}

type Body = Record<string, unknown>

export class QwikiPay {
  secretKey: string
  business?: string
  api: string
  charges: {
    create: (charge: Body) => Promise<Body>
    authorize: (id: string, code: { pin?: string; otp?: string }) => Promise<Body>
    retrieve: (id: string) => Promise<Body>
  }
  payments: {
    create: (payment: Body, idempotencyKey: string) => Promise<Body>
    retrieve: (reference: string) => Promise<Body>
  }

  constructor(secretKey: string, options: { business?: string; api?: string } = {}) {
    if (!secretKey.startsWith('qp_sk_')) throw new Error('Use your secret key (qp_sk_...) on your server.')
    this.secretKey = secretKey
    this.business = options.business
    this.api = (options.api ?? API).replace(/\/$/, '')
    this.charges = {
      // the reference is the idempotency key: sending the same order again returns the same charge
      create: (charge) => this.request('POST', '/charges', charge),
      authorize: (id, code) => this.request('POST', `/charges/${id}/authorize`, code),
      retrieve: (id) => this.request('GET', `/charges/${id}`),
    }
    this.payments = {
      create: (payment, idempotencyKey) => this.request('POST', '/payments', payment, { 'Idempotency-Key': idempotencyKey }),
      retrieve: (reference) => this.request('GET', `/payments/${encodeURIComponent(reference)}`),
    }
  }

  async request(method: string, path: string, body?: Body, headers: Record<string, string> = {}): Promise<Body> {
    const sent: Record<string, string> = { Authorization: `Bearer ${this.secretKey}`, Accept: 'application/json', ...headers }
    if (this.business) sent['QwikiPay-Business'] = this.business
    if (body) sent['Content-Type'] = 'application/json'
    const r = await fetch(`${this.api}/v1${path}`, { method, headers: sent, body: body ? JSON.stringify(body) : undefined })
    const answer = (await r.json().catch(() => ({}))) as Body
    if (!r.ok) {
      const error = (answer.error ?? { code: 'error', message: `HTTP ${r.status}` }) as ApiError
      error.request_id ??= r.headers.get('QwikiPay-Request-Id') ?? undefined
      throw new QwikiPayError(r.status, error)
    }
    return answer
  }

  account() { return this.request('GET', '/account') }
  balance() { return this.request('GET', '/balance') }
  rates() { return this.request('GET', '/rates') }
  convert(amount: string, currency: string) {
    return this.request('GET', `/convert?${new URLSearchParams({ amount, currency })}`)
  }
}

/** The event, if QwikiPay signed this exact body in the last `tolerance` seconds. Pass the raw body (express.raw()),
 *  before any JSON parsing: re-serialising changes it and the signature no longer matches. */
export function verifyWebhook(rawBody: Buffer | string, header: string, secret: string, tolerance = 300): Body {
  const parts = Object.fromEntries((header ?? '').split(',').map((p) => p.split('=', 2)))
  if (!/^\d+$/.test(parts.t ?? '') || !parts.v1) throw new Error('Missing or malformed QwikiPay-Signature header.')
  if (Math.abs(Date.now() / 1000 - Number(parts.t)) > tolerance) throw new Error('Webhook timestamp is too old.')
  const raw = Buffer.isBuffer(rawBody) ? rawBody : Buffer.from(rawBody)
  const expected = Buffer.from(createHmac('sha256', secret).update(`${parts.t}.`).update(raw).digest('hex'))
  const given = Buffer.from(String(parts.v1))
  if (expected.length !== given.length || !timingSafeEqual(expected, given)) throw new Error("Webhook signature doesn't match.")
  return JSON.parse(raw.toString())
}
