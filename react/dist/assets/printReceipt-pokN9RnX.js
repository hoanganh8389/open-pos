import{E as e}from"./client-CjJV1Q3a.js";import{v as t}from"./checkout-CFYzTD38.js";import{n}from"./loader-circle-BDNHKlnF.js";var r=n(`printer`,[[`path`,{d:`M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2`,key:`143wyd`}],[`path`,{d:`M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6`,key:`1itne7`}],[`rect`,{x:`6`,y:`14`,width:`12`,height:`8`,rx:`1`,key:`1ue0tg`}]]);function i(e){let t=e.trim();return t.length<=4?t:`${`*`.repeat(t.length-4)}${t.slice(-4)}`}function a(e){let t=new Date(e),n=e=>String(e).padStart(2,`0`);return`${n(t.getDate())}/${n(t.getMonth()+1)}/${t.getFullYear()} ${n(t.getHours())}:${n(t.getMinutes())}:${n(t.getSeconds())}`}function o(n,r){let o=r.store.phone?.trim()??``,s=r.store.website?.trim()??``,c=0,l=n.lines.map(t=>{let n=t.unitPrice*t.unitQty,r=t.amount+t.taxAmount;return c+=n,{name:t.name,sku:t.sku,unit:t.unitName,qty:e(t.unitQty),price:e(t.unitPrice),discount:e(n-r),total:e(r)}}),u=c-n.total,d=n.customer,f=[],p=n.loyalty;if(p){p.earned&&f.push({label:`Điểm tích đơn này`,value:`+${e(p.earned)}`}),p.redeemed&&f.push({label:`Điểm đã đổi`,value:`−${e(p.redeemed)}`}),f.push({label:`Điểm còn (hạng ${p.tierName})`,value:e(p.balanceAfter)});for(let t of p.vouchers)f.push({label:`Voucher ${t.code}`,value:t.discountType===`percent`?`${t.discountValue}%`:e(t.discountValue)})}for(let e of n.usedVouchers??[])f.push({label:`Đã dùng voucher ${e}`,value:`✓`});let m=n;for(let t of m.voucherUses??[])t.issuer===`tgs`&&f.push({label:`Voucher ${t.code} (${t.campaignName})`,value:`−${e(t.amount)}`});f.push(...t(m.issuedVouchers));let h=(m.voucherUses??[]).filter(e=>e.issuer===`brand`),g=n.total-h.reduce((e,t)=>e+t.amount,0),_=[];for(let t of h)_.push({label:`Voucher ${t.code} (${t.campaignName})`,value:e(t.amount)});let v=n.payment,y=n.debt?.amount??0;if(v.mode===`cash`&&y>0)_.push({label:`Tiền mặt`,value:e(g-y)}),_.push({label:`Khách thanh toán`,value:e(v.cashGiven)}),_.push({label:`Còn nợ`,value:e(y)});else if(v.mode===`cash`)_.push({label:`Tiền mặt`,value:e(g)}),_.push({label:`Khách thanh toán`,value:e(v.cashGiven)}),_.push({label:`Tiền trả lại khách`,value:e(v.change??v.cashGiven-g)});else if(v.mode===`credit`)_.push({label:`Chưa thanh toán`,value:e(n.total)});else if(v.mode===`qr`)_.push({label:`Chuyển khoản QR`,value:e(g)});else{for(let t of v.parts){let n=r.methodName?.(t.method)??t.method;_.push({label:t.voucherCount?`${n} (${t.voucherCount} tờ)`:n,value:e(t.amount)})}_.push({label:`Khách thanh toán`,value:e(v.parts.reduce((e,t)=>e+t.amount,0))}),y>0&&_.push({label:`Còn nợ`,value:e(y)})}let b=[o,s].filter(Boolean).join(`  |  `);return{store:{name:r.store.name,lines:[...b?[b]:[],...r.store.address?[r.store.address]:[],...r.store.hours?[`Giờ mở cửa: ${r.store.hours}`]:[]],...r.store.logoUrl?{logoUrl:r.store.logoUrl}:{}},title:`PHIẾU BÁN HÀNG`,meta:[{label:`Số HĐ`,value:n.code},{label:`Ngày`,value:a(n.createdAt)},{label:`Thu ngân`,value:r.cashier},...d.id?[{label:`Khách hàng`,value:d.name}]:[],...d.phone?[{label:`Số điện thoại`,value:i(d.phone)}]:[]],items:l,summary:[{label:`Tổng tiền hàng`,value:e(c)},...u>0?[{label:`Tổng giảm giá`,value:`-${e(u)}`}]:[],{label:`Thuế GTGT`,value:e(n.taxTotal)},{label:`TỔNG THANH TOÁN`,value:e(n.total),strong:!0}],payment:_,loyalty:f,footer:[[`Giá trên đã bao gồm thuế GTGT`,`Phiếu bán hàng có giá trị xuất hóa đơn trong ngày.`],[`Quý khách vui lòng không đổi / trả.`,`Cảm ơn Quý khách và Hẹn gặp lại!`]],...r.test?{testMark:`BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ`}:{}}}function s(t,n){let r=t.zBill;if(!r?.lines.length)return null;let i=o({...t,code:r.code,lines:r.lines,subtotal:0,taxTotal:0,total:0,payment:{mode:`credit`},usedVouchers:[]},n);return{...i,loyalty:[],title:`PHIẾU HÀNG TẶNG (BILL Z)`,meta:[...i.meta.slice(0,1),{label:`Kèm phiếu bán`,value:t.code},...i.meta.slice(1)],summary:[{label:`Số lượng mặt hàng`,value:e(r.lines.reduce((e,t)=>e+t.unitQty,0))}],payment:[{label:`Hàng tặng kèm`,value:`Không thu tiền`}]}}var c=e=>e.replace(/&/g,`&amp;`).replace(/</g,`&lt;`).replace(/>/g,`&gt;`).replace(/"/g,`&quot;`).replace(/'/g,`&#39;`),l=e=>`<div class="r-row${e.strong?` r-strong`:``}"><span>${c(e.label)}</span><span>${c(e.value)}</span></div>`,u=`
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
.receipt .r-logo { display: block; max-width: 48mm; max-height: 18mm; margin: 0 auto 3px; object-fit: contain; }
`;function d(e){let t=e.testMark?`<div class="r-test">${c(e.testMark)}</div>`:``,n=e.items.map(e=>`<tr><td><div>${c(e.name)}</div><div class="r-sub">${c(e.sku)} · ${c(e.unit)}</div></td><td>${e.qty}</td><td>${e.price}</td><td>${e.discount}</td><td>${e.total}</td></tr>`).join(``);return`<div class="receipt">
${t}
<div class="r-center">${e.store.logoUrl?`<img class="r-logo" src="${c(e.store.logoUrl)}" alt="">`:``}<div class="r-store">${c(e.store.name)}</div>${e.store.lines.map(e=>`<div>${c(e)}</div>`).join(``)}
<div class="r-title">${c(e.title)}</div></div>
${e.meta.map(l).join(``)}
<div class="r-div"></div>
<table><thead><tr><th>Tên hàng</th><th>SL</th><th>Đơn giá</th><th>CK</th><th>Thành tiền</th></tr></thead><tbody>${n}</tbody></table>
<div class="r-div"></div>
${e.summary.map(l).join(``)}
<div class="r-div"></div>
${e.payment.map(l).join(``)}
<div class="r-div"></div>
${e.loyalty.length?`${e.loyalty.map(l).join(``)}<div class="r-div"></div>`:``}
<div class="r-foot">${e.footer.map(e=>`<div>${e.map(e=>`<div>${c(e)}</div>`).join(``)}</div>`).join(``)}</div>
${t}
</div>`}var f=25.4/96;function p(e,t=80){return`@page { size: ${t}mm ${Math.max(40,Math.ceil(e*f)+2)}mm; margin: 0; }`}function m(e,t=80){return`<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Bill</title>
<style>
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: white; width: ${t}mm; max-width: ${t}mm; }
body { padding: 2mm 0 4mm; }
.receipt-page { break-after: page; break-inside: avoid; }
.receipt-page:last-child { break-after: auto; }
${u}
</style>
<style id="receipt-page-size">@page { size: ${t}mm 200mm; margin: 0; }</style>
</head><body>${e.map(e=>`<div class="receipt-page">${d(e)}</div>`).join(``)}</body></html>`}function h(e){let t=Array.isArray(e)?e:[e];return new Promise(e=>{let n=document.createElement(`iframe`);n.setAttribute(`aria-hidden`,`true`),n.style.position=`fixed`,n.style.right=`0`,n.style.bottom=`0`,n.style.width=`80mm`,n.style.height=`0`,n.style.border=`0`,n.style.visibility=`hidden`,document.body.appendChild(n);let r=n.contentDocument;r.open(),r.write(m(t)),r.close();let i=n.contentWindow;g(r).then(()=>a());function a(){let t=Array.from(r.querySelectorAll(`.receipt-page`)),a=t.length?Math.max(...t.map(e=>e.scrollHeight)):r.body.scrollHeight,o=r.getElementById(`receipt-page-size`);o&&(o.textContent=p(a+23));let s=()=>{n.remove(),e()};i.addEventListener(`afterprint`,s,{once:!0}),setTimeout(s,6e4),i.focus(),i.print()}})}function g(e,t=3e3){let n=Array.from(e.images);return Promise.race([Promise.all(n.map(e=>e.complete?Promise.resolve():new Promise(t=>{e.addEventListener(`load`,()=>t(),{once:!0}),e.addEventListener(`error`,()=>{e.style.display=`none`,t()},{once:!0})}))).then(()=>void 0),new Promise(e=>setTimeout(e,t))])}export{d as a,s as i,u as n,r as o,o as r,h as t};