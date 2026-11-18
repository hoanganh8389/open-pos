import { describe, expect, it } from 'vitest'
import { checkPolicyRefs, policyRefsOf } from './policyRefs'

const policies = [
  { id: 1, code: 'SALE-PROMO-001', policyVersion: 3, contentHash: 'sha256:aaa' },
  { id: 2, code: '', policyVersion: 1, contentHash: null },
  { id: 3, code: 'CU', policyKey: 'KHOA-RIENG' },
]

describe('tham chiếu chính sách (PHASE-031 D-POL-5)', () => {
  it('dựng policyRefs: theo thứ tự áp, không trùng, bỏ id 0 / id lạ; chưa có số bản = 0', () => {
    expect(policyRefsOf([1, 2, 1, 0, 9, 3], policies)).toEqual([
      { key: 'SALE-PROMO-001', version: 3, hash: 'sha256:aaa' },
      { key: 'SP-2', version: 1 },
      { key: 'KHOA-RIENG', version: 0 },
    ])
  })

  it('kiểm: khớp → không cảnh báo; bản cũ → POL-STALE-001; cùng bản khác băm / không có → POL-REF-001; không gửi → POL-REF-000', () => {
    const current = [{ key: 'SALE-PROMO-001', version: 3, hash: 'sha256:aaa' }]
    expect(checkPolicyRefs([{ key: 'SALE-PROMO-001', version: 3, hash: 'sha256:aaa' }], current)).toEqual([])
    expect(checkPolicyRefs([{ key: 'SALE-PROMO-001', version: 2 }], current).map((f) => f.code)).toEqual(['POL-STALE-001'])
    expect(checkPolicyRefs([{ key: 'SALE-PROMO-001', version: 3, hash: 'sha256:bbb' }], current).map((f) => f.code)).toEqual(['POL-REF-001'])
    expect(checkPolicyRefs([{ key: 'KHAC', version: 1 }], current).map((f) => f.code)).toEqual(['POL-REF-001'])
    expect(checkPolicyRefs(undefined, current).map((f) => f.code)).toEqual(['POL-REF-000'])
    expect(checkPolicyRefs(undefined, [])).toEqual([])
  })
})
