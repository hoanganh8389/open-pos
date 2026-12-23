import { afterEach, expect, it, vi } from 'vitest'
import { request } from './client'
import { submitOrder } from './orders'
import type { OrderDraft } from './types'


afterEach(() => vi.unstubAllGlobals())

function respond(body: unknown, status = 200, id = 'trace-123') {
  const mock = vi.fn(async () => Response.json(body, { status, headers: { 'X-Request-Id': id } }))
  vi.stubGlobal('fetch', mock)
  return mock
}

it.each([{ ok: true }, { ok: false }, { ok: false, error: { code: 3 } }, null])('rejects malformed envelopes %j', async body => {
  respond(body)
  await expect(request('/example')).rejects.toMatchObject({ code: 'BAD_RESPONSE', requestId: 'trace-123' })
})

it('does not accept success on an HTTP error or retain untrusted trace text', async () => {
  respond({ ok: true, data: {} }, 503, 'not a valid id')
  const error = await request('/example').catch((e: unknown) => e)
  expect(error).toMatchObject({ code: 'SERVER_ERROR' })
  expect(error).not.toHaveProperty('requestId', 'not a valid id')
})

it('keeps the server request ID while normalizing accounting errors', async () => {
  respond({ ok: false, error: { code: 'CONFLICT', message: 'Conflict', details: { reason: 'POS_PRICE_CHANGED' } } }, 409)
  await expect(request('/example')).rejects.toMatchObject({ code: 'PRICE_CHANGED', requestId: 'trace-123' })
})

it('does not settle or repeat a payment on a mismatched order snapshot', async () => {
  const mock = respond({ ok: true, data: { order: { id: 'other', code: 'X' }, nextReservedCodes: [] } })
  // G1: bản chụp đơn thiếu / lệch bị lớp kiểm api/inbound chặn trước (mã POS-API-BAD_RESPONSE), vẫn giữ mã yêu cầu, không gửi lại.
  await expect(submitOrder({ id: 'expected' } as OrderDraft, 'key')).rejects.toMatchObject({ code: 'POS-API-BAD_RESPONSE', requestId: 'trace-123' })
  expect(mock).toHaveBeenCalledTimes(1)
})

it('drops a malformed request ID from a successful reply', async () => {
  respond({ ok: true, data: {} }, 200, 'not a valid id')
  await expect(request('/example')).resolves.not.toHaveProperty('requestId')
})
