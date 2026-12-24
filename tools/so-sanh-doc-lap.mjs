#!/usr/bin/env node
// [2026-12-23 Nguyễn Văn Thủy] G3 — so dữ liệu song song: API đọc ở WP (tgs-pos/v1/pos/*) với API kế toán (/m/pos/*) cho cùng yêu cầu (đóng góp)
/**
 * So từng trường giá / thuế / ĐVT / tồn giữa phản hồi WP và phản hồi kế toán của CÙNG một yêu cầu (danh mục hoặc tồn), ra danh sách lệch kèm
 * mã lý do + giải thích. Hàm thuần (không gọi mạng): lấy phản hồi bằng curl / trình duyệt / test rồi đưa tệp JSON vào.
 *
 *   node tools/so-sanh-doc-lap.mjs --wp wp-snapshot.json --ketoan kt-snapshot.json [--kind catalog|stock] [--strip-prefix G3T-]
 *        [--out lech.json] [--fail-on-main]
 *
 * Tệp vào: khuôn { ok, data } của API, hoặc thẳng `data` ({ items } với danh mục, mảng với tồn / tìm hàng).
 * Mã thoát: 0; với --fail-on-main thì 1 khi còn lệch ở trường chính (giá, thuế, ĐVT, tỉ lệ, tồn) — dùng làm cổng khi so trên UAT.
 */
import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { resolve } from 'node:path'

/** Lý do lệch → [trường chính?, giải thích]. */
export const REASONS = {
  'thieu-o-wp': [true, 'Mã có ở kế toán, không có ở WP: cầu nối chưa kéo mã về bảng mạng, hoặc WP đang để ngừng bán / đã xoá / chỉ nhập.'],
  'thieu-o-ketoan': [false, 'Mã chỉ có ở WP: hàng HTSoft cũ chưa có trong kế toán, hoặc kế toán đã ngừng bán mà cầu nối chưa kéo trạng thái.'],
  'thue-wp-cu': [true, 'Kế toán chưa khai thuế đầu ra cho mã (null) nhưng WP còn thuế HTSoft cũ: cầu nối tắt đồng bộ thuế (SYNC_TAX = false, §7 Q5). Xử lý ở G4 (kéo thuế cho mã chưa khai, cổng kiểm).'],
  'thue-chua-keo': [true, 'Kế toán có thuế, WP chưa có (null): mã kéo về sau khi tắt đồng bộ thuế — G4 bật kéo thuế cho mã chưa khai.'],
  'thue-lech': [true, 'Thuế hai bên khác nhau: SYNC_TAX tắt nên WP không nhận thuế đã sửa ở kế toán (449 mã lệch, Q5) — xử lý ở G4 trước khi bật đồng bộ.'],
  'dvt-chua-keo': [true, 'WP chưa có Bảng gốc / ô giá của mã (units rỗng, giá 0) trong khi kế toán có: cầu nối chưa kéo giá / ĐVT của mã.'],
  'dvt-thieu-o-ketoan': [true, 'WP có ĐVT / giá mà kế toán chưa có dòng giá cho chi nhánh: ô giá HTSoft cũ ở WP, kế toán chưa khai giá.'],
  'dvt-lech': [true, 'Tập ĐVT hai bên khác nhau: Bảng gốc ở WP chưa kéo lần sửa ĐVT mới nhất của kế toán.'],
  'ti-le-lech': [true, 'Tỉ lệ quy đổi khác nhau cho cùng ĐVT: Bảng gốc WP cũ hơn kế toán.'],
  'gia-lech': [true, 'Giá cùng ĐVT khác nhau: bảng giá chi nhánh ở kế toán khác bảng giá áp cho shop ở WP (gán bảng giá theo chi nhánh), hoặc cầu nối chưa kéo lần sửa giá mới nhất.'],
  'gia-co-ban-lech': [true, 'Giá ĐVT nhỏ nhất (price) khác nhau — hệ quả của lệch giá / ĐVT ở trên.'],
  'dvt-co-ban-lech': [true, 'ĐVT nhỏ nhất (unitName) khác nhau: WP lấy dòng tỉ lệ 1 của Bảng gốc, kế toán lấy ĐVT của mặt hàng.'],
  'dvt-mac-dinh-lech': [false, 'ĐVT bán mặc định khác nhau (cờ isDefault của Bảng gốc WP cũ hơn kế toán).'],
  'khai-thue-wp-khong-co': [false, 'WP chưa có cột "Khai thuế" (kế toán DM10, NT-DM-026): WP coi như khai khi gửi thuế.'],
  'thong-tin-lech': [false, 'Trường mô tả khác nhau (tên, mã vạch, nhóm, biến thể, gửi thuế, itemId): cầu nối chưa kéo lần sửa mới nhất, hoặc nhóm hàng cũ của WP.'],
  'ton-lech': [true, 'Tồn khác nhau: kế toán tính kho bán mặc định + chứng từ đang chờ chốt ngày và tách phần không hoá đơn (z); WP tính sổ bản sao đã duyệt của shop + chuyển kho mạng, chưa tách z. Lệch còn lại = chứng từ chưa về bản sao.'],
  'ton-z-chua-tach': [false, 'Kế toán tách tồn không hoá đơn (z > 0, available = tồn có hoá đơn); WP chưa tách (z = 0, available = tồn tổng).'],
}

