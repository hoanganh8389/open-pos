import { afterEach, expect, it, vi } from 'vitest'
import { wpRest } from './wpRest'

afterEach(() => vi.unstubAllGlobals())

it('preserves the WP request ID alongside the original error and details', async () => {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json(
    { code: 'conflict', message: 'Phiếu đã đổi.', data: { details: { status: 'changed' } } },
    { status: 409, headers: { 'X-Request-Id': 'wp:fixture.2026' } },
  )))

  await expect(wpRest('/fixture')).rejects.toMatchObject({
    status: 409, code: 'conflict', message: 'Phiếu đã đổi.', details: { status: 'changed' }, requestId: 'wp:fixture.2026',
  })
})

it('keeps the correlation ID on malformed responses and rejects invalid IDs', async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(new Response('not json', { headers: { 'X-Request-Id': 'wp.valid-1' } }))
    .mockResolvedValueOnce(new Response('not json', { headers: { 'X-Request-Id': 'ignored, invalid' } }))
  vi.stubGlobal('fetch', fetch)

  await expect(wpRest('/fixture')).rejects.toMatchObject({ code: 'GATEWAY_ERROR', requestId: 'wp.valid-1' })
  await expect(wpRest('/fixture')).rejects.toMatchObject({ code: 'GATEWAY_ERROR', requestId: undefined })
})
