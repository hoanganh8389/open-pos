import ts from 'typescript'

const methods = new Set(['get', 'post', 'put', 'patch', 'delete'])

export function directPosCalls(source, filename) {
  const calls = []
  const ast = ts.createSourceFile(filename, source, ts.ScriptTarget.Latest)
  const visit = node => {
    if (ts.isCallExpression(node) && ts.isPropertyAccessExpression(node.expression)) {
      const { expression, name } = node.expression
      const path = node.arguments[0]
      if (ts.isIdentifier(expression) && expression.text === 'api' && methods.has(name.text) && path) {
        const segments = ts.isTemplateExpression(path)
          ? [path.head.text, ...path.templateSpans.map(span => '{value}' + span.literal.text)]
          : ts.isStringLiteralLike(path) ? [path.text] : []
        const route = segments.join('')
        if (route.startsWith('/pos/')) calls.push({ method: name.text, route })
      }
    }
    ts.forEachChild(node, visit)
  }
  visit(ast)
  return calls
}

const shape = route => route.replace(/\{[^/{}]+\}/g, '{value}')

export function undocumentedCalls(calls, paths) {
  const routes = new Map(Object.entries(paths).map(([route, item]) => [shape(route), item]))
  return calls.filter(({ method, route }) => !routes.get(shape(route))?.[method])
}
