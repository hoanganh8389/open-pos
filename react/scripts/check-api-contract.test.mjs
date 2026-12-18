import { directPosCalls, undocumentedCalls } from './check-pos-call-sites.mjs'
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { fingerprint } from './check-api-contract.mjs'

const spec = `paths:
  /orders:
    post:
      parameters: [{in: header, name: Idempotency-Key, required: true}]
      responses:
        '200':
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/Order'
components:
  schemas:
    Order:
      required: [id]
      properties:
        id: {type: string}
`

test('ignores mapping order and formatting', () => {
  assert.equal(fingerprint('paths: {}\ncomponents: {}'), fingerprint('components: {}\n\npaths: {}\n'))
})
test('detects a changed required header on an existing route', () => {
  assert.notEqual(fingerprint(spec), fingerprint(spec.replace('required: true', 'required: false')))
})
test('detects drift in a referenced response schema', () => {
  assert.notEqual(fingerprint(spec), fingerprint(spec.replace('type: string', 'type: number')))
})

test('matches direct POS calls by HTTP method and parameterized path', () => {
  const calls = directPosCalls(`
    api.get('/pos/stock/others', params)
    api.post(\`/pos/orders/\${encodeURIComponent(order.id)}/qr/confirm\`, body)
    api.get('/pos/orders')
    api.get('/auth/wp-sso')
    api.get(dynamicPath)
  `, 'wrapper.ts')
  assert.equal(calls.length, 3)
  assert.deepEqual(undocumentedCalls(calls, {
    '/pos/stock/others': { get: {} },
    '/pos/orders/{orderId}/qr/confirm': { post: {} },
    '/pos/orders': { post: {} },
  }), [{ method: 'get', route: '/pos/orders' }])
})
