import { createHash } from 'node:crypto'
import { readFileSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { parse } from 'yaml'
import ts from 'typescript'
import { directPosCalls, undocumentedCalls } from './check-pos-call-sites.mjs'

// Keep the complete contract, including extensions and referenced schemas.
function canonical(value) {
  if (Array.isArray(value)) return value.map(canonical)
  if (value === null || typeof value !== 'object') return value
  return Object.fromEntries(Object.keys(value).sort().map(key => [key, canonical(value[key])]))
}

export function fingerprint(source) {
  return createHash('sha256').update(JSON.stringify(canonical(parse(source)))).digest('hex')
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const spec = new URL('../openapi/pos.yaml', import.meta.url)
  const lock = new URL('./api-contract.sha256', import.meta.url)
  const actual = fingerprint(readFileSync(spec, 'utf8'))
  if (process.argv[2] === '--update') {
    writeFileSync(lock, actual + '\n')
  } else if (readFileSync(lock, 'utf8').trim() !== actual) {
    console.error('OpenAPI content changed. Review the spec diff and update the fingerprint for an intentional change.')
    process.exitCode = 1
  } else {
    const paths = parse(readFileSync(spec, 'utf8')).paths
    const root = fileURLToPath(new URL('../src/', import.meta.url))
    const source = ts.sys.readDirectory(root, ['.ts', '.tsx']).filter(file => !/\.(test|spec|d)\.tsx?$/.test(file))
    let count = 0
    for (const file of source) {
      const calls = directPosCalls(readFileSync(file, 'utf8'), file)
      count += calls.length
      for (const { method, route } of undocumentedCalls(calls, paths)) {
        console.error(`Undocumented POS call: ${method.toUpperCase()} ${route} (${file.slice(root.length)})`)
        process.exitCode = 1
      }
    }
    if (!process.exitCode) console.log(`OpenAPI fingerprint matches and ${count} direct POS call sites are documented`)
  }
}
