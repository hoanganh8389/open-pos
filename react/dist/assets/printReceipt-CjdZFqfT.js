import{T as e}from"./client-D7JLY5QK.js";import{n as t}from"./loader-circle-DEEO-Pw9.js";import{n}from"./shopVoucher-CTQu-gtN.js";var r=t(`printer`,[[`path`,{d:`M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2`,key:`143wyd`}],[`path`,{d:`M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6`,key:`1itne7`}],[`rect`,{x:`6`,y:`14`,width:`12`,height:`8`,rx:`1`,key:`1ue0tg`}]]),i=`1900 636605`,a=`thegioisua.com`;function o(e){let t=e.trim();return t.length<=4?t:`${`*`.repeat(t.length-4)}${t.slice(-4)}`}function s(e){let t=new Date(e),n=e=>String(e).padStart(2,`0`);return`${n(t.getDate())}/${n(t.getMonth()+1)}/${t.getFullYear()} ${n(t.getHours())}:${n(t.getMinutes())}:${n(t.getSeconds())}`}function c(t,r){let c=r.store.phone||i,l=r.store.website||a,u=0,d=0,f=t.lines.map(t=>{let n=t.unitPrice*t.unitQty,r=t.amount+t.taxAmount;return u+=t.unitQty,d+=n,{name:t.name,sku:t.sku,unit:t.unitName,qty:e(t.unitQty),price:e(t.unitPrice),discount:e(n-r),total:e(r)}}),p=d-t.total,m=t.customer,h=[],g=t.loyalty;if(g){g.earned&&h.push({label:`Điểm tích đơn này`,value:`+${e(g.earned)}`}),g.redeemed&&h.push({label:`Điểm đã đổi`,value:`−${e(g.redeemed)}`}),h.push({label:`Điểm còn (hạng ${g.tierName})`,value:e(g.balanceAfter)});for(let t of g.vouchers)h.push({label:`Voucher ${t.code}`,value:t.discountType===`percent`?`${t.discountValue}%`:e(t.discountValue)})}for(let e of t.usedVouchers??[])h.push({label:`Đã dùng voucher ${e}`,value:`✓`});let _=t;for(let t of _.voucherUses??[])t.issuer===`tgs`&&h.push({label:`Voucher ${t.code} (${t.campaignName})`,value:`−${e(t.amount)}`});h.push(...n(_.issuedVouchers));let v=(_.voucherUses??[]).filter(e=>e.issuer===`brand`),y=t.total-v.reduce((e,t)=>e+t.amount,0),b=[];for(let t of v)b.push({label:`Voucher ${t.code} (${t.campaignName})`,value:e(t.amount)});let x=t.payment;if(x.mode===`cash`)b.push({label:`Tiền mặt`,value:e(y)}),b.push({label:`Khách thanh toán`,value:e(x.cashGiven)}),b.push({label:`Tiền trả lại khách`,value:e(x.change??x.cashGiven-y)});else if(x.mode===`credit`)b.push({label:`Chưa thanh toán`,value:e(t.total)});else if(x.mode===`qr`)b.push({label:`Chuyển khoản QR`,value:e(y)});else{for(let t of x.parts){let n=r.methodName?.(t.method)??t.method;b.push({label:t.voucherCount?`${n} (${t.voucherCount} tờ)`:n,value:e(t.amount)})}b.push({label:`Khách thanh toán`,value:e(x.parts.reduce((e,t)=>e+t.amount,0))})}return{store:{name:r.store.name,lines:[`${c}  |  ${l}`,...r.store.address?[r.store.address]:[],...r.store.hours?[`Giờ mở cửa: ${r.store.hours}`]:[]]},title:`PHIẾU BÁN HÀNG`,meta:[{label:`Số HĐ`,value:t.code},{label:`Ngày`,value:s(t.createdAt)},{label:`Thu ngân`,value:r.cashier},...m.id?[{label:`Khách hàng`,value:m.name}]:[],...m.phone?[{label:`Số điện thoại`,value:o(m.phone)}]:[]],items:f,summary:[{label:`Số lượng mặt hàng`,value:e(u)},{label:`Tổng tiền hàng`,value:e(d)},...p>0?[{label:`Tổng giảm giá`,value:`-${e(p)}`}]:[],{label:`TỔNG THANH TOÁN`,value:e(t.total),strong:!0},{label:`Trong đó thuế GTGT`,value:e(t.taxTotal)}],payment:b,loyalty:h,footer:[[`Giá trên đã bao gồm thuế GTGT`,`Phiếu bán hàng có giá trị xuất hóa đơn trong ngày.`],[`Quý khách vui lòng không đổi / trả.`,`Cảm ơn Quý khách và Hẹn gặp lại!`],[`Hotline: ${c}`,`Đặt hàng trực tuyến: ${l}`]],...r.test?{testMark:`BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ`}:{}}}function l(t,n){let r=t.zBill;if(!r?.lines.length)return null;let i=c({...t,code:r.code,lines:r.lines,subtotal:0,taxTotal:0,total:0,payment:{mode:`credit`},usedVouchers:[]},n);return{...i,loyalty:[],title:`PHIẾU HÀNG TẶNG (BILL Z)`,meta:[...i.meta.slice(0,1),{label:`Kèm phiếu bán`,value:t.code},...i.meta.slice(1)],summary:[{label:`Số lượng mặt hàng`,value:e(r.lines.reduce((e,t)=>e+t.unitQty,0))}],payment:[{label:`Hàng tặng kèm`,value:`Không thu tiền`}]}}var u=e=>e.replace(/&/g,`&amp;`).replace(/</g,`&lt;`).replace(/>/g,`&gt;`).replace(/"/g,`&quot;`).replace(/'/g,`&#39;`),d=e=>`<div class="r-row${e.strong?` r-strong`:``}"><span>${u(e.label)}</span><span>${u(e.value)}</span></div>`,f=`
.receipt { width: 72mm; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: black; line-height: 1.35; }
.receipt .r-center { text-align: center; }
.receipt .r-store { font-weight: 700; font-size: 13px; text-transform: uppercase; }
.receipt .r-title { font-weight: 700; font-size: 14px; margin: 6px 0 4px; }
.receipt .r-test { border: 1.5px dashed black; font-weight: 700; padding: 2px; margin: 4px 0; text-align: center; }
.receipt .r-div { border-top: 1px dashed black; margin: 5px 0; }
.receipt .r-row { display: flex; justify-content: space-between; gap: 8px; }
.receipt .r-row span:last-child { text-align: right; white-space: nowrap; }
.receipt .r-strong { font-weight: 700; font-size: 13px; }
.receipt table { width: 100%; border-collapse: collapse; font-size: inherit; }
.receipt th { font-weight: 700; text-align: right; border-bottom: 1px solid black; padding: 2px 0; }
.receipt th:first-child, .receipt td:first-child { text-align: left; }
.receipt td { text-align: right; vertical-align: top; padding: 2px 0; }
.receipt th + th, .receipt td + td { padding-left: 4px; white-space: nowrap; }
.receipt .r-sub { font-size: 9px; }
.receipt .r-foot { text-align: center; font-size: 10px; margin-top: 4px; }
.receipt .r-foot div + div { margin-top: 1px; }
.receipt .r-foot > div { margin-bottom: 4px; }
`;function p(e){let t=e.testMark?`<div class="r-test">${u(e.testMark)}</div>`:``,n=e.items.map(e=>`<tr><td><div>${u(e.name)}</div><div class="r-sub">${u(e.sku)} · ${u(e.unit)}</div></td><td>${e.qty}</td><td>${e.price}</td><td>${e.discount}</td><td>${e.total}</td></tr>`).join(``);return`<div class="receipt">
${t}
<div class="r-center"><div class="r-store">${u(e.store.name)}</div>${e.store.lines.map(e=>`<div>${u(e)}</div>`).join(``)}
<div class="r-title">${u(e.title)}</div></div>
${e.meta.map(d).join(``)}
<div class="r-div"></div>
<table><thead><tr><th>Tên hàng</th><th>SL</th><th>Đơn giá</th><th>CK</th><th>Thành tiền</th></tr></thead><tbody>${n}</tbody></table>
<div class="r-div"></div>
${e.summary.map(d).join(``)}
<div class="r-div"></div>
${e.payment.map(d).join(``)}
<div class="r-div"></div>
${e.loyalty.length?`${e.loyalty.map(d).join(``)}<div class="r-div"></div>`:``}
<div class="r-foot">${e.footer.map(e=>`<div>${e.map(e=>`<div>${u(e)}</div>`).join(``)}</div>`).join(``)}</div>
${t}
</div>`}var m=25.4/96;function h(e,t=80){return`@page { size: ${t}mm ${Math.max(40,Math.ceil(e*m)+2)}mm; margin: 0; }`}function g(e,t=80){return`<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Bill</title>
<style>
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: white; width: ${t}mm; max-width: ${t}mm; }
body { padding: 2mm 0 4mm; }
.receipt-page { break-after: page; break-inside: avoid; }
.receipt-page:last-child { break-after: auto; }
${f}
</style>
<style id="receipt-page-size">@page { size: ${t}mm 200mm; margin: 0; }</style>
</head><body>${e.map(e=>`<div class="receipt-page">${p(e)}</div>`).join(``)}</body></html>`}function _(e){let t=Array.isArray(e)?e:[e];return new Promise(e=>{let n=document.createElement(`iframe`);n.setAttribute(`aria-hidden`,`true`),n.style.position=`fixed`,n.style.right=`0`,n.style.bottom=`0`,n.style.width=`80mm`,n.style.height=`0`,n.style.border=`0`,n.style.visibility=`hidden`,document.body.appendChild(n);let r=n.contentDocument;r.open(),r.write(g(t)),r.close();let i=n.contentWindow,a=Array.from(r.querySelectorAll(`.receipt-page`)),o=a.length?Math.max(...a.map(e=>e.scrollHeight)):r.body.scrollHeight,s=r.getElementById(`receipt-page-size`);s&&(s.textContent=h(o+23));let c=()=>{n.remove(),e()};i.addEventListener(`afterprint`,c,{once:!0}),setTimeout(c,6e4),i.focus(),i.print()})}export{p as a,l as i,f as n,r as o,c as r,_ as t};