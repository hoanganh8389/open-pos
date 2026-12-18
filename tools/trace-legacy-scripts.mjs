import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const assets = ['ajax.js', 'gift-product-functions.js', 'tgs-barcode-scanner.js', 'tgs-pos-lot-handler.js']

export function summarizeLegacyCapture(har, pluginPath, origin) {
  return analyzeCapture(har, pluginPath, new URL(origin).origin)
}

export function traceLegacyScripts(har, pluginPath) {
  return analyzeCapture(har, pluginPath).assets
}

function analyzeCapture(har, pluginPath, origin) {
  if (!pluginPath.startsWith('/') || !pluginPath.endsWith('/')) throw new Error('Plugin path must start and end with /')
  const entries = har?.log?.entries
  if (!Array.isArray(entries) || !entries.length) throw new Error('HAR must contain requests')
  const scripts = new Map(assets.map(asset => [pluginPath + 'assets/js/' + asset, { asset, statuses: new Map() }]))
  let loadedPluginScripts = 0
  for (const entry of entries) {
    let url
    try {
      url = new URL(entry?.request?.url)
    } catch {
      throw new Error('HAR has an invalid request URL')
    }
    if (origin && url.origin !== origin) continue
    const status = entry.response?.status
    if (url.pathname.startsWith(pluginPath) && url.pathname.endsWith('.js') && (status === 200 || status === 304)) loadedPluginScripts++
    const match = scripts.get(url.pathname)
    if (!match) continue
    if (!Number.isInteger(status) || status < 0 || status > 599) throw new Error('HAR has an invalid response status')
    match.statuses.set(status, (match.statuses.get(status) ?? 0) + 1)
  }
  if (origin && !loadedPluginScripts) throw new Error('Capture has no successful script requests from this plugin and origin')
  return {
    loadedPluginScripts,
    assets: [...scripts.values()].map(({ asset, statuses }) => ({ asset, statuses: Object.fromEntries(statuses) })),
  }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  try {
    const [input, pluginPath = '/wp-content/plugins/tgs_pos/', origin, ...extra] = process.argv.slice(2)
    if (!input || extra.length) throw new Error('Usage: node tools/trace-legacy-scripts.mjs <capture.har> [plugin-path] [site-origin]')
    let har
    try {
      har = JSON.parse(readFileSync(input, 'utf8').replace(/^\uFEFF/, ''))
    } catch {
      throw new Error('Input is unreadable or invalid JSON')
    }
    console.log(JSON.stringify(origin ? summarizeLegacyCapture(har, pluginPath, origin) : traceLegacyScripts(har, pluginPath), null, 2))
  } catch (error) {
    console.error(error.message)
    process.exitCode = 2
  }
}