/** Bóc khuôn API: { ok, data } → data; danh mục { items } → items. */
export function unwrap(json) {
  let d = json && typeof json === 'object' && 'ok' in json && 'data' in json ? json.data : json
  if (d && !Array.isArray(d) && Array.isArray(d.items)) d = d.items
  if (!Array.isArray(d)) throw new Error('Không nhận ra khuôn: cần { ok, data }, { items } hoặc mảng')
  return d
}

const key = (sku, strip) => {
  let s = String(sku).trim().toUpperCase()
  if (strip && s.startsWith(strip.toUpperCase())) s = s.slice(strip.length)
  return s
}
const unitKey = (u) => String(u).trim().toLowerCase()
const row = (sku, field, wp, kt, reason) => ({ sku, field, wp, kt, reason, main: REASONS[reason][0], explain: REASONS[reason][1] })

function compareUnits(sku, w, k, out) {
  const wu = new Map((w.units ?? []).map((u) => [unitKey(u.unit), u]))
  const ku = new Map((k.units ?? []).map((u) => [unitKey(u.unit), u]))
  if (!wu.size && ku.size) return void out.push(row(sku, 'units', [], k.units, 'dvt-chua-keo'))
  if (wu.size && !ku.size) return void out.push(row(sku, 'units', w.units, [], 'dvt-thieu-o-ketoan'))
  const names = (m) => [...m.keys()].sort().join('|')
  if (names(wu) !== names(ku)) out.push(row(sku, 'units', [...wu.keys()], [...ku.keys()], 'dvt-lech'))
  for (const [name, a] of wu) {
    const b = ku.get(name)
    if (!b) continue
    if (Math.abs(Number(a.ratio) - Number(b.ratio)) > 1e-6) out.push(row(sku, `units[${a.unit}].ratio`, a.ratio, b.ratio, 'ti-le-lech'))
    if ((a.price ?? null) !== (b.price ?? null)) out.push(row(sku, `units[${a.unit}].price`, a.price ?? null, b.price ?? null, 'gia-lech'))
    if (Boolean(a.isDefault) !== Boolean(b.isDefault)) out.push(row(sku, `units[${a.unit}].isDefault`, Boolean(a.isDefault), Boolean(b.isDefault), 'dvt-mac-dinh-lech'))
  }
}

/** So danh mục (snapshot hoặc kết quả tìm hàng). `strip`: tiền tố bỏ khỏi mã WP trước khi ghép (dữ liệu thử). */
export function compareCatalog(wpInput, ktInput, { strip = '' } = {}) {
  const wp = new Map(unwrap(wpInput).map((p) => [key(p.sku, strip), p]))
  const kt = new Map(unwrap(ktInput).map((p) => [key(p.sku, ''), p]))
  const out = []
  for (const [sku, k] of kt) {
    const w = wp.get(sku)
    if (!w) { out.push(row(k.sku, 'sku', null, k.sku, 'thieu-o-wp')); continue }
    const wt = w.taxRate ?? null
    const ktx = k.taxRate ?? null
    if (wt !== ktx) out.push(row(k.sku, 'taxRate', wt, ktx, ktx === null ? 'thue-wp-cu' : wt === null ? 'thue-chua-keo' : 'thue-lech'))
    compareUnits(k.sku, w, k, out)
    if (w.price !== k.price) out.push(row(k.sku, 'price', w.price, k.price, 'gia-co-ban-lech'))
    if (String(w.unitName ?? '').toLowerCase() !== String(k.unitName ?? '').toLowerCase()) out.push(row(k.sku, 'unitName', w.unitName, k.unitName, 'dvt-co-ban-lech'))
    if ('declareTax' in k && Boolean(w.declareTax) !== Boolean(k.declareTax)) out.push(row(k.sku, 'declareTax', w.declareTax, k.declareTax, 'khai-thue-wp-khong-co'))
    for (const f of ['name', 'barcode', 'variant', 'sendTax', 'itemId', 'parentItemId']) {
      if ((w[f] ?? null) !== (k[f] ?? null)) out.push(row(k.sku, f, w[f] ?? null, k[f] ?? null, 'thong-tin-lech'))
    }
  }
  for (const [sku, w] of wp) if (!kt.has(sku)) out.push(row(w.sku, 'sku', w.sku, null, 'thieu-o-ketoan'))
  return { rows: out, summary: summarize(out, wp.size, kt.size) }
}

