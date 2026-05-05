import ky, { type KyInstance } from 'ky';
import type { BootConfig } from './boot';

let client: KyInstance | null = null;
let bootConfig: BootConfig | null = null;

export function configureAjax(config: BootConfig): void {
  bootConfig = config;
  client = ky.create({
    timeout: 30_000,
    // No prefixUrl — we always POST to a full absolute URL.
    retry: { limit: 1, methods: ['get'] },
  });
}

export function getBootConfig(): BootConfig {
  if (!bootConfig) {
    throw new Error('TGS POS: ajax client not configured. Call configureAjax() first.');
  }
  return bootConfig;
}

function ensure(): { c: KyInstance; cfg: BootConfig } {
  if (!client || !bootConfig) {
    throw new Error('TGS POS: ajax client not configured. Call configureAjax() first.');
  }
  return { c: client, cfg: bootConfig };
}

/** WP admin-ajax.php envelope: { success: boolean, data: T }. */
export interface WpAjaxResponse<T> {
  success: boolean;
  data: T;
}

export interface WpAjaxError {
  message: string;
  code?: string;
  data?: unknown;
}

export interface AjaxOptions {
  /** Use legacy `tmd_pos_nonce` instead of default `tgs_pos_nonce`. */
  legacy?: boolean;
  /** Override the nonce field name (default `nonce`, some endpoints need `tgs_nonce`). */
  nonceField?: string;
  signal?: AbortSignal;
}

/**
 * POST to admin-ajax.php with `action` + nonce. Returns `data` on success,
 * throws WpAjaxError on { success:false }.
 */
export async function ajaxPost<T = unknown>(
  action: string,
  payload: Record<string, unknown> = {},
  opts: AjaxOptions = {},
): Promise<T> {
  const { c, cfg } = ensure();
  const nonce = opts.legacy ? cfg.legacyNonce : cfg.nonce;
  const nonceField = opts.nonceField ?? 'nonce';

  // URLSearchParams → application/x-www-form-urlencoded (safest for WP admin-ajax)
  const body = new URLSearchParams();
  body.append('action', action);
  body.append(nonceField, nonce);
  for (const [k, v] of Object.entries(payload)) {
    if (v === undefined || v === null) continue;
    if (typeof v === 'object') {
      body.append(k, JSON.stringify(v));
    } else {
      body.append(k, String(v));
    }
  }
  const res = await c
    .post(cfg.ajaxUrl, { body, signal: opts.signal, credentials: 'include', throwHttpErrors: false })
    .then(async (r) => {
      const text = await r.text();
      let parsed: WpAjaxResponse<T> | null = null;
      try {
        parsed = JSON.parse(text);
      } catch {
        /* not JSON */
      }
      if (!r.ok) {
        // Surface the real server message instead of ky's generic HTTPError.
        const msg =
          (parsed?.data as Partial<WpAjaxError> | undefined)?.message ??
          (text && text.length < 300 ? text : `HTTP ${r.status} ${r.statusText}`);
        throw {
          message: `[${action}] ${msg}`,
          code: String(r.status),
          data: parsed?.data,
        } satisfies WpAjaxError;
      }
      return parsed as WpAjaxResponse<T> | null;
    });
  if (!res || typeof res.success !== 'boolean') {
    throw { message: 'Phản hồi không hợp lệ từ máy chủ.' } satisfies WpAjaxError;
  }
  if (!res.success) {
    const err = (res.data as Partial<WpAjaxError>) ?? {};
    throw {
      message: err.message ?? 'Yêu cầu thất bại.',
      code: err.code,
      data: err.data,
    } satisfies WpAjaxError;
  }
  return res.data;
}

/** GET helper for endpoints exposed via REST (rare). */
export async function ajaxGet<T = unknown>(
  action: string,
  params: Record<string, string | number | boolean> = {},
): Promise<T> {
  const { c, cfg } = ensure();
  const url = new URL(cfg.ajaxUrl);
  url.searchParams.set('action', action);
  url.searchParams.set('nonce', cfg.nonce);
  for (const [k, v] of Object.entries(params)) {
    url.searchParams.set(k, String(v));
  }
  const res = await c.get(url.toString()).json<WpAjaxResponse<T>>();
  if (!res?.success) {
    const err = (res?.data as Partial<WpAjaxError>) ?? {};
    throw {
      message: err.message ?? 'Yêu cầu thất bại.',
      code: err.code,
      data: err.data,
    } satisfies WpAjaxError;
  }
  return res.data;
}
