// Canary for the architecture gate (PH-3): plant one forbidden import at a time and prove the gate rejects it.
// Run: node --test scripts/check-architecture.test.mjs (from react/). Each canary file is removed in finally.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { rmSync, writeFileSync } from 'node:fs'

const runGate = () => spawnSync(process.execPath, ['scripts/check-architecture.mjs'], { encoding: 'utf8' })

function expectRejected(file, code, pattern) {
  writeFileSync(file, code)
  try {
    const out = runGate()
    assert.notEqual(out.status, 0, file + ' should be rejected')
    assert.match(out.stderr + out.stdout, pattern)
  } finally {
    rmSync(file, { force: true })
  }
}

test('current source passes the gate', () => {
  const out = runGate()
  assert.equal(out.status, 0, out.stderr)
  assert.match(out.stdout, /0 cycle paths/)
})

test('API hook importing the fallback feature is rejected', () => {
  expectRejected('src/api/hooks/__arch_canary__.ts',
    "import { buildLocalOrder } from '@/features/fallback/localOrder'\nexport const canary = buildLocalOrder\n",
    /src\/api\/hooks\/__arch_canary__\.ts imports src\/features\/fallback\/localOrder\.ts/)
})

test('application type-only import of the promotion feature is rejected', () => {
  expectRejected('src/application/__arch_canary__.ts',
    "import type { PricedTab } from '../features/promotions/pricing'\nexport type Canary = PricedTab\n",
    /src\/application\/__arch_canary__\.ts imports src\/features\/promotions\/pricing\.ts/)
})

test('lib dynamic import of a feature is rejected', () => {
  expectRejected('src/lib/__arch_canary__.ts',
    "export const canary = () => import('@/features/fallback/FallbackBanner')\n",
    /Lower layer imports feature: src\/lib\/__arch_canary__\.ts imports src\/features\/fallback\/FallbackBanner\.tsx/)
})

test('infrastructure import of the promotion limits feature is rejected', () => {
  expectRejected('src/infrastructure/__arch_canary__.ts',
    "import { applyPromoLimits } from '@/features/promotions/promoLimits'\nexport const canary = applyPromoLimits\n",
    /src\/infrastructure\/__arch_canary__\.ts imports src\/features\/promotions\/promoLimits\.ts/)
})
