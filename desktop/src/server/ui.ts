// [2027-01-02 Võ Hoàng] G11 bước 2 — trang riêng của app máy tính: ghép máy, mở khoá PIN, cài đặt máy (bảng mã in, PIN) — không đụng mã React (đóng góp)
/**
 * Ba trang HTML tĩnh do server máy phục vụ (cùng gốc 127.0.0.1, chỉ gọi /desktop/*):
 *  - /desktop/ui/pair     : gõ địa chỉ cửa hàng + mã ghép (quản trị cấp ở wp-admin › POS › Máy tính bán hàng), đặt PIN nếu muốn.
 *  - /desktop/ui/unlock   : nhập PIN khi máy khoá.
 *  - /desktop/ui/settings : trạng thái (đã ghép, hộp thư đi, số còn), bảng mã in + in thử, đổi PIN, khoá máy.
 */

const page = (title: string, body: string, script: string) => `<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><title>${title} — TGS POS</title>
<meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'unsafe-inline'; style-src 'unsafe-inline'">
<style>
body{font:15px/1.5 system-ui,Segoe UI,sans-serif;background:#f4f5f7;margin:0;display:flex;justify-content:center}
main{background:#fff;margin:40px 16px;padding:24px 28px;border-radius:10px;box-shadow:0 1px 4px #0002;width:100%;max-width:460px}
h1{font-size:20px;margin:0 0 12px}label{display:block;margin:12px 0 4px;font-weight:600}
input,select{width:100%;box-sizing:border-box;padding:8px 10px;font-size:16px;border:1px solid #bbb;border-radius:6px}
button{margin-top:16px;padding:9px 16px;font-size:15px;border:0;border-radius:6px;background:#1565c0;color:#fff;cursor:pointer}
button.sec{background:#e0e0e0;color:#222}.err{color:#b71c1c;min-height:1.5em}.ok{color:#1b5e20}.muted{color:#666;font-size:13px}
table{width:100%;border-collapse:collapse}td{padding:3px 0;vertical-align:top}td:first-child{color:#666;width:45%}
</style></head><body><main>${body}</main>
<script>
const $=(id)=>document.getElementById(id);
async function call(method,path,body){const r=await fetch(path,{method,headers:{'Content-Type':'application/json'},body:body===undefined?undefined:JSON.stringify(body)});let j=null;try{j=await r.json()}catch{}return{status:r.status,ok:!!(j&&j.ok),data:j&&j.data,error:j&&j.error}}
${script}
</script></body></html>`

export function pairPage(): string {
  return page('Ghép máy', `
<h1>Ghép máy với cửa hàng</h1>
<p class="muted">Nhờ quản trị cửa hàng vào wp-admin › POS › <b>Máy tính bán hàng</b> bấm "Cấp mã ghép". Mã dùng một lần, hết hạn sau 10 phút.</p>
<p id="revoked" class="err"></p>
<form id="f">
<label for="site">Địa chỉ cửa hàng</label><input id="site" required placeholder="https://cuahang.example/shop2/">
<label for="code">Mã ghép</label><input id="code" required autocomplete="off" placeholder="XXXXX-XXXXX" style="text-transform:uppercase;letter-spacing:2px">
<label for="name">Tên máy</label><input id="name" maxlength="100" placeholder="Quầy 1">
<label for="pin">PIN mở máy (4–8 số, bỏ trống nếu không dùng)</label><input id="pin" inputmode="numeric" type="password" autocomplete="new-password" maxlength="8">
<p id="msg" class="err"></p>
<button id="go">Ghép máy</button> <a id="demo" href="/pos/" class="muted" hidden>Vào máy bán (dữ liệu có sẵn)</a>
</form>`, `
call('GET','/desktop/status').then(s=>{const d=s.data||{};if(d.siteUrl)$('site').value=d.siteUrl;if(d.revoked)$('revoked').textContent='Máy đã bị thu hồi ('+d.revoked.code+'). Đơn chưa gửi vẫn nằm ở máy — ghép lại để gửi tiếp.';if(d.paired&&!d.revoked||d.hasCatalog)$('demo').hidden=false});
$('f').onsubmit=async(e)=>{e.preventDefault();$('go').disabled=true;$('msg').textContent='Đang ghép…';
const r=await call('POST','/desktop/pair',{siteUrl:$('site').value.trim(),code:$('code').value.trim(),deviceName:$('name').value.trim(),pin:$('pin').value||undefined});
$('go').disabled=false;if(r.ok){location.href='/pos/';return}$('msg').textContent=(r.error&&r.error.message)||'Không ghép được.'};`)
}

