// Runtime import graph of the React app and its packages, including dynamic import() edges.
// scripts/check-architecture.mjs covers react/src only; this adds packages/* and flags import() targets
// that cannot be analysed (non-literal specifiers).
import { posix } from 'node:path'
import ts from 'typescript'
import { isNonProduction, lineOf } from './lib.mjs'

function resolveSpec(ctx, from, spec, known) {
  let base
  if (spec.startsWith('@/')) base = 'react/src/' + spec.slice(2)
  else if (spec === '@tgs/pos-core') base = 'react/packages/pos-core/src/index'
  else if (spec.startsWith('.')) base = posix.normalize(posix.join(posix.dirname(from), spec))
  else return null
  for (const c of [base, base + '.ts', base + '.tsx', base + '/index.ts', base + '/index.tsx', base.replace(/\.js$/, '.ts')]) if (known.has(c)) return c
  return null
}

export function tsGraph(ctx) {
  const files = ctx.tsProduction().filter(f => !isNonProduction(f))
  const known = new Set(files)
  const edges = new Map()
  const opaque = []
  let dynamic = 0
  for (const file of files) {
    const sf = ctx.sourceFile(file)
    const set = new Set()
    edges.set(file, set)
    const visit = node => {
      let spec
      if ((ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) && node.moduleSpecifier && ts.isStringLiteral(node.moduleSpecifier)) {
        const clause = node.importClause
        const typeOnly = node.isTypeOnly || clause?.isTypeOnly || (!clause?.name && clause?.namedBindings && ts.isNamedImports(clause.namedBindings) && clause.namedBindings.elements.length > 0 && clause.namedBindings.elements.every(e => e.isTypeOnly))
        if (!typeOnly) spec = node.moduleSpecifier.text
      }
      if (ts.isCallExpression(node) && node.expression.kind === ts.SyntaxKind.ImportKeyword) {
        dynamic++
        const arg = node.arguments[0]
        if (arg && ts.isStringLiteralLike(arg)) spec = arg.text
        else opaque.push({ file, line: lineOf(sf, node), text: node.getText(sf).slice(0, 80) })
      }
      if (spec) {
        const target = resolveSpec(ctx, file, spec, known)
        if (target) set.add(target)
      }
      ts.forEachChild(node, visit)
    }
    visit(sf)
  }
  return { edges, opaque, dynamic }
}
