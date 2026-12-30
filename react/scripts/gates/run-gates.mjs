#!/usr/bin/env node
// Architecture conformance gates (master-prompt §17) and final hard gates (§22).
//
//   node scripts/gates/run-gates.mjs                 static gates, fail on findings not in baseline.json
//   node scripts/gates/run-gates.mjs --suite         also run the composed suites (GATE-3, GATE-8, RULE-6 TS)
//   node scripts/gates/run-gates.mjs --only RULE-2,GATE-5 --zip ../../tgs_pos-release.zip --json out.json
//   node scripts/gates/run-gates.mjs --update-snapshot   refresh GATE-7 snapshot after a reviewed removal
//
// PHP is taken from --php, then PHP_BIN, then `php` on PATH.
import { execFileSync } from 'node:child_process'
import { writeFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { pathToFileURL } from 'node:url'
import { applyBaseline, createContext, loadBaseline, PLUGIN_ROOT } from './lib.mjs'
import { groupFor } from './findings.mjs'
import { gate4, gate7, rule6Php, rule7 } from './php-gates.mjs'
import { gate1, gate11, gate5, rule11 } from './repo-gates.mjs'
import { gate2, rule1, rule10, rule2, rule3, rule4, rule5, rule8, rule9 } from './ts-gates.mjs'

export const STATIC_GATES = [rule1, rule2, rule3, rule4, rule5, rule6Php, rule7, rule8, rule9, rule10, rule11, gate1, gate2, gate4, gate5, gate7, gate11]

function composed(ctx) {
  const react = join(ctx.root, 'react')
  const node = (...args) => [process.execPath, args]
  return {
    'RULE-6': [node('scripts/check-architecture.mjs')],
    'GATE-3': [node('scripts/check-api-contract.mjs'), node('scripts/check-wp-rest-contract.mjs', ctx.php), node('--test', 'scripts/check-api-contract.test.mjs')],
    'GATE-8': [
      node('node_modules/vitest/vitest.mjs', 'run'),
      node('--test', 'scripts/check-api-contract.test.mjs', '../tools/reconcile-pos.test.mjs', '../tools/reconcile-fallback.test.mjs', '../tools/trace-legacy-scripts.test.mjs', 'scripts/gates/gates.test.mjs'),
      [ctx.php, ['-n', '../tests/test-price-rules.php']],
      // G5 — cổng TG: luật kiểm đơn PHP == TS trên ~1.000 giỏ mẫu (tests/golden-carts/gio-mau.json).
      [ctx.php, ['-n', '../tests/test-gio-mau.php']],
      // G7 — cổng khuyến mãi tại chỗ: 12 khuôn Core + evaluatePolicies PHP == TS (vectors Core + ~1.000 giỏ BH18, tests/golden-carts/km-*.json).
      [ctx.php, ['-n', '../tests/test-km-mau.php']],
      // G8 — cổng hoàn / đổi: luật trả của kế toán PHP == TS (tests/golden-carts/tra-mau.json).
      [ctx.php, ['-n', '../tests/test-tra-mau.php']],
      // G7 — cổng bill Z: luật gắn / tách bill Z của kế toán PHP == TS (tests/golden-carts/z-mau.json).
      [ctx.php, ['-n', '../tests/test-z-mau.php']],
      [ctx.php, ['-n', '../tests/test-legacy-route-parity.php']],
    ],
    cwd: react,
  }
}

function runCommand(cwd, [cmd, args]) {
  const started = Date.now()
  try {
    const out = execFileSync(cmd, args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 256 << 20 })
    return { command: [cmd === process.execPath ? 'node' : cmd, ...args].join(' '), ok: true, ms: Date.now() - started, tail: out.trim().split(/\r?\n/).slice(-3).join(' | ') }
  } catch (e) {
    const out = String(e.stdout ?? '') + String(e.stderr ?? '')
    return { command: [cmd === process.execPath ? 'node' : cmd, ...args].join(' '), ok: false, ms: Date.now() - started, tail: out.trim().split(/\r?\n/).slice(-8).join(' | ') }
  }
}

