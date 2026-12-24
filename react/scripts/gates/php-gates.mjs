// PHP side gates: RULE-6 (include cycles), RULE-7 (obsolete execution paths), GATE-4 (authorization)
// and GATE-7 (required WordPress surface snapshot).
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { finding } from './lib.mjs'
import { cycles, includeGraph, isDevPhp, phpScan, reachable } from './php.mjs'
import { tsGraph } from './ts-graph.mjs'

const DEFAULT_CONFIG = JSON.parse(readFileSync(new URL('./config.json', import.meta.url), 'utf8'))

/** Gate configuration: the one next to this script, overridden by a config.json in the checked root. */
export function loadConfig(ctx) {
  const file = join(ctx.root, 'react/scripts/gates/config.json')
  return existsSync(file) ? { ...DEFAULT_CONFIG, ...JSON.parse(readFileSync(file, 'utf8')) } : DEFAULT_CONFIG
}

function dynamicMap(ctx, config) {
  const out = {}
  for (const [k, v] of Object.entries(config.dynamicIncludes ?? {})) {
    out[k] = v === 'shop-theme' ? ctx.files.filter(f => /^templates\/front\/partials\/shop-theme\/theme-[^/]+\.php$/.test(f)) : v
  }
  return out
}

/** Classification per file from docs/view-framework/MIGRATION.md (first column path, second class). */
export function migrationClasses(ctx) {
  const rel = 'docs/view-framework/MIGRATION.md'
  const map = new Map()
  if (!ctx.exists(rel)) return map
  for (const m of ctx.read(rel).matchAll(/^\| ([^|]+?) \| (KEEP|MIGRATE|GENERATED|UNKNOWN|REMOVE) \|/gm)) map.set(m[1].trim(), m[2])
  return map
}

export const rule6Php = {
  id: 'RULE-6',
  title: 'No circular dependencies (PHP include graph + TS runtime graph of src and packages incl. dynamic import; check-architecture.mjs also runs in npm run check)',
  run(ctx) {
    const { edges } = includeGraph(ctx, dynamicMap(ctx, loadConfig(ctx)))
    const found = cycles(edges)
    let edgeCount = 0
    for (const s of edges.values()) edgeCount += s.size
    const findings = found.map(c => finding('RULE-6', {
      key: 'php-cycle:' + [...c].slice(0, -1).sort().join('>'),
      file: c[0], line: 0, severity: 'high',
      message: 'PHP include cycle ' + c.join(' -> '),
      action: 'Break the cycle: move shared declarations into a file both sides include.',
    }))
    const ts = tsGraph(ctx)
    const tsCycles = cycles(ts.edges)
    let tsEdges = 0
    for (const s of ts.edges.values()) tsEdges += s.size
    for (const c of tsCycles) findings.push(finding('RULE-6', { key: 'ts-cycle:' + [...c].slice(0, -1).sort().join('>'), file: c[0], line: 0, severity: 'high', message: 'TypeScript runtime import cycle ' + c.join(' -> '), action: 'Move the shared piece into a lower layer.' }))
    for (const o of ts.opaque) findings.push(finding('RULE-6', { key: 'opaque-dynamic-import:' + o.file + '|' + o.text, file: o.file, line: o.line, severity: 'medium', message: 'import() with a non-literal specifier cannot be checked for cycles: ' + o.text, action: 'Use a literal specifier (map of lazy imports).' }))
    return { stats: { phpFiles: edges.size, includeEdges: edgeCount, phpCycles: found.length, tsModules: ts.edges.size, tsEdges, dynamicImports: ts.dynamic, opaqueDynamicImports: ts.opaque.length, tsCycles: tsCycles.length }, findings }
  },
}

