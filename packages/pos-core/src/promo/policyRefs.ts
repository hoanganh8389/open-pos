// Tham chiếu chính sách đi theo đơn (PHASE-031 của open-ketoan, D-POL-5): `bizcity_ledger_intake@1` 1.6.0 có
// `policyRefs[] {key, version, hash}` ở đầu phiếu và `policyRef {key, version, line}` ở dòng. POS gửi bản chính sách
// nó đã dùng để tính; cửa nạp (L4b) tính lại để kiểm, lệch thì cảnh báo (không chặn bán).
//
// Nguồn số bản + băm: phong bì Registry. Trước khi Registry của Core có, plugin tgs_selling_policy cấp bản tạm
// (class-selling-policy-registry.php) và gắn vào mỗi chương trình của `/pos/promotions`.

export type PolicyRef = { key: string; version: number; hash?: string }
export type LinePolicyRef = { key: string; version: number; line: 'gift' | 'discount' }

/** Phần phong bì của một chương trình mà POS cần (khuôn PromotionPolicy có thêm số bản / băm). */
export type PolicyVersionInfo = {
  id: number
  code: string
  policyKey?: string | null
  policyVersion?: number | null
  contentHash?: string | null
}

/** Khoá chính sách: mã CTKM; chương trình không có mã thì `SP-<id>` (như plugin). */
export function policyKeyOf(p: Pick<PolicyVersionInfo, 'id' | 'code' | 'policyKey'>): string {
  return p.policyKey || (p.code ? p.code : `SP-${p.id}`)
}

export function policyRefOf(p: PolicyVersionInfo): PolicyRef {
  return { key: policyKeyOf(p), version: p.policyVersion ?? 0, ...(p.contentHash ? { hash: p.contentHash } : {}) }
}

/** Tham chiếu của các chương trình đã áp (theo thứ tự id gặp trước, không trùng; id 0 = quà đổi điểm, bỏ). */
export function policyRefsOf(promotionIds: readonly number[], policies: readonly PolicyVersionInfo[]): PolicyRef[] {
  const seen = new Set<number>()
  const out: PolicyRef[] = []
  for (const id of promotionIds) {
    if (!id || seen.has(id)) continue
    seen.add(id)
    const p = policies.find((x) => x.id === id)
    if (p) out.push(policyRefOf(p))
  }
  return out
}

export type PolicyFinding = { code: 'POL-REF-000' | 'POL-REF-001' | 'POL-STALE-001'; key: string; message: string }

/**
 * Phần kiểm tham chiếu của tầng L4b mà không cần chạy lại luật: so tham chiếu máy gửi với bản đang hiệu lực.
 * - POL-STALE-001: máy dùng bản cũ hơn (vd bán lúc mất mạng với danh mục cũ).
 * - POL-REF-001: cùng số bản nhưng băm khác, hoặc máy gửi chương trình không có trong danh mục hiện hành.
 * - POL-REF-000: đơn có áp chương trình mà máy không gửi tham chiếu nào (nguồn cũ).
 */
export function checkPolicyRefs(claimed: readonly PolicyRef[] | undefined, current: readonly PolicyRef[]): PolicyFinding[] {
  if (!claimed) {
    return current.length ? [{ code: 'POL-REF-000', key: current.map((c) => c.key).join(','), message: 'Đơn có áp chương trình nhưng không gửi tham chiếu chính sách' }] : []
  }
  const out: PolicyFinding[] = []
  for (const c of claimed) {
    const now = current.find((x) => x.key === c.key)
    if (!now) {
      out.push({ code: 'POL-REF-001', key: c.key, message: `Chương trình ${c.key} bản ${c.version} không thấy trong kết quả tính lại` })
    } else if (c.version < now.version) {
      out.push({ code: 'POL-STALE-001', key: c.key, message: `Máy dùng ${c.key} bản ${c.version}, bản hiệu lực là ${now.version}` })
    } else if (c.version === now.version && c.hash && now.hash && c.hash !== now.hash) {
      out.push({ code: 'POL-REF-001', key: c.key, message: `${c.key} bản ${c.version}: băm không khớp bản đã phát hành` })
    }
  }
  return out
}
