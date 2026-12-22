import ts from 'typescript'
import { readFileSync } from 'node:fs'
import { relative, resolve } from 'node:path'
import { parse } from 'yaml'
import assert from 'node:assert/strict'

const source = ts.sys.readDirectory('src', ['.tsx', '.ts']).filter(f => !/\.(test|spec|d)\.tsx?$/.test(f))
const graph = new Map()
const local = f => relative(process.cwd(), f).replaceAll('\\', '/')
const compiler = ts.parseJsonConfigFileContent(ts.readConfigFile('tsconfig.json', ts.sys.readFile).config, ts.sys, process.cwd()).options
for (const file of source) {
  const name = local(file)
  const edges = new Set()
  graph.set(name, edges)
  const code = ts.createSourceFile(name, readFileSync(file, 'utf8'), ts.ScriptTarget.Latest)
  function scan(node) {
    let spec
    if (ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) spec = node.moduleSpecifier
    if (ts.isImportTypeNode(node) && ts.isLiteralTypeNode(node.argument)) spec = node.argument.literal
    if (ts.isImportEqualsDeclaration(node) && ts.isExternalModuleReference(node.moduleReference)) spec = node.moduleReference.expression
    if (ts.isCallExpression(node) && node.expression.kind === ts.SyntaxKind.ImportKeyword) spec = node.arguments[0]
    if (spec && ts.isStringLiteral(spec) && (spec.text.startsWith('.') || spec.text.startsWith('@/'))) {
      const target = ts.resolveModuleName(spec.text, resolve(file), compiler, ts.sys).resolvedModule
      if (target) {
        const dest = local(target.resolvedFileName)
        if (/^src\/(shared|components\/ui)\//.test(name)) {
          assert(!/^src\/(features|mocks|api|application|app)\//.test(dest), name+' imports '+dest)
        }
        if (/^src\/(api|infrastructure)\//.test(name)) assert(!/^src\/(application|app|features)\//.test(dest), name+' imports '+dest)
        if (name.startsWith('src/application/')) assert(!/^src\/(app|features)\//.test(dest), name+' imports '+dest)
        if (name.startsWith('src/core/')) assert(dest.startsWith('src/core/'), name+' imports '+dest)
        // PH-3: ports (fallback queue, promotion limits, boot snapshot) live below features. No lower layer may reach
        // back into a feature, including type-only imports, so fallback / promotion features cannot become a dependency again.
        if (/^src\/(api|application|infrastructure|core|shared|components|lib)\//.test(name)) {
          assert(!dest.startsWith('src/features/'), 'Lower layer imports feature: '+name+' imports '+dest)
        }
        const bindings = node.importClause?.namedBindings ?? node.exportClause
        const onlyTypes = ts.isImportTypeNode(node) || node.importClause?.isTypeOnly || node.isTypeOnly ||
          (!node.importClause?.name && bindings?.elements?.length > 0 && bindings.elements.every(e => e.isTypeOnly))
        if (!onlyTypes) edges.add(dest)
      }
    }
    ts.forEachChild(node, scan)
  }
  scan(code)
}
const done = new Set(), path = [], cycles = []
function visit(name) {
  if (!graph.has(name) || done.has(name)) return
  const start = path.indexOf(name)
  if (start !== -1) {
    cycles.push(path.slice(start).concat(name).join(' -> '))
    return
  }
  path.push(name)
  for (const child of graph.get(name)) visit(child)
  path.pop()
  done.add(name)
}
for (const file of graph.keys()) visit(file)
console.log(graph.size+' source modules, '+cycles.length+' cycle paths')
for (const cycle of cycles) console.log(cycle)
assert.equal(cycles.length, 0, 'Circular module dependency')
const api = parse(readFileSync('openapi/pos.yaml','utf8'))
const routes = Object.entries(api.paths).flatMap(([url, methods]) => Object.keys(methods)
  .filter(m => /^(get|post|patch|put|delete|options|head|trace)$/.test(m)).map(m => m.toUpperCase()+' '+url))
const baseline = readFileSync('scripts/api-routes.txt','utf8').trim().split(/\r?\n/)
for (const route of baseline) assert(routes.includes(route), 'Missing API operation '+route)
console.log(baseline.length+' baseline API operations present')
