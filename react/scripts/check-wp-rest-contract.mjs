import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { parse } from 'yaml'

const php = process.argv[2] ?? 'php'
const fixture = fileURLToPath(new URL('../../tests/list-wp-rest-operations.php', import.meta.url))
const { paths } = parse(readFileSync(new URL('../openapi/pos.yaml', import.meta.url), 'utf8'))
const operations = JSON.parse(execFileSync(php, ['-n', fixture], { encoding: 'utf8' }))
const registered = new Set(operations.map(([method, path]) =>
  method + ' ' + path.replace(/\(\?P<([^>]+)>[^)]+\)/g, '{$1}'),
))
const methods = new Set(['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'])
const missing = []
let checked = 0
let concrete = 0
for (const [path, item] of Object.entries(paths)) {
  if (!path.startsWith('/tgs-pos/v1/')) continue
  for (const [method, operation] of Object.entries(item)) {
    if (!methods.has(method)) continue
    checked++
    let variants = [path]
    for (const parameter of [...(item.parameters ?? []), ...(operation.parameters ?? [])]) {
      if (parameter.in === 'path' && parameter.schema?.enum) {
        variants = variants.flatMap(variant => parameter.schema.enum.map(value =>
          variant.replace('{' + parameter.name + '}', value),
        ))
      }
    }
    for (const variant of variants) {
      concrete++
      const key = method.toUpperCase() + ' ' + variant
      if (!registered.has(key)) missing.push(key)
    }
  }
}
if (!checked || missing.length) {
  console.error('Missing PHP registrations:', missing)
  process.exitCode = 1
} else {
  console.log(checked + ' documented WordPress operations match ' + concrete + ' concrete registrations')
}
