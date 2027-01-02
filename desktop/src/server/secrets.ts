// [2027-01-02 Võ Hoàng] G11 bước 2 — niêm phong token thiết bị trước khi ghi CSDL máy: Electron dùng safeStorage bất đồng bộ (DPAPI trên Windows) (đóng góp)
/**
 * HỘP BÍ MẬT. Token thiết bị không ghi thẳng vào SQLite: `seal` trước khi ghi, `open` khi dựng WpClient.
 *  - Electron: `safeStorage.encryptStringAsync / decryptStringAsync` (Windows DPAPI theo tài khoản Windows, macOS Keychain, Linux libsecret)
 *    — main.ts dựng hộp này (bản đồng bộ encryptString đã bị Electron 45 đánh dấu bỏ).
 *  - Chạy không giao diện (server-cli, test, kịch bản): `plainBox` — chỉ mã base64, KHÔNG bảo mật; dùng cho máy dev / CI.
 * Bản niêm phong mang tiền tố loại hộp; mở bằng hộp khác loại → ném lỗi (máy phải ghép lại).
 */
export interface SecretBox {
  readonly kind: string
  seal(plain: string): Promise<string>
  open(sealed: string): Promise<string>
}

export const plainBox: SecretBox = {
  kind: 'plain',
  seal: async (s) => `plain:${Buffer.from(s, 'utf8').toString('base64')}`,
  open: async (s) => {
    if (!s.startsWith('plain:')) throw new Error('Token được niêm phong bằng hộp khác — ghép lại máy.')
    return Buffer.from(s.slice(6), 'base64').toString('utf8')
  },
}

/** Hộp dùng hàm mã hoá ngoài (safeStorage.encryptStringAsync / decryptStringAsync của Electron). */
export function cipherBox(kind: string, encrypt: (s: string) => Promise<Buffer>, decrypt: (b: Buffer) => Promise<string>): SecretBox {
  return {
    kind,
    seal: async (s) => `${kind}:${(await encrypt(s)).toString('base64')}`,
    open: async (s) => {
      if (!s.startsWith(`${kind}:`)) throw new Error('Token được niêm phong bằng hộp khác — ghép lại máy.')
      return decrypt(Buffer.from(s.slice(kind.length + 1), 'base64'))
    },
  }
}
