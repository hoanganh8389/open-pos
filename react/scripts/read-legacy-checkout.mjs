import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

// These sources are fixed inputs for differential fixtures. Dev releases do not ship them.
const revision = '09305fb63fb363ad50d4a6f72af564708560f6f6'
const root = fileURLToPath(new URL('../../', import.meta.url))

export function readLegacyCheckout(file) {
  return execFileSync('git', ['-C', root, 'show', revision + ':assets/js/' + file], { encoding: 'utf8' })
}
