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
  const error = await wpRest('/fixture').catch(error => error)
  expect(error).toMatchObject({ code: 'GATEWAY_ERROR', requestId: fetch.mock.calls[1]?.[1].headers['X-Request-Id'] })
})

it('sends a distinct request ID per call and preserves it when the response has no trace header', async () => {
  const fetch = vi.fn().mockImplementation(async () => Response.json({ code: 'conflict' }, { status: 409 }))
  vi.stubGlobal('fetch', fetch)
  const first = wpRest('/fixture').catch(error => error)
  const second = wpRest('/fixture').catch(error => error)
  const [firstError, secondError] = await Promise.all([first, second])
  const [firstId, secondId] = fetch.mock.calls.map(([, init]) => init.headers['X-Request-Id'])
  expect(firstId).toMatch(/^[0-9a-f-]{36}$/)
  expect(secondId).toMatch(/^[0-9a-f-]{36}$/)
  expect(secondId).not.toBe(firstId)
  expect(firstError).toMatchObject({ code: 'conflict', requestId: firstId })
  expect(secondError).toMatchObject({ code: 'conflict', requestId: secondId })
})

it('retains the outgoing request ID when transport fails', async () => {
  const fetch = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'))
  vi.stubGlobal('fetch', fetch)

  const error = await wpRest('/fixture').catch(error => error)
  const requestId = fetch.mock.calls[0]?.[1].headers['X-Request-Id']
  expect(requestId).toMatch(/^[0-9a-f-]{36}$/)
  expect(error).toMatchObject({ status: 0, code: 'NETWORK_ERROR', requestId })
})

it('preserves abort errors without converting them to network errors', async () => {
  const abort = new DOMException('Aborted', 'AbortError')
  vi.stubGlobal('fetch', vi.fn().mockRejectedValue(abort))
  await expect(wpRest('/fixture')).rejects.toBe(abort)
})