export const rule7 = {
  id: 'RULE-7',
  title: 'No obsolete PHP execution paths',
  run(ctx) {
    const config = loadConfig(ctx)
    const { edges, unresolved, templateRefs } = includeGraph(ctx, dynamicMap(ctx, config))
    const roots = (config.phpRoots ?? ['bizgpt-pos.php']).filter(r => edges.has(r))
    const live = reachable(edges, roots)
    const classes = migrationClasses(ctx)
    const runtime = [...edges.keys()].filter(f => !isDevPhp(f))
    const findings = []
    const stats = { runtimePhp: runtime.length, reachable: 0, keepUnreachable: 0, unresolvedIncludes: 0 }
    for (const f of runtime) {
      const cls = classes.get(f)
      if (cls === 'REMOVE') {
        findings.push(finding('RULE-7', { key: 'removed-still-present:' + f, file: f, line: 1, severity: 'high', message: 'MIGRATION.md marks this file REMOVE but it is still in the tree', action: 'Delete the file or reclassify it with evidence.' }))
      }
      if (live.has(f)) { stats.reachable++; continue }
      if (cls === 'KEEP') { stats.keepUnreachable++; continue }
      findings.push(finding('RULE-7', {
        key: 'unreachable:' + f, file: f, line: 1, severity: 'high',
        message: 'Runtime PHP is not reachable from ' + roots.join(', ') + ' and not classified KEEP (' + (cls ?? 'unclassified') + ')',
        action: 'Prove the loader (add it to config.dynamicIncludes) or classify and retire the file.',
      }))
    }
    for (const u of unresolved) {
      if (isDevPhp(u.file)) continue
      stats.unresolvedIncludes++
      const missing = u.resolved && !u.resolved.startsWith('external:')
      findings.push(finding('RULE-7', {
        key: (missing ? 'missing-include:' : 'dynamic-include:') + u.file + '|' + u.expr, file: u.file, line: u.line,
        severity: missing ? 'high' : 'low',
        message: missing ? 'Include target ' + u.resolved + ' does not exist in the plugin' : 'Include expression cannot be resolved statically: ' + u.expr,
        action: missing ? 'Restore the file or remove the dead branch that includes it.' : 'Document the targets in react/scripts/gates/config.json dynamicIncludes.',
      }))
    }
    const reported = new Set(unresolved.map(u => u.file + '|' + u.resolved))
    for (const r of templateRefs) {
      if (isDevPhp(r.file) || reported.has(r.file + '|' + r.target)) continue
      stats.missingTemplateRefs = (stats.missingTemplateRefs ?? 0) + 1
      findings.push(finding('RULE-7', { key: 'missing-template:' + r.file + '|' + r.target, file: r.file, line: r.line, severity: 'medium', message: 'Path to removed file ' + r.target + ' is still handed to WordPress', action: 'Remove the stale branch (or prove the React shell always intercepts first) and keep the page redirect test.' }))
    }
    // The WordPress trace (docs/view-framework/runtime.json) lists files really loaded on a test site.
    const traceFile = 'docs/view-framework/runtime.json'
    if (ctx.exists(traceFile)) {
      const traced = Object.keys(JSON.parse(ctx.read(traceFile)))
      stats.tracedAtRuntime = traced.length
      const gap = traced.filter(f => edges.has(f) && !live.has(f))
      stats.tracedButStaticallyUnreachable = gap.length
      for (const f of gap) findings.push(finding('RULE-7', { key: 'trace-gap:' + f, file: f, line: 1, severity: 'low', message: 'Loaded in the WordPress trace but not reachable in the static include graph', action: 'Add the loader to config.dynamicIncludes so the static graph matches runtime.' }))
    }
    return { stats, findings }
  },
}

function functionIndex(scan) {
  const index = new Map()
  for (const [file, entry] of Object.entries(scan)) for (const [name, fn] of Object.entries(entry.functions ?? {})) index.set(name, { ...fn, file })
  return index
}

/** Every function name reachable from `start` through self::/Class:: and plain calls (max depth 4). */
function callClosure(index, start, depth = 4) {
  const names = new Set()
  const visit = (key, d) => {
    const fn = index.get(key)
    if (!fn || d < 0) return
    const cls = key.includes('::') ? key.split('::')[0] : null
    for (const call of fn.calls) {
      let target = call
      if (call.includes('::')) {
        const [owner, m] = call.split('::')
        target = (['self', 'static', '__CLASS__', 'parent'].includes(owner) && cls ? cls : owner) + '::' + m
        names.add(m.toLowerCase())
      }
      names.add(target.toLowerCase())
      if (!names.has('visited:' + target)) { names.add('visited:' + target); visit(target, d - 1) }
    }
  }
  names.add('visited:' + start)
  visit(start, depth)
  return names
}

function callbackTarget(text, cls) {
  const t = text.replace(/\s+/g, '')
  let m = t.match(/^(?:\[|array\()(__CLASS__|\$this|self::class|static::class|'([A-Za-z_\\]+)'|([A-Za-z_\\]+)::class|\$[a-z_]+),'([A-Za-z_0-9]+)'(?:\]|\))$/i)
  if (m) return ((m[2] || m[3]) ?? cls) + '::' + m[4]
  m = t.match(/^'([A-Za-z_0-9]+)'$/)
  if (m) return m[1]
  return null
}

