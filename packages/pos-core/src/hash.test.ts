import { describe, expect, it } from 'vitest'
import { canonicalJson, requestHash } from './hash'

describe('requestHash', () => {
  it('không phụ thuộc thứ tự khoá và bỏ undefined', async () => {
    const a = { b: 1, a: { y: [1, 2], x: undefined } }
    const b = { a: { y: [1, 2] }, b: 1 }
    expect(canonicalJson(a)).toBe('{"a":{"y":[1,2]},"b":1}')
    expect(await requestHash(a)).toBe(await requestHash(b))
  })

  it('khác nội dung thì khác hash', async () => {
    expect(await requestHash({ qty: 1 })).not.toBe(await requestHash({ qty: 2 }))
  })
})