export function runGates(ctx, options = {}) {
  const baseline = options.baseline ?? loadBaseline(ctx.root)
  const only = options.only ? new Set(options.only) : null
  const results = []
  for (const gate of STATIC_GATES) {
    if (only && !only.has(gate.id)) continue
    const started = Date.now()
    let res
    try {
      res = gate.run(ctx, options)
    } catch (e) {
      res = { stats: {}, findings: [], error: String(e.stack ?? e) }
    }
    const { accepted, violations, stale: staleAll } = applyBaseline(gate.id, res.findings, baseline)
    // Release-archive entries are only checked when --zip is given.
    const stale = ctx.zip ? staleAll : staleAll.filter(k => !k.includes(':zip:'))
    results.push({ id: gate.id, title: gate.title, ms: Date.now() - started, stats: res.stats, notes: res.notes ?? [], error: res.error, findings: res.findings.length, accepted, violations, stale, ok: !res.error && !violations.length && !stale.length })
  }
  // GATE-6 is the same parity proof as RULE-11 plus the CI run status recorded by the caller.
  const r11 = results.find(r => r.id === 'RULE-11')
  if (r11 && (!only || only.has('GATE-6'))) results.push({ ...r11, id: 'GATE-6', title: 'No unexplained CI failure (local reproduction of every CI step; CI runner status reported separately)' })
  if (options.suite) {
    const plan = composed(ctx)
    for (const [id, commands] of Object.entries(plan)) {
      if (id === 'cwd' || (only && !only.has(id))) continue
      const runs = commands.map(c => runCommand(plan.cwd, c))
      const existing = results.find(r => r.id === id)
      if (existing) { existing.commands = runs; existing.ok &&= runs.every(r => r.ok) }
      else results.push({ id, title: id === 'GATE-3' ? 'No broken required API contract' : 'All applicable critical acceptance tests pass (non-browser suites)', commands: runs, accepted: [], violations: [], stale: [], ok: runs.every(r => r.ok) })
    }
  }
  return results
}

function parseArgs(argv) {
  const o = {}
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i]
    if (a === '--suite') o.suite = true
    else if (a === '--update-snapshot') o.updateSnapshot = true
    else if (a === '--verbose') o.verbose = true
    else if (a === '--write-baseline') o.writeBaseline = true
    else if (a === '--only') o.only = argv[++i].split(',')
    else if (a === '--json') o.json = argv[++i]
    else if (a === '--zip') o.zip = argv[++i]
    else if (a === '--php') o.php = argv[++i]
    else if (a === '--root') o.root = argv[++i]
    else throw new Error('Unknown option ' + a)
  }
  return o
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  const o = parseArgs(process.argv.slice(2))
  const ctx = createContext(o.root ?? PLUGIN_ROOT, { php: o.php, zip: o.zip })
  if (o.writeBaseline) {
    // Accept only findings that belong to a documented group in findings.mjs; anything else stays a violation.
    const all = runGates(ctx, { ...o, baseline: { entries: {} } })
    const entries = {}
    for (const r of all) {
      if (r.id === 'GATE-6') continue
      for (const f of r.violations) {
        const g = groupFor(r.id, f.key)
        if (!g) continue
        entries[r.id] ??= {}
        entries[r.id][f.key] = { finding: g[2], ...(g[4] ? { max: f.count } : {}), note: g[3] }
      }
    }
    const file = join(ctx.root, 'react/scripts/gates/baseline.json')
    writeFileSync(file, JSON.stringify({ generated: 'node scripts/gates/run-gates.mjs --write-baseline', entries }, null, 2) + '\n')
    console.log('Wrote ' + file)
  }
  const results = runGates(ctx, o)
  let failed = 0
  for (const r of results) {
    if (!r.ok) failed++
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.id.padEnd(7)} ${r.title}`)
    if (r.stats) console.log('       stats ' + JSON.stringify(r.stats))
    if (r.findings !== undefined) console.log(`       findings ${r.findings} · accepted by baseline ${r.accepted.length} · new ${r.violations.length} · stale baseline ${r.stale.length}`)
    for (const c of r.commands ?? []) console.log(`       ${c.ok ? 'ok  ' : 'FAIL'} ${c.command} (${c.ms} ms) ${c.ok ? '' : c.tail}`)
    if (r.error) console.log('       ERROR ' + r.error)
    for (const v of r.violations) console.log(`       NEW ${v.severity} ${v.file}:${v.line} ${v.message}\n           key=${v.key}\n           action: ${v.action}`)
    for (const s of r.stale) console.log(`       STALE baseline entry ${s} no longer matches; remove it from baseline.json`)
    if (o.verbose) for (const a of r.accepted) console.log(`       known ${a.findingId} ${a.severity} ${a.file}:${a.line} ${a.message}`)
    for (const n of r.notes ?? []) console.log('       note ' + n)
  }
  if (o.json) writeFileSync(o.json, JSON.stringify(results, null, 2))
  console.log(`${results.length - failed}/${results.length} gates pass`)
  process.exitCode = failed ? 1 : 0
}
