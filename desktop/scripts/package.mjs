// [2027-01-02 Võ Hoàng] G11 — đóng gói bản thử Windows x64 (thư mục chạy được, chưa có bộ cài / ký số) để đo dung lượng (đóng góp)
import { packager } from '@electron/packager'
import { cpSync, mkdirSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const stage = join(root, 'out', 'stage')
const reactDist = join(root, '..', 'react', 'dist')
rmSync(join(root, 'out'), { recursive: true, force: true })
mkdirSync(stage, { recursive: true })
// Gói chỉ cần main.cjs (đã gộp server + pos-core + zod): không kèm node_modules, không kèm server-cli / sourcemap.
mkdirSync(join(stage, 'build'))
cpSync(join(root, 'build', 'main.cjs'), join(stage, 'build', 'main.cjs'))
writeFileSync(join(stage, 'package.json'), JSON.stringify({ name: 'tgs-pos-desktop', productName: 'TGS POS', version: '0.0.1', main: 'build/main.cjs', license: 'GPL-2.0-or-later' }, null, 2))
// Tài nguyên ngoài asar: bản React hybrid có sẵn + danh mục mẫu (main.ts đọc resources/react-dist, resources/catalog-mau.json).
const res = join(root, 'out', 'res')
cpSync(reactDist, join(res, 'react-dist'), { recursive: true })
cpSync(join(root, 'build', 'catalog-mau.json'), join(res, 'catalog-mau.json'))

const [dir] = await packager({
  dir: stage,
  out: join(root, 'out'),
  name: 'TGS-POS',
  platform: 'win32',
  arch: 'x64',
  asar: true,
  prune: false,
  overwrite: true,
  extraResource: [join(res, 'react-dist'), join(res, 'catalog-mau.json')],
})

function size(p) {
  const s = statSync(p)
  return s.isDirectory() ? readdirSync(p).reduce((n, f) => n + size(join(p, f)), 0) : s.size
}
const mb = (n) => (n / 1048576).toFixed(1) + ' MB'
console.log(JSON.stringify({ packaged: dir, total: mb(size(dir)), reactDist: mb(size(join(res, 'react-dist'))) }))
