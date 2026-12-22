// [2026-12-22] POS-SEC-07: website từ chối tài khoản không được dùng máy bán của cửa hàng (403 POS-AUTH-FORBIDDEN_SITE).
// Máy bán không nhận vé, và lỗi REST hiện câu tiếng Việt đọc được thay vì lỗi chung.
import { afterEach, expect, it, vi } from 'vitest'
import { fetchWpTicket } from './auth'
import { wpRest } from './wpRest'

afterEach(() => vi.unstubAllGlobals())

const forbidden = () => Response.json(
  { code: 'POS-AUTH-FORBIDDEN_SITE', message: 'Tài khoản này không được dùng máy bán của cửa hàng này. Hãy nhờ quản trị thêm bạn vào cửa hàng với vai trò nhân viên (trên mức người đăng ký) hoặc cấp quyền POS.', data: { status: 403 } },
  { status: 403 },
)

it('xin vé mới bị từ chối 403 → không có vé, không ném lỗi', async () => {
  const fetch = vi.fn().mockResolvedValue(forbidden())
  vi.stubGlobal('fetch', fetch)
  await expect(fetchWpTicket()).resolves.toBeNull()
  expect(String(fetch.mock.calls[0]?.[0])).toMatch(/tgs-pos\/v1\/ticket$/)
})

it('REST website trả 403 POS-AUTH-FORBIDDEN_SITE → ApiError giữ mã và câu tiếng Việt', async () => {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(forbidden()))
  const error = await wpRest('/tgs-pos/v1/qr/ready').catch((e: unknown) => e)
  expect(error).toMatchObject({ status: 403, code: 'POS-AUTH-FORBIDDEN_SITE' })
  expect((error as Error).message).toMatch(/không được dùng máy bán của cửa hàng này/)
})
