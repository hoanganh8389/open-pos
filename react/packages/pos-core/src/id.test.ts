import { describe, expect, it } from 'vitest'
import { uuidv7, uuidv7Timestamp } from './id'

describe('uuidv7', () => {
  it('đúng định dạng version 7, variant 10', () => {
    expect(uuidv7()).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
  })

  it('mang thời gian tạo và sắp theo thời gian', () => {
    const t = Date.UTC(2026, 9, 28, 8, 0, 0)
    expect(uuidv7Timestamp(uuidv7(t))).toBe(t)
    expect(uuidv7(t) < uuidv7(t + 1)).toBe(true)
  })
})
