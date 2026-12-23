// Repository-wide gates: GATE-5 (secrets), GATE-1 (known regressions), GATE-11 (reproducible evidence)
// and RULE-11 / GATE-6 (CI and local gate parity).
import { execFileSync } from 'node:child_process'
import { cpSync, mkdtempSync, readFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { basename, join } from 'node:path'
import { inflateRawSync } from 'node:zlib'
import { finding, lineAt } from './lib.mjs'

// ---------------------------------------------------------------- GATE-5

export const SECRET_PATTERNS = [
  { id: 'private-key', re: /-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED )?PRIVATE KEY-----/, severity: 'critical' },
  { id: 'aws-access-key', re: /\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/, severity: 'critical' },
  { id: 'github-token', re: /\b(?:gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{60,})\b/, severity: 'critical' },
  { id: 'slack-token', re: /\bxox[abprs]-[A-Za-z0-9-]{10,}\b/, severity: 'critical' },
  { id: 'google-api-key', re: /\bAIza[0-9A-Za-z_-]{35}\b/, severity: 'high' },
  { id: 'stripe-live-key', re: /\b[sr]k_live_[0-9A-Za-z]{20,}\b/, severity: 'critical' },
  { id: 'woocommerce-key', re: /\b(?:ck|cs)_[a-f0-9]{40}\b/, severity: 'critical' },
  { id: 'jwt', re: /\beyJ[A-Za-z0-9_-]{10,}\.eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{16,}\b/, severity: 'high' },
  { id: 'php-secret-define', re: /define\(\s*['"][A-Z0-9_]*(?:SECRET|PASSWORD|API_KEY|TOKEN|PRIVATE_KEY)[A-Z0-9_]*['"]\s*,\s*['"][^'"\s]{8,}['"]\s*\)/, severity: 'critical' },
  { id: 'assigned-secret', re: /\b(?:password|passwd|secret|api[_-]?key|access[_-]?token|private[_-]?key|client[_-]?secret)\b["']?\s*(?:=>|[:=])\s*["']([^"'\s]{12,})["']/i, severity: 'high' },
]
const PLACEHOLDER = /^(x+|\*+|\.+|changeme|change-me|your[_-]?\w*|example\w*|placeholder|dummy\w*|test\w*|fake\w*|secret|password|<[^>]+>|\$\{[^}]+\}|%[A-Z_]+%)$/i
const SECRET_FILES = /(^|\/)(\.env(\.[\w.-]+)?|wp-config\.php|id_rsa|id_ed25519|[^/]+\.(pem|key|p12|pfx|jks|keystore))$/i
const BINARY = /\.(png|jpe?g|gif|webp|ico|woff2?|ttf|eot|otf|mp3|wav|zip|xlsx|docx|pdf|gz)$/i

export function scanSecrets(name, text) {
  const out = []
  if (SECRET_FILES.test(name) && !/\.env\.example$/.test(name)) out.push({ id: 'secret-file', line: 1, severity: 'critical', sample: basename(name) })
  if (text.includes('\0')) return out
  for (const p of SECRET_PATTERNS) {
    const re = new RegExp(p.re.source, p.re.flags.includes('g') ? p.re.flags : p.re.flags + 'g')
    for (const m of text.matchAll(re)) {
      if (p.id === 'assigned-secret' && PLACEHOLDER.test(m[1])) continue
      if (p.id === 'assigned-secret' && /^(?:[a-z]+\.)*[a-z_]+\(|^process\.env|^import\.meta|^get_option|^\$/i.test(m[1])) continue
      out.push({ id: p.id, line: lineAt(text, m.index), severity: p.severity, sample: m[0].slice(0, 12) + '…' })
    }
  }
  return out
}

/** Minimal ZIP reader (stored + deflate) so the release archive can be scanned without extra tools. */
export function readZip(buffer) {
  let eocd = -1
  for (let i = buffer.length - 22; i >= Math.max(0, buffer.length - 65557); i--) if (buffer.readUInt32LE(i) === 0x06054b50) { eocd = i; break }
  if (eocd < 0) throw new Error('Not a ZIP archive')
  const count = buffer.readUInt16LE(eocd + 10)
  let p = buffer.readUInt32LE(eocd + 16)
  const entries = []
  for (let n = 0; n < count; n++) {
    if (buffer.readUInt32LE(p) !== 0x02014b50) throw new Error('Corrupt central directory')
    const method = buffer.readUInt16LE(p + 10)
    const size = buffer.readUInt32LE(p + 20)
    const nameLen = buffer.readUInt16LE(p + 28), extraLen = buffer.readUInt16LE(p + 30), commentLen = buffer.readUInt16LE(p + 32)
    const local = buffer.readUInt32LE(p + 42)
    const name = buffer.toString('utf8', p + 46, p + 46 + nameLen)
    p += 46 + nameLen + extraLen + commentLen
    if (name.endsWith('/')) continue
    const dataStart = local + 30 + buffer.readUInt16LE(local + 26) + buffer.readUInt16LE(local + 28)
    const raw = buffer.subarray(dataStart, dataStart + size)
    entries.push({ name, read: () => (method === 0 ? raw : method === 8 ? inflateRawSync(raw) : Buffer.alloc(0)) })
  }
  return entries
}

export const gate5 = {
  id: 'GATE-5',
  title: 'No exposed secrets (tracked files, react/dist, release ZIP)',
  run(ctx) {
    const findings = []
    const stats = { trackedFilesScanned: 0, distFilesScanned: 0, zipEntriesScanned: 0, zip: ctx.zip ?? 'not provided' }
    const report = (where, file, hits) => {
      for (const h of hits) findings.push(finding('GATE-5', { key: h.id + ':' + where + ':' + file, file: where === 'zip' ? 'zip:' + file : file, line: h.line, severity: h.severity, message: 'Possible ' + h.id + ' (' + h.sample + ') in ' + where, action: 'Rotate the credential, remove it from history and read it from wp-config/env at runtime.' }))
    }
    for (const f of ctx.files) {
      if (BINARY.test(f)) { if (SECRET_FILES.test(f)) report('tracked', f, scanSecrets(f, '')); continue }
      if (f.startsWith('react/dist/')) stats.distFilesScanned++
      else stats.trackedFilesScanned++
      report('tracked', f, scanSecrets(f, ctx.read(f)))
    }
    if (ctx.zip) {
      for (const e of readZip(readFileSync(ctx.zip))) {
        stats.zipEntriesScanned++
        const name = e.name.replace(/^[^/]+\//, '')
        report('zip', name, scanSecrets(name, BINARY.test(name) ? '' : e.read().toString('utf8')))
      }
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- GATE-1

export const gate1 = {
  id: 'GATE-1',
  title: 'No known critical financial regression',
  run(ctx) {
    const findings = []
    const stats = { regressionRows: 0, p0Rows: 0, p0RowsWithExistingTest: 0, checklistRegressions: 0 }
    const rel = 'docs/view-framework/REGRESSIONS.md'
    const byName = new Map(ctx.files.map(f => [basename(f), f]))
    const lines = ctx.read(rel).split(/\r?\n/)
    lines.forEach((line, i) => {
      if (!/^\| [A-Z]/.test(line) || /^\| Mã |^\|---/.test(line)) return
      const cells = line.split('|').slice(1, -1).map(s => s.trim())
      stats.regressionRows++
      if (!/\bP0\b/.test(cells[1] ?? '')) return
      stats.p0Rows++
      const refs = [...line.matchAll(/([\w./-]+\.(?:test|spec)\.tsx?|tests\/[\w.-]+\.php|test-[\w-]+\.php)/g)].map(m => m[1])
      const existing = refs.filter(r => ctx.exists(r) || ctx.exists('react/' + r) || byName.has(basename(r)))
      if (existing.length) { stats.p0RowsWithExistingTest++; return }
      findings.push(finding('GATE-1', { key: 'p0-without-test:' + cells[0], file: rel, line: i + 1, severity: 'critical', message: 'P0 regression ' + cells[0] + ' has no existing reproduction test' + (refs.length ? ' (referenced: ' + refs.join(', ') + ')' : ''), action: 'Add the reproduction test and reference it in REGRESSIONS.md.' }))
    })
    const checklist = 'docs/view-framework/ACCEPTANCE-CHECKLIST.md'
    if (ctx.exists(checklist)) {
      ctx.read(checklist).split(/\r?\n/).forEach((line, i) => {
        const c = line.split('|').map(s => s.trim())
        if (c[8] === 'REGRESSION') {
          stats.checklistRegressions++
          findings.push(finding('GATE-1', { key: 'checklist-regression:' + c[1], file: checklist, line: i + 1, severity: 'critical', message: c[1] + ' is in REGRESSION state', action: 'Fix and re-verify.' }))
        }
      })
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- GATE-11

function git(ctx, args) {
  try { return execFileSync('git', ['-C', ctx.root, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim() } catch { return null }
}

export const gate11 = {
  id: 'GATE-11',
  title: 'Final score is supported by reproducible evidence',
  run(ctx) {
    const findings = []
    const stats = { verifiedRows: 0, verifiedShaReachable: 0, scoreboardReproducible: null }
    const checklist = 'docs/view-framework/ACCEPTANCE-CHECKLIST.md'
    const inGit = git(ctx, ['rev-parse', '--is-inside-work-tree']) === 'true'
    ctx.read(checklist).split(/\r?\n/).forEach((line, i) => {
      const c = line.split('|').map(s => s.trim())
      if (c[8] !== 'VERIFIED') return
      stats.verifiedRows++
      const sha = c[11]
      const ok = /^[a-f0-9]{40}$/.test(sha) && (!inGit || (git(ctx, ['cat-file', '-e', sha + '^{commit}']) !== null && git(ctx, ['merge-base', '--is-ancestor', sha, 'HEAD']) !== null))
      if (ok) stats.verifiedShaReachable++
      else findings.push(finding('GATE-11', { key: 'verified-sha:' + c[1], file: checklist, line: i + 1, severity: 'critical', message: c[1] + ' is VERIFIED with SHA ' + sha + ' that is not a commit in the history of HEAD', action: 'Record the commit that produced the evidence.' }))
    })
    // Regenerate the scoreboard from the committed inputs in a scratch copy and compare.
    const dir = 'docs/view-framework'
    if (ctx.exists(dir + '/report.mjs') && ctx.exists(dir + '/SCOREBOARD.md')) {
      const tmp = mkdtempSync(join(tmpdir(), 'pos-score-'))
      try {
        cpSync(ctx.abs(dir), tmp, { recursive: true })
        execFileSync(process.execPath, [join(tmp, 'report.mjs')], { stdio: 'ignore' })
        const norm = s => s.replace(/\r\n/g, '\n')
        stats.scoreboardReproducible = norm(readFileSync(join(tmp, 'SCOREBOARD.md'), 'utf8')) === norm(ctx.read(dir + '/SCOREBOARD.md'))
      } catch (e) {
        stats.scoreboardReproducible = false
        stats.reportError = String(e.message).slice(0, 200)
      } finally {
        rmSync(tmp, { recursive: true, force: true })
      }
      if (!stats.scoreboardReproducible) findings.push(finding('GATE-11', { key: 'scoreboard-drift', file: dir + '/SCOREBOARD.md', line: 1, severity: 'high', message: 'Running report.mjs on the committed checklist does not reproduce the committed SCOREBOARD.md', action: 'Run node docs/view-framework/report.mjs and commit the result with the checklist change.' }))
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-11 / GATE-6

const norm = s => s.replace(/npm\.cmd/g, 'npm').replace(/\$phpCommand|& \$phpCommand/g, 'php').replace(/^& /, '').replace(/ -- "--workers=\$BrowserWorkers"/, '').replace(/\s+/g, ' ').replace(/ \$phpCommand$/, ' php').trim()

export function ciSteps(yml) {
  const job = yml.split(/\n {2}package:/)[0]
  return [...job.matchAll(/^\s+- run: (.+)$/gm)].map(m => norm(m[1])).filter(s => s !== 'npm ci')
}

export function localSteps(ps1) {
  return [...ps1.matchAll(/Invoke-Gate \{ (.+?) \}\s*$/gm)].map(m => norm(m[1])).filter(s => !/^(git|tar|npm ci)\b/.test(s))
}

export const rule11 = {
  id: 'RULE-11',
  title: 'No unexplained CI failures (every CI check is reproducible by the local gate script)',
  run(ctx) {
    const ci = ciSteps(ctx.read('.github/workflows/ci.yml'))
    const local = localSteps(ctx.read('tools/Invoke-PosLocalChecks.ps1'))
    const strip = s => s.replace(/ php$/, '').replace(/^php -n /, 'php -n ')
    const localSet = new Set(local.map(strip))
    const missing = ci.filter(s => !localSet.has(strip(s)) && !/report\.mjs/.test(s))
    const findings = missing.map(s => finding('RULE-11', { key: 'ci-step-not-local:' + s, file: 'tools/Invoke-PosLocalChecks.ps1', line: 1, severity: 'high', message: 'CI step "' + s + '" has no local equivalent, so a CI failure there cannot be reproduced locally', action: 'Add the same command to Invoke-PosLocalChecks.ps1.' }))
    return { stats: { ciSteps: ci.length, localSteps: local.length, ciStepsWithoutLocalEquivalent: missing.length }, findings }
  },
}
