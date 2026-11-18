import { describe, expect, it } from 'vitest'
import pkg from '../package.json'
import { CORE_VERSION } from './version'

describe('CORE_VERSION', () => {
  it('trùng version của package', () => {
    expect(CORE_VERSION).toBe(pkg.version)
  })
})
