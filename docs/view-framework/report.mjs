import { readFileSync, writeFileSync } from 'node:fs'
import assert from 'node:assert/strict'
const file = name => new URL(name, import.meta.url)
const read = name => readFileSync(file(name+'.md'),'utf8')
const settings = Object.fromEntries([...read('PROGRESS').matchAll(/^- (.+?): (.+)$/gm)].map(m=>m.slice(1)))
const [head,,...rows] = read('ACCEPTANCE-CHECKLIST').split(/\r?\n/).filter(s=>s.startsWith('|')).map(s=>s.trim().slice(1,-1).split('|').map(x=>x.trim()))
const statuses = 'NOT_STARTED IN_PROGRESS BLOCKED IMPLEMENTED VERIFIED REGRESSION NOT_APPLICABLE'.split(' ')
const ids = new Set()
for(const row of rows){
  const [id,phase,,priority,base,value,max,state,,proof,sha,issue] = row
  assert(row.length===13 && row.every(Boolean) && !ids.has(id) && statuses.includes(state) && /^\d$/.test(phase),id)
  ids.add(id)
  assert(+max>0 && [base,value].every(n=>n==='?' || (+n>=0 && +n<=+max)),id)
  if(state==='VERIFIED') assert(value===max && /^[a-f0-9]{40}$/.test(sha) && proof!=='—',id)
  if(state==='NOT_APPLICABLE') assert(issue!=='—',id)
  if(+value>0) assert(proof!=='—',id)
  if(id.startsWith('POS-')) assert(max==='5' && (value!=='5'||state==='VERIFIED'),id)
}
for(const [prefix,count] of Object.entries({POS:30,ARCH:10,GATE:11,RULE:11,PH:10}))
  for(let i=1;i<=count;i++) assert(ids.has(prefix+'-'+(prefix==='POS'?String(i).padStart(2,'0'):prefix==='PH'?i-1:i)))