export const gate4 = {
  id: 'GATE-4',
  title: 'No authorization bypass (REST permission callbacks, AJAX nonce + capability, direct-access guards)',
  run(ctx) {
    const config = loadConfig(ctx)
    const scan = phpScan(ctx)
    const index = functionIndex(scan)
    const auth = new Set(config.authPrimitives ?? [])
    const caps = new Set(config.capabilityPrimitives ?? [])
    const nonces = new Set(config.nonceCalls ?? [])
    const findings = []
    const stats = { restRoutes: 0, restEndpoints: 0, publicEndpoints: 0, loginOnlyEndpoints: 0, ajaxActions: 0, noprivActions: 0, ajaxWithoutNonce: 0, ajaxWithoutCapability: 0, shippedPhp: 0, unguardedShippedPhp: 0 }
    const ajax = new Map()
    const has = (set, names) => [...names].some(n => set.has(n) || set.has(n.split('::').pop()))
    for (const [file, entry] of Object.entries(scan)) {
      if (isDevPhp(file)) continue
      const source = ctx.read(file)
      for (const call of entry.calls ?? []) {
        if (call.fn !== 'register_rest_route') continue
        stats.restRoutes++
        const route = (call.args[0]?.text ?? '') + (call.args[1]?.text ?? '')
        const opts = call.args[2]?.text ?? ''
        const methods = (opts.match(/'methods'=>/g) ?? []).length || 1
        const perms = [...opts.matchAll(/'permission_callback'=>((?:static\s*)?function\s*\([^)]*\)\s*\{.*?\}|\[[^\]]*\]|array\([^)]*\)|'[^']*'|\$[A-Za-z_]+)/g)].map(m => m[1])
        stats.restEndpoints += methods
        const base = { file, line: call.line }
        if (perms.length < methods) {
          findings.push(finding('GATE-4', { ...base, key: 'rest-no-permission:' + file + '|' + route, severity: 'critical', message: 'register_rest_route ' + route + ' has an endpoint without permission_callback', action: 'Add a permission_callback that checks the user and shop.' }))
          continue
        }
        for (let p of perms) {
          if (/^\$/.test(p)) {
            const m = source.match(new RegExp('\\' + p + '\\s*=\\s*((?:static\\s+)?function\\s*\\([^)]*\\)\\s*\\{[\\s\\S]*?\\n\\s*\\};|[^;]+;)'))
            p = m ? m[1].replace(/\s+/g, '').replace(/;$/, '') : p
          }
          if (/__return_true/.test(p)) {
            stats.publicEndpoints++
            const reason = config.publicRoutes?.[route]
            if (!reason) findings.push(finding('GATE-4', { ...base, key: 'rest-public:' + file + '|' + route, severity: 'critical', message: 'Public endpoint ' + route + ' (__return_true) without a documented reason', action: 'Require authentication or document the reason in config.publicRoutes.' }))
            continue
          }
          let names
          const target = callbackTarget(p, call.class)
          if (target) names = callClosure(index, target)
          else names = new Set([...p.matchAll(/([A-Za-z_]+)\(/g)].map(m => m[1].toLowerCase()))
          if (target && !index.has(target)) {
            findings.push(finding('GATE-4', { ...base, key: 'rest-missing-callback:' + file + '|' + route + '|' + target, severity: 'high', message: 'permission_callback ' + target + ' is not defined in the plugin', action: 'Point the route at an existing permission method.' }))
            continue
          }
          if (!has(auth, names)) {
            findings.push(finding('GATE-4', { ...base, key: 'rest-no-auth:' + file + '|' + route + '|' + p, severity: 'critical', message: 'permission_callback for ' + route + ' calls no authentication primitive', action: 'Check is_user_logged_in()/current_user_can() or a signature with hash_equals().' }))
          } else if (!has(caps, names)) {
            stats.loginOnlyEndpoints++
            findings.push(finding('GATE-4', { ...base, key: 'rest-login-only:' + file + '|' + route, severity: 'medium', message: 'Endpoint ' + route + ' only checks that a user is logged in; no capability or shop permission is checked', action: 'Add the POS permission check (TGS_POS_Permission::current_user_can_use_pos) after review of who must call it.' }))
          }
        }
      }
      for (const call of entry.calls ?? []) {
        if (call.fn !== 'add_action') continue
        const hook = call.args[0]?.literal
        if (!hook || !/^wp_ajax_/.test(hook)) continue
        const nopriv = hook.startsWith('wp_ajax_nopriv_')
        const action = hook.replace(/^wp_ajax_(nopriv_)?/, '')
        const target = callbackTarget(call.args[1]?.text ?? '', call.class)
        const a = ajax.get(action) ?? { action, nopriv: false, handlers: [], file, line: call.line }
        a.nopriv ||= nopriv
        a.handlers.push({ file, line: call.line, target, text: call.args[1]?.text ?? '' })
        ajax.set(action, a)
      }
    }
    // Central AJAX guard: a shipped callback on admin_init (admin-ajax.php runs it before wp_ajax_{action}) that checks
    // wp_doing_ajax() and reaches a capability primitive covers the capability check of every action except the ones its
    // class lists as open (const AJAX_OPEN = [...]); those keep the per-handler check.
    let centralGuard = null
    for (const [file, entry] of Object.entries(scan)) {
      if (isDevPhp(file)) continue
      for (const call of entry.calls ?? []) {
        if (call.fn !== 'add_action' || call.args[0]?.literal !== 'admin_init') continue
        const target = callbackTarget(call.args[1]?.text ?? '', call.class)
        if (!target || !index.has(target)) continue
        const names = callClosure(index, target)
        if (!names.has('wp_doing_ajax') || !has(caps, names)) continue
        const guardFile = index.get(target).file
        const list = ctx.read(guardFile).match(/const\s+AJAX_OPEN\s*=\s*\[([\s\S]*?)\];/)?.[1] ?? ''
        centralGuard = { target, open: new Set([...list.matchAll(/'([a-z0-9_]+)'/g)].map(m => m[1])) }
      }
    }
    stats.ajaxCentralGuard = centralGuard ? centralGuard.target : null
    // WordPress runs every callback hooked to an action, so nonce and capability are judged per action.
    for (const a of ajax.values()) {
      stats.ajaxActions++
      if (a.nopriv) stats.noprivActions++
      const base = { file: a.file, line: a.line }
      if (a.nopriv && !config.publicAjax?.[a.action]) {
        findings.push(finding('GATE-4', { ...base, key: 'ajax-nopriv:' + a.action, severity: 'high', message: 'AJAX action ' + a.action + ' is open to anonymous visitors (wp_ajax_nopriv_) without a documented reason', action: 'Remove the nopriv hook or document why it must be public in config.publicAjax.' }))
      }
      const resolved = a.handlers.filter(h => h.target && index.has(h.target))
      for (const h of a.handlers.filter(h => !h.target || !index.has(h.target))) {
        findings.push(finding('GATE-4', { file: h.file, line: h.line, key: 'ajax-unresolved:' + a.action + '|' + h.text, severity: 'low', message: 'AJAX callback for ' + a.action + ' could not be resolved statically (' + h.text + ')', action: 'Use a [__CLASS__, method] callback so the handler can be audited.' }))
      }
      if (!resolved.length) continue
      const per = resolved.map(h => {
        const names = callClosure(index, h.target)
        return {
          h,
          nonce: [...names].some(n => nonces.has(n) || /nonce/.test(n)),
          cap: [...names].some(n => caps.has(n) || caps.has(n.split('::').pop()) || /permission|can_use|verify_access|can_manage|user_can|can_view/.test(n)),
        }
      })
      if (per.every(p => /Activity_Hook::/.test(p.h.target))) {
        findings.push(finding('GATE-4', { ...base, key: 'ajax-orphan-hook:' + a.action, severity: 'low', message: 'Only the activity logger listens to AJAX ' + a.action + '; no handler for it is registered in this plugin', action: 'Drop the orphan logging hook (RULE-7 obsolete path).' }))
        continue
      }
      const main = per.filter(p => !/Activity_Hook::/.test(p.h.target))
      if (!main.some(p => p.nonce)) {
        stats.ajaxWithoutNonce++
        findings.push(finding('GATE-4', { ...base, key: 'ajax-no-nonce:' + a.action, severity: 'high', message: 'AJAX ' + a.action + ' (' + main.map(p => p.h.target).join(', ') + ') never verifies a nonce', action: 'Call check_ajax_referer() before any state change.' }))
      }
      if (!main.some(p => p.cap) && !(centralGuard && !centralGuard.open.has(a.action))) {
        stats.ajaxWithoutCapability++
        findings.push(finding('GATE-4', { ...base, key: 'ajax-no-capability:' + a.action, severity: a.nopriv ? 'high' : 'medium', message: 'AJAX ' + a.action + ' (' + main.map(p => p.h.target).join(', ') + ') checks no capability or POS permission (login + nonce only)', action: 'Check current_user_can() or TGS_POS_Permission for the shop.' }))
      }
    }
    // Every PHP file shipped in the release ZIP (react/ is stripped to dist; docs/view-framework excluded)
    for (const [file, entry] of Object.entries(scan)) {
      if (/^react\//.test(file) || /^docs\/view-framework\//.test(file)) continue
      stats.shippedPhp++
      if (entry.guard?.state === 'unguarded') {
        stats.unguardedShippedPhp++
        findings.push(finding('GATE-4', { key: 'unguarded:' + file, file, line: entry.guard.line, severity: isDevPhp(file) ? 'high' : 'critical', message: 'PHP file shipped in the release runs code when requested directly over HTTP (no ABSPATH or CLI guard before the first statement)', action: isDevPhp(file) ? 'Add `if (PHP_SAPI !== \'cli\') exit;` as the first statement.' : 'Add `defined(\'ABSPATH\') || exit;` as the first statement.' }))
      }
    }
    return { stats, findings }
  },
}

const SURFACE = {
  add_shortcode: c => 'shortcode:' + (c.args[0]?.literal ?? c.args[0]?.text),
  register_activation_hook: c => 'activation:' + (c.args[1]?.text ?? ''),
  register_deactivation_hook: c => 'deactivation:' + (c.args[1]?.text ?? ''),
  register_uninstall_hook: c => 'uninstall:' + (c.args[1]?.text ?? ''),
  wp_schedule_event: c => 'cron:' + (c.args[2]?.literal ?? c.args[2]?.text),
  wp_schedule_single_event: c => 'cron-single:' + (c.args[1]?.literal ?? c.args[1]?.text),
  add_menu_page: c => 'menu:' + (c.args[3]?.literal ?? c.args[3]?.text),
  add_submenu_page: c => 'submenu:' + (c.args[0]?.literal ?? c.args[0]?.text) + '>' + (c.args[4]?.literal ?? c.args[4]?.text),
  add_options_page: c => 'options-page:' + (c.args[3]?.literal ?? c.args[3]?.text),
  add_management_page: c => 'tools-page:' + (c.args[3]?.literal ?? c.args[3]?.text),
  register_rest_route: c => 'rest:' + (c.args[0]?.text ?? '') + (c.args[1]?.text ?? ''),
  add_rewrite_rule: c => 'rewrite:' + (c.args[0]?.literal ?? c.args[0]?.text),
  register_post_type: c => 'post-type:' + (c.args[0]?.literal ?? c.args[0]?.text),
  add_role: c => 'role:' + (c.args[0]?.literal ?? c.args[0]?.text),
  add_action: c => 'action:' + (c.args[0]?.literal ?? c.args[0]?.text),
  add_filter: c => 'filter:' + (c.args[0]?.literal ?? c.args[0]?.text),
}

export function wpSurface(ctx) {
  const scan = phpScan(ctx)
  const counts = {}
  for (const [file, entry] of Object.entries(scan)) {
    if (isDevPhp(file)) continue
    for (const call of entry.calls ?? []) {
      const key = SURFACE[call.fn]?.(call)
      if (key) counts[key] = (counts[key] ?? 0) + 1
    }
  }
  return Object.fromEntries(Object.entries(counts).sort(([a], [b]) => a.localeCompare(b)))
}

export const SNAPSHOT = 'react/scripts/gates/wp-surface.snapshot.json'

export const gate7 = {
  id: 'GATE-7',
  title: 'No required WordPress functionality removed (hooks, AJAX, REST, menus, shortcodes, cron, activation snapshot)',
  run(ctx, options = {}) {
    const now = wpSurface(ctx)
    const file = join(ctx.root, SNAPSHOT)
    if (options.updateSnapshot || !existsSync(file)) mkdirSync(dirname(file), { recursive: true }), writeFileSync(file, JSON.stringify(now, null, 2) + '\n')
    const before = JSON.parse(readFileSync(file, 'utf8'))
    const findings = []
    for (const [key, n] of Object.entries(before)) {
      if ((now[key] ?? 0) < n) findings.push(finding('GATE-7', { key: 'removed:' + key, file: SNAPSHOT, line: 0, severity: 'critical', message: 'WordPress registration ' + key + ' dropped from ' + n + ' to ' + (now[key] ?? 0), action: 'Restore the registration, or prove it is obsolete and refresh the snapshot with --update-snapshot in the same reviewed commit.' }))
    }
    const added = Object.keys(now).filter(k => !(k in before))
    const kinds = {}
    for (const k of Object.keys(now)) kinds[k.split(':')[0]] = (kinds[k.split(':')[0]] ?? 0) + now[k]
    return { stats: { registrations: Object.values(now).reduce((a, b) => a + b, 0), ...kinds, addedSinceSnapshot: added.length }, findings, notes: added.length ? ['New registrations not yet in the snapshot: ' + added.join(', ')] : [] }
  },
}
