// Shared helpers for the architecture conformance gates (master-prompt §17 and §22).
// Every gate receives a context that only knows a root folder and a file list, so the same
// code runs on the real repository (git ls-files) and on small canary fixtures in tests.
import { execFileSync } from 'node:child_process'
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs'
import { join, relative, resolve, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import ts from 'typescript'

export const PLUGIN_ROOT = resolve(fileURLToPath(new URL('../../..', import.meta.url)))

const posix = p => p.split(sep).join('/')

function walk(root, dir = root, out = []) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name === '.git') continue
    const full = join(dir, name)
    if (statSync(full).isDirectory()) walk(root, full, out)
    else out.push(posix(relative(root, full)))
  }
  return out
}

/** Tracked files when the root is a git checkout, otherwise every file below it. */
export function listFiles(root) {
  try {
    const out = execFileSync('git', ['-C', root, 'ls-files', '-z', '--cached'], { encoding: 'utf8', maxBuffer: 64 << 20 })
    const prefix = execFileSync('git', ['-C', root, 'rev-parse', '--show-prefix'], { encoding: 'utf8' }).trim()
    const files = out.split('\0').filter(Boolean).map(f => (prefix && f.startsWith(prefix) ? f.slice(prefix.length) : f))
    if (files.length) return files.filter(f => existsSync(join(root, f)))
  } catch { /* not a git checkout */ }
  return walk(root)
}

export function createContext(root = PLUGIN_ROOT, options = {}) {
  const files = options.files ?? listFiles(root)
  const cache = new Map()
  const read = rel => {
    if (!cache.has(rel)) cache.set(rel, readFileSync(join(root, rel), 'utf8'))
    return cache.get(rel)
  }
  const ctx = {
    root,
    files,
    php: options.php ?? process.env.PHP_BIN ?? 'php',
    zip: options.zip,
    read,
    exists: rel => files.includes(rel) || existsSync(join(root, rel)),
    abs: rel => join(root, rel),
    /** Production TypeScript of the React app and its packages (tests, specs and declarations excluded). */
    tsProduction() {
      return files.filter(f => /^react\/(src|packages\/[^/]+\/src)\/.+\.tsx?$/.test(f) && !/\.(test|spec|d)\.tsx?$/.test(f))
    },
    tsTests() {
      return files.filter(f => /^react\/(src|packages\/[^/]+\/src|e2e|e2e-wp)\/.+\.(test|spec)\.tsx?$/.test(f))
    },
    sourceFile(rel) {
      const key = 'ast:' + rel
      if (!cache.has(key)) cache.set(key, ts.createSourceFile(rel, read(rel), ts.ScriptTarget.Latest, true, rel.endsWith('x') ? ts.ScriptKind.TSX : ts.ScriptKind.TS))
      return cache.get(key)
    },
  }
  return ctx
}

export function lineOf(sourceFile, node) {
  return sourceFile.getLineAndCharacterOfPosition(node.getStart(sourceFile)).line + 1
}

export function lineAt(text, index) {
  let line = 1
  for (let i = 0; i < index; i++) if (text.charCodeAt(i) === 10) line++
  return line
}

/** Files that exist only to support tests or the fake API; they are not a business rule or client source. */
export function isNonProduction(rel) {
  return /^react\/src\/(mocks|test)\//.test(rel) || /\/testFixtures\.tsx?$/.test(rel) || /^react\/src\/features\/dev\//.test(rel)
}

/**
 * A finding is a concrete observation with a stable key. `key` must not contain line numbers so the
 * baseline survives unrelated edits. `count` lets a gate ratchet repeated occurrences in one file.
 */
export function finding(gate, data) {
  return { gate, severity: 'medium', count: 1, ...data }
}

export function loadBaseline(root = PLUGIN_ROOT) {
  const file = join(root, 'react/scripts/gates/baseline.json')
  if (!existsSync(file)) return { findings: {}, entries: {} }
  return JSON.parse(readFileSync(file, 'utf8'))
}

/**
 * Split findings into accepted (documented in the baseline) and violations (new, or more occurrences
 * than the baseline allows). Baseline entries that no longer match anything are reported as stale so a
 * fixed problem cannot silently come back under the old allowance.
 */
export function applyBaseline(gate, findings, baseline) {
  const entries = baseline.entries?.[gate] ?? {}
  const byKey = new Map()
  for (const f of findings) {
    const cur = byKey.get(f.key)
    if (cur) cur.count += f.count
    else byKey.set(f.key, { ...f })
  }
  const accepted = []
  const violations = []
  for (const f of byKey.values()) {
    const entry = entries[f.key]
    if (entry && (entry.max === undefined || f.count <= entry.max)) accepted.push({ ...f, findingId: entry.finding })
    else violations.push(entry ? { ...f, findingId: entry.finding, message: f.message + ` (baseline allows ${entry.max}, found ${f.count})` } : f)
  }
  const stale = Object.keys(entries).filter(k => !byKey.has(k))
  return { accepted, violations, stale }
}