export function unlockPage(): string {
  return page('Mở khoá', `
<h1>Máy đang khoá</h1>
<form id="f"><label for="pin">Nhập PIN</label><input id="pin" inputmode="numeric" type="password" autofocus maxlength="8" autocomplete="off">
<p id="msg" class="err"></p><button>Mở khoá</button></form>`, `
$('f').onsubmit=async(e)=>{e.preventDefault();const r=await call('POST','/desktop/unlock',{pin:$('pin').value});
if(r.ok){location.href='/pos/';return}$('pin').value='';$('msg').textContent=(r.error&&r.error.message)||'Sai PIN.'};`)
}

export function settingsPage(): string {
  return page('Cài đặt máy', `
<h1>Cài đặt máy</h1>
<table id="st"></table>
<label for="enc">Cách in chữ Việt</label>
<select id="enc"><option value="raster">Ảnh (chắc chắn ra dấu — mặc định)</option><option value="cp1258">Bảng mã CP1258</option><option value="tcvn3">Bảng mã TCVN3 (ABC)</option><option value="ascii">Không dấu</option></select>
<label for="cp">Số bảng mã của máy in (ESC t n, bỏ trống = mặc định)</label><input id="cp" inputmode="numeric" maxlength="3">
<button id="save">Lưu</button> <button id="test" class="sec">In thử</button><p id="pmsg" class="muted"></p>
<h1 style="margin-top:24px">PIN</h1>
<label for="old">PIN hiện tại</label><input id="old" type="password" inputmode="numeric" maxlength="8">
<label for="new">PIN mới (4–8 số)</label><input id="new" type="password" inputmode="numeric" maxlength="8">
<button id="setpin">Đổi PIN</button> <button id="lock" class="sec">Khoá máy</button><p id="kmsg" class="err"></p>
<p><a href="/pos/">← Về máy bán</a> · <a href="/desktop/ui/pair">Ghép lại</a></p>`, `
async function load(){const s=(await call('GET','/desktop/status')).data||{};const o=s.outbox||{};
$('st').innerHTML='';const add=(k,v)=>{const tr=document.createElement('tr');const a=document.createElement('td');a.textContent=k;const b=document.createElement('td');b.textContent=v;tr.append(a,b);$('st').append(tr)};
add('Cửa hàng',s.siteUrl||'chưa ghép');add('Chi nhánh',s.branch||'—');add('Mã máy',s.deviceId||'—');add('Trạng thái',s.revoked?'ĐÃ BỊ THU HỒI':s.online?'có mạng':'mất mạng');
add('Đơn chờ gửi',String(o.pending||0)+' (bị từ chối: '+(o.rejected||0)+')');add('Số phiếu còn',String(s.codesLeft||0));
$('enc').value=(s.printer&&s.printer.encoding)||'raster';$('cp').value=(s.printer&&s.printer.codePage)||'';$('old').hidden=$('old').previousElementSibling.hidden=!s.hasPin}
$('save').onclick=async()=>{const r=await call('POST','/desktop/printer',{encoding:$('enc').value,codePage:$('cp').value?Number($('cp').value):null});$('pmsg').textContent=r.ok?'Đã lưu.':(r.error&&r.error.message)};
$('test').onclick=async()=>{const r=await call('POST','/desktop/print-test',{});$('pmsg').textContent=r.ok?'Đã in thử ra '+r.data.file:(r.error&&r.error.message)};
$('setpin').onclick=async()=>{const r=await call('POST','/desktop/pin',{pin:$('new').value,currentPin:$('old').value||undefined});$('kmsg').className=r.ok?'ok':'err';$('kmsg').textContent=r.ok?'Đã đổi PIN.':(r.error&&r.error.message);$('old').value=$('new').value='';load()};
$('lock').onclick=async()=>{const r=await call('POST','/desktop/lock',{});if(r.ok)location.href='/desktop/ui/unlock';else{$('kmsg').className='err';$('kmsg').textContent=(r.error&&r.error.message)}};
load();`)
}
