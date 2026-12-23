// PHP inventory shared by RULE-6, RULE-7, GATE-4 and GATE-7. Runs tests/wp-surface-scan.php once per context.
import { execFileSync } from 'node:child_process'
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { PLUGIN_ROOT } from './lib.mjs'

const SCANNER = join(PLUGIN_ROOT, 'tests/wp-surface-scan.php')

/** Runtime PHP of the plugin: what WordPress can load. Developer scripts live elsewhere. */
export function isDevPhp(rel) {
  return /^(tests|tools|react|docs)\//.test(rel)
}

export function phpScan(ctx) {
  if (ctx._phpScan) return ctx._phpScan
  const files = ctx.files.filter(f => f.endsWith('.php'))
  const dir = mkdtempSync(join(tmpdir(), 'pos-gates-'))
  try {
    const list = join(dir, 'files.txt')
    writeFileSync(list, files.join('\n'))
    const run = flags => execFileSync(ctx.php, [...flags, SCANNER, ctx.root, '@' + list], { encoding: 'utf8', maxBuffer: 256 << 20, stdio: ['ignore', 'pipe', 'pipe'] })
    let out
    try {
      out = run(['-n'])
    } catch (e) {
      // Distributions that build tokenizer as a shared extension need their php.ini (no -n).
      if (e.status !== 3) throw e
      out = run([])
    }
    ctx._phpScan = JSON.parse(out)
  } finally {
    rmSync(dir, { recursive: true, force: true })
  }
  return ctx._phpScan
}

/** Include edges between plugin files. Unresolved includes are kept with their expression text. */
export function includeGraph(ctx, dynamic = {}) {
  const scan = phpScan(ctx)
  const edges = new Map()
  const unresolved = []
  for (const [file, entry] of Object.entries(scan)) {
    const set = new Set()
    edges.set(file, set)
    for (const inc of entry.includes ?? []) {
      if (inc.resolved === 'wp-core' || inc.resolved?.startsWith('external:')) continue
      if (inc.resolved && scan[inc.resolved]) { set.add(inc.resolved); continue }
      const known = dynamic[file + '|' + inc.expr]
      if (known === 'external') continue
      if (known) { for (const target of known) if (scan[target]) set.add(target); continue }
      unresolved.push({ file, line: inc.line, expr: inc.expr, resolved: inc.resolved })
    }
  }
  // Paths handed to WordPress without include (page_template, template_include, load_template ...)
  const templateRefs = []
  for (const file of edges.keys()) {
    const text = ctx.read(file)
    for (const m of text.matchAll(/(?:TMDPOS_PLUGIN_PATH|plugin_dir_path\(__FILE__\))\s*\.\s*'([^'$]+\.php)'/g)) {
      const target = m[1].replace(/^\/+/, '')
      const line = text.slice(0, m.index).split('\n').length
      const lineText = text.split('\n')[line - 1].trim()
      if (/^(\*|\/\/|#|\/\*)/.test(lineText)) continue
      if (scan[target]) edges.get(file).add(target)
      else templateRefs.push({ file, line, target })
    }
  }
  return { edges, unresolved, templateRefs }
}

export function reachable(edges, roots) {
  const seen = new Set()
  const stack = roots.filter(r => edges.has(r))
  while (stack.length) {
    const f = stack.pop()
    if (seen.has(f)) continue
    seen.add(f)
    for (const n of edges.get(f) ?? []) stack.push(n)
  }
  return seen
}

export function cycles(edges) {
  const done = new Set(), path = [], out = []
  const visit = n => {
    if (done.has(n)) return
    const at = path.indexOf(n)
    if (at !== -1) { out.push(path.slice(at).concat(n)); return }
    path.push(n)
    for (const c of edges.get(n) ?? []) visit(c)
    path.pop()
    done.add(n)
  }
  for (const n of edges.keys()) visit(n)
  return out
}
