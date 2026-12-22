// @vitest-environment node
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, describe, expect, it } from 'vitest'
import { server } from '@/mocks/node'
import { ApiError } from './client'
import { einvoiceThaoTac } from './einvoiceThaoTac'
import { wpRestUrl } from './wpRest'

// RULE-10: every financial mutation of the "Kiểm tra gửi thuế" screen sends exactly one request with the documented
// method, path and body, and a server rejection reaches the caller as ApiError (no silent success).

type Seen = { method: string; path: string; body: unknown }
let seen: Seen[] = []

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
afterEach(() => {
  server.resetHandlers()
  seen = []
})

function capture(path: string, reply: Record<string, unknown> = { message: 'ok' }, status = 200) {
  server.use(
    http.post(wpRestUrl(path), async ({ request }) => {
      const text = await request.text()
      seen.push({ method: request.method, path: new URL(request.url).pathname, body: text ? JSON.parse(text) : null })
      return status === 200 ? HttpResponse.json(reply) : HttpResponse.json({ code: 'rejected', message: 'Không được phép.', data: { status } }, { status })
    }),
  )
}

describe('einvoiceThaoTac mutations', () => {
  it('danger-flags, resend, recover-no, replacement and invoice-date each POST once with their payload', async () => {
    capture('/einvoice/:id/danger-flags')
    capture('/einvoice/:id/resend')
    capture('/einvoice/:id/recover-no')
    capture('/einvoice/:id/replacement')
    capture('/einvoice/:id/invoice-date')
    await einvoiceThaoTac.dangerFlags(41, [{ item_id: 7, danger_flag: 1 }])
    await einvoiceThaoTac.resend(41, { buyer_name: 'Khách lẻ' } as never, [8])
    await einvoiceThaoTac.recoverNo(41, { manualInvoiceNo: 'K26TAA12', compensate: true })
    await einvoiceThaoTac.replacement(41, 'K26TAA13', 'pw')
    await einvoiceThaoTac.invoiceDate(41, '2026-12-22', 'pw')
    expect(seen.map(s => s.method)).toEqual(['POST', 'POST', 'POST', 'POST', 'POST'])
    expect(seen.map(s => s.path.replace(/^.*\/tgs-pos\/v1/, ''))).toEqual([
      '/einvoice/41/danger-flags',
      '/einvoice/41/resend',
      '/einvoice/41/recover-no',
      '/einvoice/41/replacement',
      '/einvoice/41/invoice-date',
    ])
    expect(seen.map(s => s.body)).toEqual([
      { flags: [{ item_id: 7, danger_flag: 1 }] },
      { customer: { buyer_name: 'Khách lẻ' }, excludedItemIds: [8] },
      { manualInvoiceNo: 'K26TAA12', compensate: true },
      { replacementInvoiceNo: 'K26TAA13', password: 'pw' },
      { invoiceDate: '2026-12-22', password: 'pw' },
    ])
  })

  it('adjustment confirm POSTs to the queue item without a body', async () => {
    capture('/einvoice/return-adjustment/:queueId/confirm', { queue_id: 5, status: 'done' })
    expect(await einvoiceThaoTac.adjustmentConfirm(5)).toMatchObject({ queue_id: 5 })
    expect(seen).toEqual([{ method: 'POST', path: expect.stringMatching(/\/einvoice\/return-adjustment\/5\/confirm$/), body: null }])
  })

  it('a rejected mutation surfaces as ApiError and is not retried', async () => {
    capture('/einvoice/:id/resend', {}, 403)
    const error = await einvoiceThaoTac.resend(41, {} as never, []).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({ status: 403 })
    expect(seen).toHaveLength(1)
  })
})
