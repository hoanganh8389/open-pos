import { describe, expect, it } from 'vitest'
import { zSuffix, zUnits } from './stockZ'

describe('NT-BH-122 — phần tồn Z cạnh số tồn', () => {
  it('có Z → " (+6 Z)"; không có / máy chủ cũ → rỗng', () => {
    expect(zSuffix({ z: 6 })).toBe(' (+6 Z)')
    expect(zSuffix({ z: 0 })).toBe('')
    expect(zSuffix({})).toBe('')
    expect(zSuffix(undefined)).toBe('')
  })
  it('quy về ĐVT của dòng, làm tròn xuống', () => {
    expect(zUnits({ z: 13 }, 6)).toBe(2)
    expect(zSuffix({ z: 5 }, 6)).toBe('')
  })
})
