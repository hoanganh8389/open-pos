// [2027-01-02 Võ Hoàng] G11 — máy nói chuyện với WP khi có mạng: đăng nhập cookie + nonce wp_rest (bản thử, chưa có token thiết bị) (đóng góp)
/**
 * KẾT NỐI WP CỦA MÁY. Bản thử đăng nhập như trình duyệt: POST wp-login.php (tài khoản thu ngân của shop, đọc từ biến môi trường, không
 * lưu trong mã) → cookie; xin nonce `wp_rest` ở admin-ajax.php?action=rest-nonce; gọi REST /tgs-pos/v1/pos/* với X-WP-Nonce + X-Branch +
 * X-Device-Id như máy bán trình duyệt. Bản chạy thật thay bằng ghép máy (token thiết bị do quản trị shop cấp, thu hồi được — §4.5).
 */

export type WpConfig = {
  /** Gốc site của shop, ví dụ http://127.0.0.1:18911/shop2/ */
  siteUrl: string
  user: string
  password: string
  deviceId: string
  /** Hết giờ mỗi lần gọi (ms). */
  timeoutMs?: number
}

export type WpResult = { status: number; body: unknown; headers: Headers } | { status: 0; error: string }

export class WpClient {
  private cookies = new Map<string, string>()
  private nonce = ''
  private branch = ''
  constructor(readonly cfg: WpConfig) {}

  private url(path: string): string {
    return new URL(path.replace(/^\//, ''), this.cfg.siteUrl.replace(/\/?$/, '/')).href
  }

  private cookieHeader(): string {
    return [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ')
  }

  private keepCookies(res: Response): void {
    for (const c of res.headers.getSetCookie?.() ?? []) {
      const [pair] = c.split(';')
      const i = pair!.indexOf('=')
      if (i <= 0) continue
      const name = pair!.slice(0, i).trim()
      const value = pair!.slice(i + 1).trim()
      if (value === '' || value === 'deleted' || /expires=Thu, 01 Jan 1970/i.test(c)) this.cookies.delete(name)
      else this.cookies.set(name, value)
    }
  }

  private async raw(url: string, init: RequestInit): Promise<Response> {
    const ctl = new AbortController()
    const t = setTimeout(() => ctl.abort(), this.cfg.timeoutMs ?? 8000)
    try {
      const res = await fetch(url, { ...init, redirect: 'manual', signal: ctl.signal, headers: { ...(init.headers as Record<string, string>), Cookie: this.cookieHeader() } })
      this.keepCookies(res)
      return res
    } finally {
      clearTimeout(t)
    }
  }

  /**
   * WP có trả lời không: GET chỉ mục /wp-json/tgs-pos/v1 (công khai, không đăng nhập). Không gọi đường /tgs-pos/v1/pos/* nên không ghi
   * nhịp kết nối của máy (TGS_POS_Local_Heartbeat) — nhịp chỉ nên có khi máy thật sự làm việc với WP.
   */
  async ping(): Promise<boolean> {
    try {
      const res = await this.raw(this.url('wp-json/tgs-pos/v1'), { method: 'GET', headers: { Accept: 'application/json' } })
      await res.arrayBuffer()
      return res.status > 0 && res.status < 500
    } catch {
      return false
    }
  }

  /** Đăng nhập + lấy nonce. Sai tài khoản / WP không trả lời → ném lỗi. */
  async login(): Promise<void> {
    this.cookies.set('wordpress_test_cookie', 'WP%20Cookie%20check')
    const form = new URLSearchParams({ log: this.cfg.user, pwd: this.cfg.password, rememberme: 'forever', testcookie: '1', redirect_to: this.url('wp-admin/') })
    await this.raw(this.url('wp-login.php'), { method: 'POST', body: form.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
    if (![...this.cookies.keys()].some((k) => k.startsWith('wordpress_logged_in_'))) throw new Error('WP: đăng nhập không được (sai tài khoản hoặc WP không trả lời)')
    const n = await this.raw(this.url('wp-admin/admin-ajax.php?action=rest-nonce'), { method: 'GET' })
    const text = (await n.text()).trim()
    if (!/^[0-9a-f]{6,32}$/i.test(text)) throw new Error('WP: không xin được nonce wp_rest')
    this.nonce = text
  }

  get loggedIn(): boolean {
    return this.nonce !== ''
  }

  setBranch(code: string): void {
    this.branch = code
  }

  /** Gọi REST tgs-pos/v1 (path dạng /pos/orders). Lỗi mạng → status 0. Nonce hết hạn → đăng nhập lại một lần. */
  async rest(method: 'GET' | 'POST', path: string, body?: unknown, headers: Record<string, string> = {}): Promise<WpResult> {
    for (let attempt = 0; attempt < 2; attempt++) {
      try {
        if (!this.loggedIn) await this.login()
        const res = await this.raw(this.url(`wp-json/tgs-pos/v1${path}`), {
          method,
          body: body === undefined ? undefined : JSON.stringify(body),
          headers: {
            Accept: 'application/json',
            'X-WP-Nonce': this.nonce,
            'X-Device-Id': this.cfg.deviceId,
            ...(this.branch ? { 'X-Branch': this.branch } : {}),
            ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
            ...headers,
          },
        })
        let parsed: unknown = null
        const text = await res.text()
        try {
          parsed = text ? JSON.parse(text) : null
        } catch {
          parsed = { raw: text.slice(0, 500) }
        }
        const code = parsed && typeof parsed === 'object' ? (parsed as { code?: unknown }).code : undefined
        if ((res.status === 401 || (res.status === 403 && code === 'rest_cookie_invalid_nonce')) && attempt === 0) {
          this.nonce = ''
          this.cookies.clear()
          continue
        }
        return { status: res.status, body: parsed, headers: res.headers }
      } catch (e) {
        if (attempt === 0 && !this.loggedIn) return { status: 0, error: String((e as Error).message ?? e) }
        return { status: 0, error: String((e as Error).message ?? e) }
      }
    }
    return { status: 0, error: 'WP: hết lượt thử' }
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
