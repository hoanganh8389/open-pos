// React / TypeScript gates: RULE-1..5, RULE-8, RULE-9, RULE-10 and GATE-2.
import { basename, dirname, posix } from 'node:path'
import ts from 'typescript'
import { finding, isNonProduction, lineOf } from './lib.mjs'
import { migrationClasses, loadConfig } from './php-gates.mjs'
import { readZip } from './repo-gates.mjs'
import { readFileSync } from 'node:fs'

const production = ctx => ctx.tsProduction().filter(f => !isNonProduction(f))

function walk(node, fn) {
  fn(node)
  ts.forEachChild(node, child => walk(child, fn))
}

/** Name of the declaration that owns `node`: outermost function, or `object.member` for exported objects. */
function ownerName(node) {
  const chain = []
  const isFn = n => n && (ts.isArrowFunction(n) || ts.isFunctionExpression(n))
  for (let n = node.parent; n; n = n.parent) {
    if ((ts.isFunctionDeclaration(n) || ts.isClassDeclaration(n)) && n.name) chain.unshift({ name: n.name.text, kind: 'fn' })
    else if (ts.isMethodDeclaration(n) && n.name) chain.unshift({ name: n.name.getText(), kind: 'fn' })
    else if (ts.isVariableDeclaration(n) && ts.isIdentifier(n.name) && (isFn(n.initializer) || (n.initializer && ts.isObjectLiteralExpression(n.initializer)))) chain.unshift({ name: n.name.text, kind: ts.isObjectLiteralExpression(n.initializer) ? 'obj' : 'fn' })
    else if (ts.isPropertyAssignment(n) && isFn(n.initializer)) chain.unshift({ name: n.name.getText(), kind: 'fn' })
  }
  if (!chain.length) return '(module)'
  return chain[0].kind === 'obj' && chain[1] ? chain[0].name + '.' + chain[1].name : chain[0].name
}

function bump(map, key, data) {
  const cur = map.get(key)
  if (cur) cur.count++
  else map.set(key, { ...data, count: 1 })
}

// ---------------------------------------------------------------- RULE-1

export const RULE_SOURCES = [
  { rule: 'VND rounding', canonical: 'react/packages/pos-core/src/money.ts', names: /^(toVnd|roundVnd|roundMoney|lamTron\w*)$/ },
  { rule: 'VAT net/gross split', canonical: 'react/packages/pos-core/src/tax.ts', names: /^(netFromGross|grossFromNet|lineAmounts|cartTotals|einvoiceLineAmounts|taxAmount|vatAmount|tinhThue\w*)$/ },
  { rule: 'Sale unit conversion', canonical: 'react/packages/pos-core/src/units.ts', names: /^(toBaseQty|maxSaleQty|buildSaleUnits|findSaleUnit|preferredSaleUnit|pickSellableUnit|unitKey|sameUnit)$/ },
  { rule: 'Money formatting', canonical: 'react/packages/pos-core/src/money.ts', names: /^(formatVnd|parseVnd)$/ },
]

/** PHP rules mirrored in TypeScript, and the test that proves both give the same numbers. */
export const DUAL_RULES = [
  { rule: 'VAT split and book amounts', ts: 'react/packages/pos-core/src/tax.ts', php: 'functions/class-tgs-pos-money.php', parity: 'react/packages/pos-core/src/tax.legacy.test.ts', fixture: 'react/scripts/spike-thue/php-results.json' },
  // [2026-12-24 Võ Hoàng] G5 — luật kiểm đơn TS ↔ PHP, đối chiếu bằng ~1.000 giỏ mẫu (TG) (đóng góp)
  { rule: 'Order draft validation (G5 local source)', ts: 'react/packages/pos-core/src/orderRules.ts', php: 'includes/class-tgs-pos-order-rules.php', parity: 'react/packages/pos-core/src/orderRules.golden.test.ts', fixture: 'tests/golden-carts/gio-mau.json' },
  // [2026-12-25 Võ Hoàng] G7 — luật khuyến mãi Core (12 khuôn + evaluatePolicies) TS ↔ PHP, đối chiếu bằng vectors Core + ~1.000 giỏ BH18 (đóng góp)
  { rule: 'Promotion rule contracts (G7 local promo)', ts: 'react/packages/pos-core/src/promo-core/evaluate.ts', php: 'includes/promo-core/class-tgs-pos-promo-core.php', parity: 'react/packages/pos-core/src/promo-core/promoCore.test.ts', fixture: 'tests/golden-carts/km-mau.json' },
  // [2026-12-25 Võ Hoàng] G8 — luật hoàn / đổi của kế toán TS ↔ PHP, đối chiếu bằng 800 giỏ mẫu (đóng góp)
  { rule: 'Return / exchange rules (G8 local source)', ts: 'react/packages/pos-core/src/returnRules.ts', php: 'includes/class-tgs-pos-return-rules.php', parity: 'react/packages/pos-core/src/returnRules.golden.test.ts', fixture: 'tests/golden-carts/tra-mau.json' },
  // [2026-12-30 Võ Hoàng] G7 — luật bill Z của kế toán (gắn quà Z, ô Xuất VAT, tách bill Z) TS ↔ PHP, đối chiếu bằng ~800 giỏ mẫu (đóng góp)
  { rule: 'Bill Z split (G7 local source)', ts: 'react/packages/pos-core/src/billZ.ts', php: 'includes/class-tgs-pos-bill-z.php', parity: 'react/packages/pos-core/src/billZ.golden.test.ts', fixture: 'tests/golden-carts/z-mau.json' },
  // [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn / dự phân lô của dòng như Core (withClasses / withLots) TS ↔ PHP, đối chiếu bằng 400 giỏ mẫu (đóng góp)
  { rule: 'Promotion line context (G7 groups / brands / lots)', ts: 'react/packages/pos-core/src/promo-core/context.ts', php: 'includes/promo-core/class-tgs-pos-promo-core.php', parity: 'react/packages/pos-core/src/promo-core/promoCore.test.ts', fixture: 'tests/golden-carts/km-ngu-canh.json' },
  { rule: 'Unit price by sale unit', ts: 'react/packages/pos-core/src/units.ts', php: 'functions/class-tgs-pos-price-list.php', parity: null, fixture: null },
]