/** So tồn của cùng danh sách mã. */
export function compareStock(wpInput, ktInput, { strip = '' } = {}) {
  const wp = new Map(unwrap(wpInput).map((r) => [key(r.sku, strip), r]))
  const kt = new Map(unwrap(ktInput).map((r) => [key(r.sku, ''), r]))
  const out = []
  for (const [sku, k] of kt) {
    const w = wp.get(sku)
    if (!w) { out.push(row(k.sku, 'sku', null, k.sku, 'thieu-o-wp')); continue }
    const total = (r) => Number(r.total ?? r.available)
    if (Math.abs(total(w) - total(k)) > 1e-6) out.push(row(k.sku, 'total', total(w), total(k), 'ton-lech'))
    else if (Math.abs(Number(w.available) - Number(k.available)) > 1e-6) out.push(row(k.sku, 'available', w.available, k.available, Number(k.z ?? 0) > 0 && Number(w.z ?? 0) === 0 ? 'ton-z-chua-tach' : 'ton-lech'))
  }
  for (const [sku, w] of wp) if (!kt.has(sku)) out.push(row(w.sku, 'sku', w.sku, null, 'thieu-o-ketoan'))
  return { rows: out, summary: summarize(out, wp.size, kt.size) }
}

function summarize(rows, wpCount, ktCount) {
  const byReason = {}
  for (const r of rows) byReason[r.reason] = (byReason[r.reason] ?? 0) + 1
  const skus = new Set(rows.filter((r) => r.main).map((r) => r.sku.toUpperCase()))
  return { wpCount, ktCount, rows: rows.length, mainRows: rows.filter((r) => r.main).length, skusWithMainDiff: skus.size, byReason }
}

/** Bảng markdown: tóm tắt theo lý do (kèm giải thích) + tối đa `limit` dòng lệch. */
export function toMarkdown({ rows, summary }, limit = 50) {
  const lines = [`WP ${summary.wpCount} mã · kế toán ${summary.ktCount} mã · ${summary.rows} dòng lệch (${summary.mainRows} ở trường chính, ${summary.skusWithMainDiff} mã)`, '',
    '| Lý do | Số dòng | Chính | Giải thích |', '|---|---|---|---|']
  for (const [reason, n] of Object.entries(summary.byReason).sort((a, b) => b[1] - a[1])) lines.push(`| ${reason} | ${n} | ${REASONS[reason][0] ? 'có' : 'không'} | ${REASONS[reason][1]} |`)
  if (rows.length) {
    lines.push('', '| Mã | Trường | WP | Kế toán | Lý do |', '|---|---|---|---|---|')
    for (const r of rows.slice(0, limit)) lines.push(`| ${r.sku} | ${r.field} | ${JSON.stringify(r.wp)} | ${JSON.stringify(r.kt)} | ${r.reason} |`)
    if (rows.length > limit) lines.push(`| … | | | | còn ${rows.length - limit} dòng |`)
  }
  return lines.join('\n')
}

function main(argv) {
  const arg = (name) => { const i = argv.indexOf(`--${name}`); return i >= 0 ? argv[i + 1] : undefined }
  const wpFile = arg('wp'); const ktFile = arg('ketoan')
  if (!wpFile || !ktFile) {
    console.error('Cách dùng: node tools/so-sanh-doc-lap.mjs --wp <tệp> --ketoan <tệp> [--kind catalog|stock] [--strip-prefix X] [--out lech.json] [--fail-on-main]')
    return 2
  }
  const read = (f) => JSON.parse(readFileSync(f, 'utf8').replace(/^\uFEFF/, ''))
  const kind = arg('kind') ?? 'catalog'
  const opts = { strip: arg('strip-prefix') ?? '' }
  const result = kind === 'stock' ? compareStock(read(wpFile), read(ktFile), opts) : compareCatalog(read(wpFile), read(ktFile), opts)
  console.log(toMarkdown(result, Number(arg('limit') ?? 50)))
  const out = arg('out')
  if (out) writeFileSync(out, JSON.stringify(result, null, 2) + '\n')
  return argv.includes('--fail-on-main') && result.summary.mainRows > 0 ? 1 : 0
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) process.exitCode = main(process.argv.slice(2))
