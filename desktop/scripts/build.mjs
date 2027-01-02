// [2027-01-02 Võ Hoàng] G11 — dựng app máy tính: gói tiến trình chính + server (kèm pos-core) bằng esbuild, chép danh mục mẫu (đóng góp)
import { build } from 'esbuild'
import { copyFileSync, mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const out = join(root, 'build')
mkdirSync(out, { recursive: true })
const common = {
  bundle: true,
  platform: 'node',
  target: 'node22',
  format: 'cjs',
  sourcemap: 'linked',
  logLevel: 'warning',
  alias: { '@tgs/pos-core': join(root, '..', 'react', 'packages', 'pos-core', 'src', 'index.ts') },
  // pos-core dùng zod: lấy bản của desktop/ (không cần react/node_modules).
  nodePaths: [join(root, 'node_modules')],
}
await build({ ...common, entryPoints: [join(root, 'src', 'main', 'main.ts')], outfile: join(out, 'main.cjs'), external: ['electron'] })
await build({ ...common, entryPoints: [join(root, 'src', 'server-cli.ts')], outfile: join(out, 'server-cli.cjs') })
copyFileSync(join(root, '..', 'react', 'src', 'api', 'inbound', '__fixtures__', 'catalog-local-staging.json'), join(out, 'catalog-mau.json'))
console.log('build ok')