const MONEY_FILE = /\/(cart|checkout|returns|promotions|voucher|payments|quy|loyalty|orders|einvoice|receipt)\/|\/api\/|packages\/pos-core\//

export const rule1 = {
  id: 'RULE-1',
  title: 'One canonical source for each business rule',
  run(ctx) {
    const findings = []
    const stats = { productionModules: 0, canonicalDefinitions: 0, duplicateDefinitions: 0, inlineVatFormulas: 0, moneyRoundingSitesOutsideCore: 0, dualRules: DUAL_RULES.length, dualRulesWithParityTest: 0 }
    const rounding = new Map()
    for (const file of production(ctx)) {
      stats.productionModules++
      const sf = ctx.sourceFile(file)
      walk(sf, node => {
        let name
        if (ts.isFunctionDeclaration(node) && node.name) name = node.name.text
        if (ts.isVariableDeclaration(node) && ts.isIdentifier(node.name) && node.initializer && (ts.isArrowFunction(node.initializer) || ts.isFunctionExpression(node.initializer))) name = node.name.text
        if (name) {
          for (const r of RULE_SOURCES) {
            if (!r.names.test(name)) continue
            if (file === r.canonical) { stats.canonicalDefinitions++; continue }
            stats.duplicateDefinitions++
            findings.push(finding('RULE-1', { key: 'duplicate:' + r.rule + ':' + file + ':' + name, file, line: lineOf(sf, node), severity: 'high', message: r.rule + ' function ' + name + ' is redefined outside ' + r.canonical, action: 'Import it from @tgs/pos-core instead of redefining it.' }))
          }
        }
        // x / (1 + rate / 100), x * (1 + vat) ...
        if (ts.isBinaryExpression(node) && [ts.SyntaxKind.SlashToken, ts.SyntaxKind.AsteriskToken].includes(node.operatorToken.kind)) {
          const right = node.right
          const inner = ts.isParenthesizedExpression(right) ? right.expression : null
          if (inner && ts.isBinaryExpression(inner) && inner.operatorToken.kind === ts.SyntaxKind.PlusToken && inner.left.getText(sf) === '1' && /rate|vat|tax|thue/i.test(inner.right.getText(sf)) && !/pos-core\/src\/tax\.ts$/.test(file)) {
            stats.inlineVatFormulas++
            findings.push(finding('RULE-1', { key: 'inline-vat:' + file, file, line: lineOf(sf, node), severity: 'high', message: 'Inline VAT formula ' + node.getText(sf).slice(0, 80) + ' outside pos-core tax.ts', action: 'Call netFromGross()/lineAmounts() from @tgs/pos-core.' }))
          }
        }
        if (ts.isCallExpression(node) && node.expression.getText(sf) === 'Math.round' && MONEY_FILE.test(file) && !/packages\/pos-core\//.test(file)) {
          stats.moneyRoundingSitesOutsideCore++
          bump(rounding, file, { file, line: lineOf(sf, node) })
        }
      })
    }
    for (const r of rounding.values()) {
      findings.push(finding('RULE-1', { key: 'math-round:' + r.file, file: r.file, line: r.line, count: r.count, severity: 'medium', message: r.count + ' Math.round call(s) in a money module outside @tgs/pos-core (rounding rule may diverge from toVnd)', action: 'Review each call; money rounding should go through toVnd(). Sale-path files change only by separate PR (I-0).' }))
    }
    for (const d of DUAL_RULES) {
      const ok = d.parity && ctx.exists(d.parity) && (!d.fixture || ctx.exists(d.fixture)) && ctx.read(d.parity).includes(basename(d.ts, '.ts'))
      if (ok) { stats.dualRulesWithParityTest++; continue }
      findings.push(finding('RULE-1', { key: 'dual-no-parity:' + d.rule, file: d.php, line: 1, severity: 'medium', message: d.rule + ' is implemented in both ' + d.php + ' and ' + d.ts + ' without a cross-language parity test', action: 'Generate expected values from the PHP code (like scripts/spike-thue) and assert them in a Vitest parity test.' }))
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-2

export const CANONICAL_CLIENTS = ['react/src/api/client.ts', 'react/src/api/wpRest.ts']
const TRANSPORT_PACKAGES = /^(axios|ky|ofetch|superagent|got|node-fetch|isomorphic-fetch|redaxios)$/

export const rule2 = {
  id: 'RULE-2',
  title: 'One canonical public API client',
  run(ctx) {
    const sites = new Map()
    const stats = { canonicalClients: CANONICAL_CLIENTS.length, transportCallsInClients: 0, transportCallsElsewhere: 0, modulesBypassingClients: 0 }
    for (const file of production(ctx)) {
      const sf = ctx.sourceFile(file)
      walk(sf, node => {
        let kind
        if (ts.isCallExpression(node)) {
          const callee = node.expression.getText(sf)
          if (/^(window\.|globalThis\.|self\.)?fetch$/.test(callee)) kind = 'fetch'
          if (/(^|\.)sendBeacon$/.test(callee)) kind = 'sendBeacon'
        }
        if (ts.isNewExpression(node) && /^(XMLHttpRequest|EventSource|WebSocket)$/.test(node.expression.getText(sf))) kind = node.expression.getText(sf)
        if (ts.isImportDeclaration(node) && TRANSPORT_PACKAGES.test(node.moduleSpecifier.text)) kind = 'import ' + node.moduleSpecifier.text
        if (!kind) return
        if (CANONICAL_CLIENTS.includes(file)) { stats.transportCallsInClients++; return }
        stats.transportCallsElsewhere++
        bump(sites, file, { file, line: lineOf(sf, node), kinds: new Set() })
        sites.get(file).kinds.add(kind)
      })
    }
    stats.modulesBypassingClients = sites.size
    const findings = [...sites.values()].map(s => finding('RULE-2', { key: 'bypass:' + s.file, file: s.file, line: s.line, count: s.count, severity: 'medium', message: s.count + ' direct ' + [...s.kinds].join('/') + ' call(s) bypass ' + CANONICAL_CLIENTS.join(' and '), action: 'Route through wpRest() or request() so auth, request id and error mapping stay uniform. Sale-path modules change only by separate PR (I-0).' }))
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-3

const SHARED_DIRS = /^react\/src\/(shared|components\/ui)\//
const PRIMITIVES = /^(Button|Dialog|AlertDialog|Input|Textarea|Checkbox|Table|Badge|Card|Label|Skeleton|Pagination|DataGrid|ConfirmDialog|NumberCell|Toaster)$/

export const rule3 = {
  id: 'RULE-3',
  title: 'One canonical shared component for each reusable interaction',
  run(ctx) {
    const findings = []
    const stats = { nativeDialogs: 0, rawTables: 0, filesWithRawTables: 0, primitiveRedefinitions: 0, sharedComponentImports: 0 }
    const tables = new Map()
    for (const file of production(ctx)) {
      const sf = ctx.sourceFile(file)
      const local = new Set()
      walk(sf, n => { if ((ts.isFunctionDeclaration(n) || ts.isVariableDeclaration(n)) && n.name && ts.isIdentifier(n.name)) local.add(n.name.text) })
      walk(sf, node => {
        if (ts.isImportDeclaration(node) && /^@\/(shared|components\/ui)\//.test(node.moduleSpecifier.text)) stats.sharedComponentImports++
        if (ts.isCallExpression(node)) {
          const callee = node.expression.getText(sf)
          const m = callee.match(/^(?:window\.)?(alert|confirm|prompt)$/)
          if (m && (callee.startsWith('window.') || !local.has(m[1]))) {
            stats.nativeDialogs++
            findings.push(finding('RULE-3', { key: 'native-dialog:' + file + ':' + m[1], file, line: lineOf(sf, node), severity: 'medium', message: 'Native ' + m[1] + '() bypasses the shared ConfirmDialog/toast', action: 'Use shared/overlay/ConfirmDialog or sonner toast.' }))
          }
        }
        if ((ts.isJsxOpeningElement(node) || ts.isJsxSelfClosingElement(node)) && node.tagName.getText(sf) === 'table' && !SHARED_DIRS.test(file)) {
          stats.rawTables++
          bump(tables, file, { file, line: lineOf(sf, node) })
        }
        if (!SHARED_DIRS.test(file)) {
          let name
          if (ts.isFunctionDeclaration(node) && node.name) name = node.name.text
          if (ts.isVariableDeclaration(node) && ts.isIdentifier(node.name) && node.initializer && (ts.isArrowFunction(node.initializer) || ts.isFunctionExpression(node.initializer))) name = node.name.text
          if (name && PRIMITIVES.test(name)) {
            stats.primitiveRedefinitions++
            findings.push(finding('RULE-3', { key: 'primitive:' + file + ':' + name, file, line: lineOf(sf, node), severity: 'high', message: 'Shared primitive ' + name + ' is redefined outside shared/ and components/ui', action: 'Reuse the shared component or extend it there.' }))
          }
        }
      })
    }
    stats.filesWithRawTables = tables.size
    for (const t of tables.values()) findings.push(finding('RULE-3', { key: 'raw-table:' + t.file, file: t.file, line: t.line, count: t.count, severity: 'low', message: t.count + ' raw <table> element(s) instead of shared DataGrid/components/ui/table', action: 'Move list screens to shared/table/DataGrid; receipts and print layouts may stay raw (document in baseline).' }))
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-4

/**
 * [2026-12-23] RULE-4-F1: dấu vết MSW (fake API) trong bản dựng cho vỏ WP. react/dist là bản hybrid commit kèm mã nguồn; gói phát hành
 * mang đúng thư mục đó. Import mock được duyệt kiểu `requires: 'clean-dist'` (chỉ nạp ở bản mock, Vite bỏ nhánh lúc build) chỉ còn
 * hiệu lực khi bản dựng (và ZIP nếu có) sạch dấu vết này.
 */
export const MOCK_MARKERS = /mockServiceWorker|\bsetupWorker\b|__mockApi|\bmsw\b|INTEGRITY_CHECKSUM|ApiCheckPage/
const DIST_TEXT = /\.(m?js|html|json|css|map)$/

export function mockLeaks(ctx) {
  const leaks = []
  const scan = (where, name, text) => {
    if (/(^|\/)mockServiceWorker\.js$/.test(name)) return leaks.push({ where, file: name, sample: 'mockServiceWorker.js' })
    const m = text.match(MOCK_MARKERS)
    if (m) leaks.push({ where, file: name, sample: m[0] })
  }
  for (const f of ctx.files) if (f.startsWith('react/dist/')) scan('dist', f, DIST_TEXT.test(f) ? ctx.read(f) : '')
  if (ctx.zip) {
    for (const e of readZip(readFileSync(ctx.zip))) {
      const name = e.name.replace(/^[^/]+\//, '')
      if (name.startsWith('react/dist/')) scan('zip', name, DIST_TEXT.test(name) ? e.read().toString('utf8') : '')
    }
  }
  return leaks
}

export const rule4 = {
  id: 'RULE-4',
  title: 'No unapproved private imports',
  run(ctx) {
    const config = loadConfig(ctx)
    const leaks = mockLeaks(ctx)
    // Duyệt có điều kiện: 'clean-dist' mất hiệu lực khi bản dựng còn MSW — finding gốc hiện lại cùng finding mock-in-dist.
    const approved = Object.fromEntries(Object.entries(config.approvedPrivateImports ?? {}).filter(([, a]) => !(a && a.requires === 'clean-dist' && leaks.length)))
    const findings = []
    const stats = { importsChecked: 0, deepPackageImports: 0, nonProductionImports: 0, crossPackageRelative: 0, crossFeatureLegacy: 0, mockLeaksInBuild: leaks.length }
    for (const l of leaks) findings.push(finding('RULE-4', { key: 'mock-in-dist:' + l.where + ':' + l.file, file: l.where === 'zip' ? 'zip:' + l.file : l.file, line: 0, severity: 'high', message: 'Fake API (MSW) shipped in the WordPress build: ' + l.sample, action: 'Build with npm run build:hybrid (main.tsx loads MSW only in mock mode; vite dropMockWorker removes mockServiceWorker.js).' }))
    for (const file of production(ctx)) {
      const sf = ctx.sourceFile(file)
      const feature = file.match(/^react\/src\/features\/([^/]+)\//)?.[1]
      walk(sf, node => {
        let spec
        if ((ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) && node.moduleSpecifier && ts.isStringLiteral(node.moduleSpecifier)) spec = node.moduleSpecifier.text
        if (ts.isCallExpression(node) && node.expression.kind === ts.SyntaxKind.ImportKeyword && node.arguments[0] && ts.isStringLiteral(node.arguments[0])) spec = node.arguments[0].text
        if (!spec) return
        stats.importsChecked++
        const add = (kind, severity, message, action) => {
          const key = kind + ':' + file + '|' + spec
          if (approved[file + '|' + spec]) return
          findings.push(finding('RULE-4', { key, file, line: lineOf(sf, node), severity, message, action }))
        }
        if (!spec.startsWith('.') && !spec.startsWith('@/') && /(^|\/)(src|dist|lib|esm|cjs|internal|_[^/]*)\//.test(spec.replace(/^@[^/]+\//, ''))) {
          stats.deepPackageImports++
          add('deep-package', 'medium', 'Deep import into package internals: ' + spec, 'Import from the package entry point.')
        }
        if (/(^|\/)packages\//.test(spec) && spec.startsWith('.')) {
          stats.crossPackageRelative++
          add('cross-package', 'high', 'Relative import into another package source: ' + spec, 'Import @tgs/pos-core through its exports map.')
        }
        let target = spec.startsWith('@/') ? 'react/src/' + spec.slice(2) : spec.startsWith('.') ? posix.normalize(posix.join(dirname(file), spec)) : null
        if (target && (/^react\/src\/(mocks|test)(\/|$)/.test(target) || /testFixtures$|\.test$|\.spec$/.test(target) || /^react\/src\/features\/dev(\/|$)/.test(target))) {
          stats.nonProductionImports++
          add('non-production', 'high', 'Production module imports test/mock/dev code: ' + spec, 'Keep mocks behind the env-gated entry in main.tsx or document the approval in config.approvedPrivateImports.')
        }
        const other = target?.match(/^react\/src\/features\/([^/]+)\/legacy\//)?.[1]
        if (other && other !== feature) {
          stats.crossFeatureLegacy++
          add('cross-feature-legacy', 'low', 'Feature ' + feature + ' imports legacy internals of feature ' + other + ': ' + spec, 'Expose the needed piece from a public module of ' + other + ' or move it to shared/.')
        }
      })
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-5

export const UI_CATEGORIES = {
  'component library': /^(radix-ui|@radix-ui\/.+|@mui\/material|antd|@chakra-ui\/react|react-bootstrap|@headlessui\/react|@mantine\/core|primereact|semantic-ui-react|@ark-ui\/react|react-aria-components)$/,
  toast: /^(sonner|react-toastify|react-hot-toast|notistack)$/,
  'state store': /^(zustand|redux|@reduxjs\/toolkit|mobx|jotai|recoil|valtio)$/,
  'server cache': /^(@tanstack\/react-query|swr|@apollo\/client|urql)$/,
  icons: /^(lucide-react|react-icons|@fortawesome\/react-fontawesome|@heroicons\/react|@phosphor-icons\/react)$/,
  'css-in-js': /^(styled-components|@emotion\/react|@emotion\/styled|@stitches\/react)$/,
  'css framework': /^(tailwindcss|@tailwindcss\/vite|bootstrap|bulma)$/,
  router: /^(react-router-dom|react-router|@tanstack\/react-router|wouter)$/,
  'ui runtime': /^(react|preact|vue|svelte|solid-js|jquery|alpinejs)$/,
}
const LEGACY_FRAMEWORKS = [
  { name: 'Alpine.js', file: /alpine(\.min)?\.js$/ },
  { name: 'DataTables (jQuery)', file: /data-?table/ },
  { name: 'Owl Carousel (jQuery)', file: /owl\.carousel/ },
]

export const rule5 = {
  id: 'RULE-5',
  title: 'No duplicated UI frameworks',
  run(ctx) {
    const findings = []
    const pkg = JSON.parse(ctx.read('react/package.json'))
    const deps = Object.keys({ ...pkg.dependencies, ...pkg.devDependencies })
    const stats = { reactDependencies: deps.length, categories: {}, duplicateInstalledVersions: 0, legacyFrameworksShipped: 0 }
    for (const [cat, re] of Object.entries(UI_CATEGORIES)) {
      const hits = deps.filter(d => re.test(d)).filter(d => !(cat === 'css framework' && d === '@tailwindcss/vite' && deps.includes('tailwindcss')))
      const names = cat === 'component library' ? [...new Set(hits.map(h => (h.startsWith('@radix-ui/') ? 'radix-ui' : h)))] : cat === 'router' ? [...new Set(hits.map(h => h.replace(/-dom$/, '')))] : hits
      stats.categories[cat] = names.join(', ') || '-'
      if (names.length > 1) findings.push(finding('RULE-5', { key: 'duplicate-category:' + cat, file: 'react/package.json', line: 1, severity: 'high', message: 'More than one ' + cat + ': ' + names.join(', '), action: 'Keep one and migrate usages.' }))
    }
    const lock = ctx.exists('react/package-lock.json') ? JSON.parse(ctx.read('react/package-lock.json')) : null
    if (lock?.packages) {
      for (const name of ['react', 'react-dom', 'radix-ui', 'zustand', '@tanstack/react-query', 'react-router', 'sonner']) {
        const versions = new Set(Object.entries(lock.packages).filter(([k]) => k.endsWith('node_modules/' + name) && !k.includes('node_modules/@types')).map(([, v]) => v.version))
        if (versions.size > 1) {
          stats.duplicateInstalledVersions++
          findings.push(finding('RULE-5', { key: 'duplicate-version:' + name, file: 'react/package-lock.json', line: 1, severity: 'high', message: name + ' is installed in ' + versions.size + ' versions: ' + [...versions].join(', '), action: 'Deduplicate so the bundle carries one copy.' }))
        }
      }
    }
    const classes = migrationClasses(ctx)
    for (const fw of LEGACY_FRAMEWORKS) {
      const files = ctx.files.filter(f => /^assets\/js\//.test(f) && fw.file.test(f))
      if (!files.length) continue
      stats.legacyFrameworksShipped++
      findings.push(finding('RULE-5', { key: 'legacy-framework:' + fw.name, file: files[0], line: 1, severity: 'medium', message: fw.name + ' ships next to React for PHP pages (' + files.map(f => f + ' ' + (classes.get(f) ?? 'unclassified')).join(', ') + ')', action: 'Retire with the remaining MIGRATE PHP pages (recon gate, QR admin).' }))
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-8

export const rule8 = {
  id: 'RULE-8',
  title: 'No duplicate handwritten JavaScript equivalents of TypeScript source',
  run(ctx) {
    const findings = []
    const stats = { handwrittenJsInReactSource: 0, distFiles: 0, distFilesNotGenerated: 0, legacyJs: 0, legacyJsByClass: {}, legacyFunctionsAlsoInTs: 0 }
    for (const f of ctx.files.filter(f => /^react\/(src|packages\/[^/]+\/src)\/.+\.(js|jsx|mjs|cjs)$/.test(f))) {
      stats.handwrittenJsInReactSource++
      findings.push(finding('RULE-8', { key: 'js-in-ts-source:' + f, file: f, line: 1, severity: 'high', message: 'Handwritten JavaScript inside the TypeScript source tree', action: 'Convert to TypeScript or move it out of src.' }))
    }
    const manifestFile = 'react/dist/.vite/manifest.json'
    if (ctx.exists(manifestFile)) {
      const manifest = JSON.parse(ctx.read(manifestFile))
      const generated = new Set(['.vite/manifest.json', 'index.html'])
      for (const v of Object.values(manifest)) for (const x of [v.file, ...(v.css ?? []), ...(v.assets ?? [])]) generated.add(x)
      const pub = new Set(ctx.files.filter(f => f.startsWith('react/public/')).map(f => f.slice('react/public/'.length)))
      for (const f of ctx.files.filter(f => f.startsWith('react/dist/'))) {
        stats.distFiles++
        const rel = f.slice('react/dist/'.length)
        if (generated.has(rel) || pub.has(rel)) continue
        stats.distFilesNotGenerated++
        findings.push(finding('RULE-8', { key: 'dist-not-generated:' + f, file: f, line: 1, severity: 'high', message: 'File in react/dist is neither in the Vite manifest nor copied from react/public', action: 'Delete it and rebuild with npm run build:hybrid.' }))
      }
    }
    const classes = migrationClasses(ctx)
    const tsNames = new Set()
    for (const file of production(ctx)) walk(ctx.sourceFile(file), n => { if (ts.isFunctionDeclaration(n) && n.name) tsNames.add(n.name.text) })
    for (const f of ctx.files.filter(f => /^assets\/js\/.+\.js$/.test(f))) {
      stats.legacyJs++
      const cls = classes.get(f) ?? 'UNCLASSIFIED'
      stats.legacyJsByClass[cls] = (stats.legacyJsByClass[cls] ?? 0) + 1
      if (/\.min\.js$/.test(f)) continue
      const shared = [...new Set([...ctx.read(f).matchAll(/function\s+([A-Za-z_$][\w$]{5,})\s*\(/g)].map(m => m[1]))].filter(n => tsNames.has(n))
      stats.legacyFunctionsAlsoInTs += shared.length
      if (cls === 'REMOVE') findings.push(finding('RULE-8', { key: 'removed-js-present:' + f, file: f, line: 1, severity: 'high', message: 'MIGRATION.md marks this JavaScript REMOVE but it is still shipped', action: 'Delete it.' }))
      else if (cls === 'UNCLASSIFIED') findings.push(finding('RULE-8', { key: 'unclassified-js:' + f, file: f, line: 1, severity: 'medium', message: 'Legacy JavaScript is not classified in MIGRATION.md', action: 'Classify it.' }))
      else if (cls === 'MIGRATE' || cls === 'UNKNOWN' || shared.length) {
        findings.push(finding('RULE-8', { key: 'legacy-js:' + f, file: f, line: 1, severity: shared.length ? 'medium' : 'low', message: 'Handwritten legacy JS (' + cls + ')' + (shared.length ? ' defines functions also defined in TypeScript: ' + shared.join(', ') : ' still shipped while a React equivalent is planned'), action: 'Retire after parity is proven (MIGRATION.md).' }))
      }
    }
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-9

export const PRIVILEGED_PATTERNS = [
  { id: 'server-webhook', re: /\/(ledger-mirror|ketoan-events|cron\/)/, why: 'server-to-server webhook route' },
  { id: 'signature-header', re: /x[-_]tgs[-_]signature|bizcity[-_]signature|x[-_]cron[-_]key/i, why: 'server signature header' },
  { id: 'server-secret-name', re: /TGS_POS_MIRROR_SECRET|TGS_KETOAN_WEBHOOK_SECRET|consumer_secret|client_secret|service_role/i, why: 'server secret name' },
  { id: 'wp-admin', re: /\/wp-admin\/(?!admin-ajax\.php)/, why: 'wp-admin page/endpoint' },
  { id: 'wp-core-users', re: /\/wp\/v2\/(users|settings|plugins)/, why: 'WordPress core privileged REST' },
  { id: 'core-admin', re: /\/api\/v1\/(admin|system|migrat)/, why: 'Accounting Core admin API' },
]

export const rule9 = {
  id: 'RULE-9',
  title: 'No direct privileged API access from untrusted frontend code',
  run(ctx) {
    const findings = []
    const stats = { productionModules: 0, distScripts: 0, privilegedReferences: 0, hardcodedCredentials: 0, thirdPartyHosts: [] }
    const hosts = new Set()
    const scanText = (file, text, isDist) => {
      for (const p of PRIVILEGED_PATTERNS) {
        const m = text.match(p.re)
        if (!m) continue
        stats.privilegedReferences++
        findings.push(finding('RULE-9', { key: 'privileged:' + p.id + ':' + file, file, line: text.slice(0, m.index).split('\n').length, severity: 'high', message: 'Frontend references a ' + p.why + ': ' + m[0], action: 'Call it from WordPress PHP and expose a user-scoped REST route instead.' }))
      }
      for (const m of text.matchAll(/['"`](?:Bearer|Basic)\s+[A-Za-z0-9._~+/-]{16,}=*['"`]/g)) {
        stats.hardcodedCredentials++
        findings.push(finding('RULE-9', { key: 'credential:' + file, file, line: text.slice(0, m.index).split('\n').length, severity: 'critical', message: 'Hard-coded Authorization credential in frontend code', action: 'Remove it; tokens come from the SSO session.' }))
      }
      if (!isDist) for (const m of text.matchAll(/['"`]https?:\/\/([a-z0-9.-]+\.[a-z]{2,})/gi)) if (!/^(localhost|127\.0\.0\.1|www\.w3\.org|example\.(com|org))$/i.test(m[1])) hosts.add(m[1] + ' (' + file + ')')
    }
    for (const file of production(ctx)) { stats.productionModules++; scanText(file, ctx.read(file), false) }
    for (const f of ctx.files.filter(f => /^react\/dist\/assets\/.+\.js$/.test(f))) { stats.distScripts++; scanText(f, ctx.read(f), true) }
    stats.thirdPartyHosts = [...hosts].sort()
    for (const h of hosts) findings.push(finding('RULE-9', { key: 'third-party:' + h, file: h.replace(/^.*\(|\)$/g, ''), line: 1, severity: 'low', message: 'Browser calls a third-party host directly: ' + h.split(' ')[0], action: 'Confirm it is a public, unauthenticated API (no key) or proxy it through WordPress.' }))
    return { stats, findings }
  },
}

// ---------------------------------------------------------------- RULE-10 / GATE-2

const MUTATING = /^(POST|PUT|PATCH|DELETE)$/
const FINANCIAL = /order|return|refund|pay|qr|cash|quy|fund|debt|no-|invoice|einvoice|voucher|point|loyalty|transfer|chuyen|shift|stock|kho|export|xuat|adjust|fallback|promo|gift|price|max|de-?nghi|request|sale|ban/i

/** Mutation call sites in production code: api.post/put/patch/delete(...) or any call with method: 'POST'... */
export function mutationSites(ctx) {
  const sites = []
  for (const file of production(ctx)) {
    if (!/^react\/src\/(api|application|features|infrastructure)\//.test(file)) continue
    const sf = ctx.sourceFile(file)
    walk(sf, node => {
      if (!ts.isCallExpression(node)) return
      const callee = node.expression.getText(sf)
      let method
      const m = callee.match(/^api\.(post|put|patch|delete)$/)
      if (m) method = m[1].toUpperCase()
      for (const arg of node.arguments) {
        if (!ts.isObjectLiteralExpression(arg)) continue
        for (const p of arg.properties) {
          if (ts.isPropertyAssignment(p) && p.name.getText(sf) === 'method' && ts.isStringLiteralLike(p.initializer) && MUTATING.test(p.initializer.text)) method = p.initializer.text
        }
      }
      if (!method) return
      const route = node.arguments[0] ? node.arguments[0].getText(sf).replace(/\s+/g, ' ').slice(0, 120) : ''
      const text = node.getText(sf)
      sites.push({
        file, line: lineOf(sf, node), method, route, owner: ownerName(node),
        idempotent: /idempotencyKey|Idempotency-Key/i.test(text),
        financial: FINANCIAL.test(route + ' ' + file),
      })
    })
  }
  return sites
}

function testIndex(ctx) {
  return ctx.tsTests().map(f => ({ file: f, text: ctx.read(f) }))
}

/** A test exercises a call site when it imports the module and names its owning function, or stubs its route. */
export function testsFor(site, tests) {
  const mod = basename(site.file).replace(/\.tsx?$/, '')
  const names = site.owner.split('.')
  const routeWords = [...site.route.matchAll(/['"`/]([a-z][a-z0-9-]{3,})/gi)].map(m => m[1]).filter(w => !/^(pos|api|tgs|v1)$/i.test(w))
  return tests.filter(t => {
    const imports = new RegExp('from\\s+[\'"][^\'"]*[/@]' + mod.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '[\'"]').test(t.text) || t.text.includes("'./" + mod + "'")
    if (imports && site.owner !== '(module)' && names.every(n => new RegExp('\\b' + n + '\\b').test(t.text))) return true
    return routeWords.length > 0 && routeWords.every(w => t.text.includes(w)) && /route\(|http\.(post|put|patch|delete)|method/i.test(t.text)
  }).map(t => t.file)
}

export const rule10 = {
  id: 'RULE-10',
  title: 'No untested financial mutation',
  run(ctx, options = {}) {
    const tests = testIndex(ctx)
    const sites = mutationSites(ctx).filter(s => s.financial)
    const map = sites.map(s => ({ ...s, tests: testsFor(s, tests) }))
    if (options.collect) options.collect.rule10Map = map
    const findings = map.filter(s => !s.tests.length).map(s => finding('RULE-10', { key: 'untested:' + s.file + ':' + s.owner + ':' + s.method, file: s.file, line: s.line, severity: 'high', message: 'Financial ' + s.method + ' ' + s.route + ' in ' + s.owner + ' is not exercised by any unit or e2e test', action: 'Add a Vitest case that calls ' + s.owner + ' with a mocked transport, or an e2e spec that stubs the route.' }))
    return { stats: { financialMutationSites: sites.length, mapped: map.filter(s => s.tests.length).length, unmapped: findings.length, testFilesIndexed: tests.length }, findings }
  },
}

const DOCUMENT_CREATING = /orders|returns|refund|payments?|qr|cash|fund|debt|transfer|fallback|export|adjust|shift|exchange/i

export const gate2 = {
  id: 'GATE-2',
  title: 'No duplicate financial transaction caused by frontend behavior',
  run(ctx) {
    const sites = mutationSites(ctx).filter(s => s.method === 'POST' && s.financial && DOCUMENT_CREATING.test(s.route + ' ' + s.owner))
    const findings = sites.filter(s => !s.idempotent).map(s => finding('GATE-2', { key: 'no-idempotency:' + s.file + ':' + s.owner, file: s.file, line: s.line, severity: 'medium', message: 'POST ' + s.route + ' (' + s.owner + ') sends no Idempotency-Key; duplicate protection relies on UI submit guards only', action: 'Pass idempotencyKey (client.ts supports it) or prove a server-side unique constraint; keep useSubmitGuard on the caller.' }))
    const guards = production(ctx).filter(f => /useSubmitGuard|submitGuard|inFlight/.test(ctx.read(f))).length
    return { stats: { documentCreatingPosts: sites.length, withIdempotencyKey: sites.length - findings.length, withoutIdempotencyKey: findings.length, modulesUsingSubmitGuard: guards }, findings }
  },
}
