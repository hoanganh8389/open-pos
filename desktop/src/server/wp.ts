// [2027-01-02 Võ Hoàng] G11 — máy nói chuyện với WP khi có mạng (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — đăng nhập bằng token thiết bị (ghép máy bằng mã một lần) thay mật khẩu thu ngân (Hoàng chốt 02/01/2027 ý 2) (đóng góp)
/**
 * KẾT NỐI WP CỦA MÁY. Máy đã ghép (TGS_POS_Device_Token ở plugin) gọi REST /tgs-pos/v1/pos/* với header `X-TGS-Device-Token` +
 * `X-Device-Id` (+ `X-Branch`), không cookie, không nonce, không mật khẩu. WP chỉ nhận token ở các đường thu ngân cần (bootstrap, danh mục,
 * tồn, khuyến mại, xin số, ghi đơn).
 *
 * Bị thu hồi: WP trả 401 POS_DEVICE_REVOKED (hoặc POS_DEVICE_TOKEN_INVALID khi token không còn) → `revoked` giữ mã lỗi, `onRevoked` báo
 * cho server máy (ngừng đồng bộ, chặn bán mới, giữ nguyên đơn chờ trong hộp thư đi).
 */

export type WpConfig = {
  /** Gốc site của shop, ví dụ http://127.0.0.1:18911/shop2/ */
  siteUrl: string
  /** Token thiết bị `tgsd_…` (chỉ giữ trong bộ nhớ; CSDL máy giữ bản đã niêm phong — secrets.ts). */
  token: string
  deviceId: string
  /** Hết giờ mỗi lần gọi (ms). */
  timeoutMs?: number
}

export type WpResult = { status: number; body: unknown; headers: Headers } | { status: 0; error: string }

/** Mã lỗi WP nghĩa là máy không còn được gọi WP (phải ghép lại). */
export const REVOKED_CODES = new Set(['POS_DEVICE_REVOKED', 'POS_DEVICE_TOKEN_INVALID', 'POS_DEVICE_MISMATCH'])

export type PairResult = { token: string; deviceId: string; branch: string; user: { id: number; name: string } }

/** Gốc site chuẩn hoá (http/https, có '/' cuối, bỏ ?#). Sai khuôn → ném lỗi. */
export function siteBase(siteUrl: string): string {
  const u = new URL(siteUrl)
  if (u.protocol !== 'http:' && u.protocol !== 'https:') throw new Error('Địa chỉ cửa hàng phải là http(s)://')
  u.hash = ''
  u.search = ''
  return u.href.replace(/\/?$/, '/')
}

async function fetchJson(url: string, init: RequestInit, timeoutMs: number): Promise<WpResult> {
  const ctl = new AbortController()
  const t = setTimeout(() => ctl.abort(), timeoutMs)
  try {
    const res = await fetch(url, { ...init, redirect: 'manual', signal: ctl.signal })
    const text = await res.text()
    let body: unknown = null
    try {
      body = text ? JSON.parse(text) : null
    } catch {
      body = { raw: text.slice(0, 500) }
    }
    return { status: res.status, body, headers: res.headers }
  } catch (e) {
    return { status: 0, error: String((e as Error).message ?? e) }
  } finally {
    clearTimeout(t)
  }
}

/** Đổi mã ghép (quản trị shop cấp ở wp-admin › POS › Máy tính bán hàng) lấy token thiết bị. Mã sai / hết hạn / đã dùng → ném lỗi có mã WP. */
export async function pairDevice(siteUrl: string, code: string, deviceId: string, deviceName: string, timeoutMs = 10_000): Promise<PairResult> {
  const r = await fetchJson(new URL('wp-json/tgs-pos/v1/desktop/pair', siteBase(siteUrl)).href, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ code, deviceId, deviceName }),
  }, timeoutMs)
  const d = dataOf<PairResult>(r)
  if (!d || typeof d.token !== 'string') {
    const err = new Error(r.status === 0 ? `Không gọi được cửa hàng: ${(r as { error: string }).error}` : `${errorCodeOf(r)}: ${messageOf(r)}`) as Error & { code?: string; status?: number }
    err.code = errorCodeOf(r)
    err.status = r.status
    throw err
  }
  return d
}

export class WpClient {
  private branch = ''
  /** Mã lỗi WP khi máy bị thu hồi (null = còn dùng được). */
  revoked: string | null = null
  onRevoked: ((code: string) => void) | null = null
  readonly base: string
  constructor(readonly cfg: WpConfig) {
    this.base = siteBase(cfg.siteUrl)
  }

  private url(path: string): string {
    return new URL(path.replace(/^\//, ''), this.base).href
  }

  /**
   * WP có trả lời không: GET chỉ mục /wp-json/tgs-pos/v1 (công khai, không token). Không gọi đường /tgs-pos/v1/pos/* nên không ghi nhịp
   * kết nối của máy (TGS_POS_Local_Heartbeat) — nhịp chỉ nên có khi máy thật sự làm việc với WP.
   */
  async ping(): Promise<boolean> {
    const r = await fetchJson(this.url('wp-json/tgs-pos/v1'), { method: 'GET', headers: { Accept: 'application/json' } }, this.cfg.timeoutMs ?? 8000)
    return r.status > 0 && r.status < 500
  }

  setBranch(code: string): void {
    this.branch = code
  }

  /** Gọi REST tgs-pos/v1 (path dạng /pos/orders). Lỗi mạng → status 0. Máy đã bị thu hồi → không gọi nữa, trả 401 mã cũ. */
  async rest(method: 'GET' | 'POST', path: string, body?: unknown, headers: Record<string, string> = {}): Promise<WpResult> {
    if (this.revoked) return { status: 401, body: { code: this.revoked, message: 'Máy đã bị thu hồi.' }, headers: new Headers() }
    const r = await fetchJson(this.url(`wp-json/tgs-pos/v1${path}`), {
      method,
      body: body === undefined ? undefined : JSON.stringify(body),
      headers: {
        Accept: 'application/json',
        'X-TGS-Device-Token': this.cfg.token,
        'X-Device-Id': this.cfg.deviceId,
        ...(this.branch ? { 'X-Branch': this.branch } : {}),
        ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
        ...headers,
      },
    }, this.cfg.timeoutMs ?? 8000)
    if ((r.status === 401 || r.status === 403) && REVOKED_CODES.has(errorCodeOf(r))) {
      this.revoked = errorCodeOf(r)
      this.onRevoked?.(this.revoked)
    }
    return r
  }
}

/** `data` của phản hồi { ok: true, data } hoặc null. */
export function dataOf<T>(r: WpResult): T | null {
  if (r.status < 200 || r.status >= 300) return null
  const b = (r as { body: unknown }).body as { ok?: unknown; data?: unknown } | null
  return b && b.ok === true ? (b.data as T) : null
}

/** Mã lỗi của phản hồi WP ({ ok:false, error:{ code } } hoặc { code }). */
export function errorCodeOf(r: WpResult): string {
  if (r.status === 0) return 'NETWORK_ERROR'
  const b = (r as { body: unknown }).body as { error?: { code?: unknown }; code?: unknown } | null
  return String(b?.error?.code ?? b?.code ?? `HTTP_${r.status}`)
}

function messageOf(r: WpResult): string {
  const b = (r as { body?: unknown }).body as { error?: { message?: unknown }; message?: unknown } | null
  return String(b?.error?.message ?? b?.message ?? '')
}