const active=rows.filter(r=>r[7]!=='NOT_APPLICABLE')
const group=prefix=>active.filter(r=>r[0].startsWith(prefix+'-'))
const percent=(n,d)=>d?(100*n/d).toFixed(1)+'%':'—'
function rate(items,states=['VERIFIED']){
  const n=items.filter(r=>states.includes(r[7])).length
  return percent(n,items.length)+' · '+n+'/'+items.length
}
function score(items){
  const sum=i=>items.reduce((n,r)=>n+Number(r[i]),0)
  const missing=items.filter(r=>r[5]==='?').length
  if (missing) {
    const known=items.filter(r=>r[5]!=='?')
    const points=known.reduce((n,r)=>n+Number(r[5]),0)
    return '?/'+sum(6)+' · '+points+' điểm từ '+known.length+'/'+items.length+' mục'
  }
  return sum(5)+'/'+sum(6)
}
const implemented=['IMPLEMENTED','VERIFIED']
const blockers=active.filter(r=>r[3]==='P0'&&['BLOCKED','REGRESSION'].includes(r[7]))
const metrics={'Triển khai':rate(active,implemented),'Nghiệm thu':rate(active),'Kiến trúc':score(group('ARCH')),'Điểm POS':score(group('POS')),'POS xác minh':rate(group('POS')),'Cổng bắt buộc':rate(group('GATE')),'Chặn P0':blockers.length ? blockers.length+' · '+blockers.map(r=>r[0]).join(', ') : '0'}
for(const key of ['View dùng chung','Bảng báo cáo dùng chung','Legacy đã bỏ','API đã xác minh','Vitest','E2E React','E2E WP giả lập','REST multisite']){
  const v=settings[key]
  if(v==='?'){metrics[key]='Chưa đo';continue}
  const [n,d]=v.split('/').map(Number)
  assert(n>=0 && d>=n && d>0)
  metrics[key]=percent(n,d)+' · '+v
  if(key==='Legacy đã bỏ')metrics['Legacy còn lại']=d-n
}
metrics['CI/CD']=settings['CI/CD']
const phases=group('PH').map(([id,p,title])=>{
  const list=active.filter(r=>r[1]===p)
  return [p,title,rate(list,implemented),rate(list)]
})
const intro=settings['Ngày']+' · Phase '+settings['Pha']+' · '+settings['Mốc']+' · '+settings['Bản kiểm tra']
const note='Triển khai tính IMPLEMENTED và VERIFIED. Nghiệm thu chỉ tính VERIFIED. Mỗi dòng áp dụng có trọng số bằng nhau cho tiến độ. Điểm kiến trúc sơ bộ, mục tiêu ≥95. Vitest chỉ bao gồm bộ test React.'
const table=[['Pha','Nội dung','Triển khai','Xác minh'],...phases]
const next=settings['Tiếp theo']
const board=['# Scoreboard',intro,note,...Object.entries(metrics).map(([k,v])=>'- '+k+' · '+v),'',...table.flatMap((r,i)=>['| '+r.join(' | ')+' |',...(!i?['|---|---|---|---|']:[])]),'',next,''].join('\n')
writeFileSync(file('SCOREBOARD.md'),board)
const esc=s=>String(s).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;')
const options=arr=>arr.map(x=>'<option>'+esc(x)+'</option>').join('')
const html=`<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>POS · Tiến độ</title>
<style>
*{box-sizing:border-box}body{margin:auto;max-width:1240px;padding:4vw 3vw;background:#f1f5f8;color:#163449;font:15px/1.5 system-ui}header{background:#102e41;color:white;padding:24px;border-radius:18px;overflow-wrap:anywhere}h1{margin:6px 0;font-size:clamp(24px,4vw,38px)}small{color:#78e5ce;letter-spacing:2px}section{display:grid;grid-template-columns:repeat(auto-fit,minmax(205px,1fr));gap:12px;margin:18px 0}article,details,input,select{background:white;border:1px solid #dbe5ec;border-radius:12px;padding:14px}b{display:block;color:#087466;font-size:20px}article:last-child b,article:nth-child(7) b,.BLOCKED,.REGRESSION{color:#ad4414}summary{cursor:pointer}input,select{max-width:100%;font:inherit;margin:3px}details{margin-top:8px}em{float:right;font:600 12px system-ui;padding:5px;background:#edf2f6;border-radius:6px}.VERIFIED{color:green}strong{color:#116b75}dl{display:grid;grid-template-columns:30% 1fr;overflow-wrap:anywhere}dd{margin:0}dt,dd{border-top:1px solid #eee;padding:6px}pre{white-space:pre-wrap;overflow-wrap:anywhere;font:inherit}output{display:block;margin:12px}
</style><header><small>OPEN POS / THEO DÕI NỘI BỘ</small><h1>Tiến độ & nghiệm thu</h1>${esc(intro)}</header>
<section>${Object.entries(metrics).map(([k,v])=>'<article>'+esc(k)+'<b>'+esc(v)+'</b></article>').join('')}</section>
<p>${esc(note)}</p><p><strong>Ưu tiên tiếp theo</strong> · ${esc(next)}</p>
<details><summary>Tiến độ 10 pha</summary>${phases.map(([p,t,a,v])=>'<p><strong>'+p+' · '+esc(t)+'</strong><br>Triển khai '+a+' / Xác minh '+v+'</p>').join('')}</details>
${['VALIDATION','FRAMEWORK','REGRESSIONS','AUDIT','CHANGELOG'].map(name=>'<details><summary>'+name+'</summary><pre>'+esc(read(name))+'</pre></details>').join('')}
<h2>Checklist</h2><input type=search aria-label="Tìm kiếm" placeholder="Tìm ID, nội dung, tệp…"><select aria-label="Nhóm"><option value="">Mọi nhóm</option>${options([...new Set(rows.map(r=>r[0].split('-')[0]))])}</select><select aria-label="Pha"><option value="">Mọi pha</option>${options(phases.map(r=>r[0]))}</select><select aria-label="Trạng thái"><option value="">Mọi trạng thái</option>${options(statuses)}</select><output></output>
<main>${rows.map(r=>'<details data-group="'+esc(r[0].split('-')[0])+'" data-phase="'+r[1]+'" data-state="'+r[7]+'"><summary><em class="'+r[7]+'">'+r[7]+'</em><strong>'+esc(r[0])+' · '+r[3].replace(/[^A-Z0-9]/g,'')+'</strong> &nbsp; '+esc(r[2])+' · '+esc(r[5])+'/'+esc(r[6])+'</summary><dl>'+head.map((h,i)=>'<dt>'+esc(h)+'</dt><dd>'+esc(r[i])+'</dd>').join('')+'</dl></details>').join('')}</main>
<script>
const fields=[...document.querySelectorAll('input,select')]
const items=[...document.querySelectorAll('main details')]
function filter(){
 const [q,g,p,s]=fields.map(f=>f.value)
 let count=0
 for(const item of items){
 const d=item.dataset
 item.hidden=!!((g&&g!==d.group)||(p&&p!==d.phase)||(s&&s!==d.state)||!item.textContent.toLowerCase().includes(q.trim().toLowerCase()))
 if(!item.hidden)count++
 }
 document.querySelector('output').textContent=count+' / '+items.length+' tiêu chí'
}
fields.forEach(f=>f.oninput=filter)
filter()
</script></html>`
writeFileSync(file('dashboard.html'),html)
console.log(board)
