// Build static indexes on the selected Git revision. Never infer dead code from zero literal hits.
import { execFileSync } from 'node:child_process'
import { createRequire } from 'node:module'
import { basename } from 'node:path'
import { createHash } from 'node:crypto'
import { readFileSync, writeFileSync } from 'node:fs'
const require = createRequire(new URL('../../react/package.json', import.meta.url))
const git = (...args) => execFileSync('git', args, { encoding:'utf8', maxBuffer:128*1024*1024 }).trimEnd()
const sha = git('rev-parse','--verify',(process.argv[2] || 'HEAD')+'^{commit}')
const files = git('ls-tree','-r','--name-only',sha).split('\n')
// Only use a trace entry when the file in the requested revision matches the loaded bytes.
const trace = JSON.parse(readFileSync(new URL('runtime.json', import.meta.url),'utf8'))
const traced = files.filter(f => f.endsWith('.php') && Object.hasOwn(trace, f))
const batch = execFileSync('git', ['cat-file', '--batch'], {
  input: traced.map(file => sha+':'+file+'\n').join(''), maxBuffer: 128*1024*1024,
})
let offset = 0
const loaded = new Set()
for (const file of traced) {
  const sep = batch.indexOf(10, offset)
  const size = Number(batch.toString('ascii', offset, sep).split(' ')[2])
  if (sep < 0 || !Number.isSafeInteger(size)) throw Error('Missing blob: '+file)
  const source = batch.toString('utf8', sep+1, sep+1+size).replaceAll('\r\n','\n')
  if (createHash('sha256').update(source).digest('hex') === trace[file]) loaded.add(file)
  offset = sep+size+2
}
const loaders = new Map()
const refs = new Map()
const sources = git('grep','-nI','-E','[.](php|[cm]?js)|/pos/|register_rest_route|wp_ajax_|add_action|add_filter|wp_schedule_|add_shortcode|wp_enqueue_',sha,'--','*.php','*.ts','*.tsx','*.js',':!react/dist/**',':!*.min.js',':!react/src/api/schema.d.ts')
const signals = new Map()
for (const line of sources.split('\n')) {
  const m = line.slice(sha.length+1).match(/^([^:]+):(\d+):(.*)$/)
  if (!m) continue
  const [,file,no,body] = m
  const found = body.match(/register_rest_route|wp_ajax_|add_action|add_filter|wp_schedule_|add_shortcode|wp_enqueue_/g) ?? []
  if (found.length) signals.set(file,new Set([...(signals.get(file)??[]),...found]))
  for(const token of body.match(/[\w.-]+\.(?:php|[cm]?js)\b/g) ?? []) {
    if (token===basename(file)) continue
    if (file.endsWith('.php') && !/^(tests|tools|docs|react)\//.test(file) &&
        !/^\s*(?:\/\/|\*|#)/.test(body) &&
        /\b(?:require_once|include_once|require|include|wp_enqueue_script)\b|TMDPOS_PLUGIN_URL|<script\s+src=|TGS_Item_Variant'\s*=>/.test(body)) {
      loaders.set(token,file+':'+no)
    }
    if (!refs.has(token)) refs.set(token,new Set())
    refs.get(token).add(file+':'+no)
  }
}
const write = (name,lines) => writeFileSync(new URL(name+'.md',import.meta.url),lines.join('\n')+'\n')
const matrix = ['# Ma trận PHP và JS · '+sha,'',
  'KEEP giữ nguyên tích hợp, công cụ hoặc thư viện. MIGRATE là ứng viên cần kiểm tra tương đương. GENERATED là đầu ra build. UNKNOWN cần truy vết. Không có mục REMOVE đã xác minh.',
  'Dấu vết theo tên tệp có thể trùng tên, bao gồm cả test và chú thích. Cần kiểm tra loader động, hook, lịch chạy, người dùng bên ngoài và rollback trước khi xóa.',
  '', '| Tệp | Phân loại tạm | Hook hoặc lý do | Tham chiếu theo tên |','|---|---|---|---|']
matrix.splice(3,0,'WordPress multisite thử nghiệm đã nạp '+loaded.size+' tệp PHP khớp SHA-256 sau chuẩn hóa CRLF. Xem trace.php và runtime.json. Nguồn nạp tĩnh chỉ chứng minh có đường dẫn trong mã.')
const counts = {}
const unique = new Set(), duplicates = new Set()
for (const file of files) {
  if (unique.has(basename(file))) duplicates.add(basename(file))
  unique.add(basename(file))
}
for (const file of files.filter(f=>/\.(php|[cm]?js)$/.test(f))) {
  let kind='UNKNOWN', reason='Chưa xác định'
  if (/^react\/dist\//.test(file) || file==='react/public/mockServiceWorker.js') [kind,reason]=['GENERATED','Vite hoặc MSW']
  else if (loaded.has(file)) [kind,reason]=['KEEP','Đã nạp khi khởi động WordPress']
  else if (/^(tests|tools|react|docs)\//.test(file)) [kind,reason]=['KEEP','Công cụ, cấu hình hoặc kiểm thử']
  else if (/\.min\.js$/.test(file) || /(^|\/)pos-sw\.js$/.test(file)) [kind,reason]=['KEEP','Thư viện nén hoặc service worker']
  else if (/^(bizgpt-pos|index|uninstall)\.php$/.test(file)) [kind,reason]=['KEEP','WordPress']
  else if (signals.has(file)) [kind,reason]=['KEEP',[...signals.get(file)].join(', ')]
  else if (/^(templates\/|assets\/js\/pos-)/.test(file)) [kind,reason]=['MIGRATE','Ứng viên giao diện']
  const loader = !duplicates.has(basename(file)) && loaders.get(basename(file))
  if (kind==='UNKNOWN' && loader) {
    kind=file.startsWith('includes/admin-views/') ? 'MIGRATE' : 'KEEP'
    reason='Đường nạp tĩnh '+loader
  }
  if (file==='assets/js/datatable-html5.js') [kind,reason]=['KEEP','Thư viện DataTables, chưa xác định consumer']
  counts[kind]=(counts[kind]??0)+1
  const hits=[...(refs.get(basename(file))??[])]
  matrix.push('| '+[file,kind,reason,hits.length?hits.length+' · '+hits.slice(0,3).join(', '):'—'].join(' | ')+' |')
}
write('MIGRATION',matrix)
console.log(counts)
const doc=require('yaml').parse(git('show',sha+':react/openapi/pos.yaml'))
const registry=['# Hợp đồng API · '+sha,'',
  'Nguồn schema và trường bắt buộc nằm trong react/openapi/pos.yaml tại paths → URL → phương thức. Mã phản hồi không thay thế mã lỗi nghiệp vụ. Nhóm /tgs-pos/v1 dùng WordPress REST (cookie và nonce). API POS có URL cơ sở /api/v1, xem moduleRoute trong react/src/api/client.ts khi kết nối module /m.',
  'Riêng API POS dùng Bearer theo security, X-Device-Id và X-Branch khi có. Kiểm tra quyền và tác dụng ghi tại máy chủ theo từng action. Không suy ra quyền từ UI. Lệnh ghi tài chính cần xác minh Idempotency-Key. Chưa có timeout chung, client nhận AbortSignal. 401 thử refresh một lần. Gửi đơn dùng cùng khóa với khoảng chờ 500/1000/2000 ms.',
  'Chưa xác minh end-to-end với Open-Kế Toán. Các tham chiếu là ứng viên theo chuỗi URL trong mã nguồn, có thể gồm chú thích và bỏ sót URL động.',
  '', '| ID | Phương thức và URL | Xác thực | Tham số và payload | Phản hồi | Vị trí gọi |','|---|---|---|---|---|---|']
const code=sources.split('\n').filter(l=>l.startsWith(sha+':react/src/')&&!l.includes('.test.'))
const schema = s=>s?.$ref?.split('/').pop() ?? s?.content?.['application/json']?.schema?.$ref?.split('/').pop() ?? 'inline'
for (const [path,methods] of Object.entries(doc.paths)) {
  for (const [method,op] of Object.entries(methods)) {
    if (!/^(get|put|post|delete|options|head|patch|trace)$/.test(method)) continue
    const lookup=path.replace(/\{[^}]+\}/g,'$')
    const hits=code.filter(l=>l.includes(lookup)).map(l=>l.slice(sha.length+1).split(':').slice(0,2).join(':'))
    const inputs=[...(methods.parameters??[]),...(op.parameters??[])].map(p=>p.name??schema(p))
    if(op.requestBody)inputs.push(schema(op.requestBody))
    const auth=(op.security??doc.security??[]).flatMap(o=>Object.keys(o))
    const responses=Object.entries(op.responses).map(([n,s])=>n+' '+schema(s))
    const id=method.toUpperCase()+' '+path
    registry.push('| '+[op.operationId??id,id,auth.join(', ')||'Không khai báo',inputs.join(', ')||'—',responses.join(', '),hits.slice(0,3).join(', ')||'Cần truy vết'].join(' | ')+' |')
  }
}
write('API-CONTRACTS',registry)
