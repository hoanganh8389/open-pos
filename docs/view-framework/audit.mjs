// Run from plugin root after npm ci in react/. Read the tracked snapshot, not local dist.
import { execFileSync } from 'node:child_process'
import { createRequire } from 'node:module'
import { writeFileSync } from 'node:fs'
import assert from 'node:assert/strict'
const require = createRequire(new URL('../../react/package.json', import.meta.url))
const { parse } = require('yaml')
const git = (...args) => execFileSync('git', args, { encoding:'utf8', maxBuffer: 64 * 1024 * 1024 }).trimEnd()
const sha = git('rev-parse', '--verify', (process.argv[2] || 'HEAD') + '^{commit}')
const paths = git('ls-tree','-r','--name-only',sha).split('\n')
const doc = parse(git('show',sha+':react/openapi/pos.yaml'))
const operations = []
for (const [path, methods] of Object.entries(doc.paths)) {
  for (const [method, operation] of Object.entries(methods)) {
    if (!/^(get|put|post|delete|options|head|patch|trace)$/.test(method)) continue
    const name = method.toUpperCase()+' '+path
    assert(Object.keys(operation.responses ?? {}).length, name+' missing responses')
    operations.push(name+' · '+Object.keys(operation.responses).join(', '))
  }
}
let refs = 0
function verify(value) {
  if (!value || typeof value !== 'object') return
  if (typeof value.$ref === 'string' && value.$ref.startsWith('#/')) {
    const dest = value.$ref.slice(2).split('/').reduce((obj, key) => obj?.[key.replaceAll('~1','/').replaceAll('~0','~')], doc)
    assert(dest !== undefined, value.$ref)
    refs++
  }
  Object.values(value).forEach(verify)
}
verify(doc)
const rest = git('grep','-nE','register_rest_route[[:space:]]*\\(',sha,'--','functions/*.php','includes/*.php','bizgpt-pos.php')
  .split('\n').map(s=>s.slice(sha.length+1).split(':').slice(0,2).join(':'))
const groups = [
  ['PHP plugin', /^(?!react\/|tests\/|tools\/|docs\/).*\.php$/],
  ['PHP kiểm thử và công cụ', /^(react|tests|tools|docs)\/.*\.php$/],
  ['JS phân phối Vite', /^react\/dist\/.*\.js$/],
  ['JS nén cần đối chiếu nguồn', /^assets\/js\/.*\.min\.js$/],
  ['JS giao diện cần truy vết', /^assets\/js\/(?!.*\.min\.js$).*\.js$/],
  ['Service worker', /^(assets\/pwa\/)?pos-sw\.js$/],
  ['JS công cụ, cấu hình và giả lập', /^(tools\/|docs\/view-framework\/|react\/(?!dist\/)).*\.[cm]?js$/],
  ['View và tiện ích dùng chung', /^react\/src\/(shared|components\/ui)\//],
  ['API gồm cả hooks và test', /^react\/src\/api\//],
]
const sections = groups.map(([title,re])=>[title,paths.filter(p=>re.test(p))])
const js = sections.slice(2,7).flatMap(([,files])=>files)
assert.deepEqual(js.sort(),paths.filter(p=>/\.[cm]?js$/.test(p)).sort())
sections.push(['Module', [...new Set(paths.filter(p=>p.startsWith('react/src/features/')).map(p=>p.split('/')[3]))]],
  ['Điểm đăng ký REST trong PHP, có thể dùng đường dẫn động', rest],
  ['OpenAPI · phương thức, đường dẫn và mã phản hồi', operations])
const lines = ['# Kiểm kê tĩnh · '+sha,'','Tạo bằng node docs/view-framework/audit.mjs '+sha+'. Chưa xác nhận hoạt động, trùng lặp hay đủ điều kiện xóa.',
  '',Object.keys(doc.paths).length+' đường dẫn OpenAPI, '+refs+' tham chiếu nội bộ phân giải được. Cần kiểm tra với máy chủ.']
for (const [title,items] of sections) {
  console.log(title,items.length)
  lines.push('', '## '+title+' ('+items.length+')','', ...items.map(item=>'- `'+item+'`'))
}
writeFileSync(new URL('INVENTORY.md',import.meta.url),lines.join('\n')+'\n')
