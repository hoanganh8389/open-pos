/**
 * Soát tài liệu: mọi tên hàm và đường dẫn file nhắc trong .md phải có thật.
 *
 * VÌ SAO CẦN: tài liệu sai còn tệ hơn không có tài liệu — người đọc tin rồi đi
 * tìm một hàm không tồn tại, hoặc tệ hơn, nối dây vào nó.
 *
 * Phần trong mục "đã gỡ bỏ" thì NGƯỢC LẠI: những tên ở đó phải KHÔNG còn trong
 * code. Nếu còn, nghĩa là tài liệu nói đã dọn mà thực tế chưa.
 *
 * Chạy: node tools/audit-doc.js docs/TEN-TAI-LIEU.md
 */
const fs = require('fs');
const path = require('path');

const PLUGIN = path.resolve(__dirname, '..');
const PLUGINS_ROOT = path.resolve(PLUGIN, '..');

const docPath = process.argv[2];
if (!docPath) {
  console.error('Thiếu đường dẫn tài liệu.');
  process.exit(2);
}

const doc = fs.readFileSync(path.resolve(PLUGIN, docPath), 'utf8');

/* Mục "đã gỡ bỏ": tên ở đây phải VẮNG khỏi code, không phải có mặt. */
const removedSection = (() => {
  const m = doc.match(/##\s*\d+\.\s*Những gì đã gỡ bỏ[\s\S]*?(?=\n##\s|\n*$)/);
  return m ? m[0] : '';
})();

const SEARCH_DIRS = [
  path.join(PLUGIN, 'assets/js'),
  path.join(PLUGIN, 'templates/front'),
  path.join(PLUGIN, 'templates/front/partials'),
  path.join(PLUGIN, 'functions'),
  path.join(PLUGIN, 'functions/ajax'),
  path.join(PLUGIN, 'tools'),
  // Tài liệu có nhắc tới field của API Viettel — tra sang plugin hoá đơn
  path.join(PLUGINS_ROOT, 'tgs-viettel-invoice/includes'),
  path.join(PLUGINS_ROOT, 'tgs_selling_policy/includes'),
];

const corpus = SEARCH_DIRS
  .filter((d) => fs.existsSync(d))
  .flatMap((d) => fs.readdirSync(d)
    .filter((f) => /\.(php|js)$/.test(f))
    .map((f) => fs.readFileSync(path.join(d, f), 'utf8')))
  .join('\n');

/** Tìm một file ở bất kỳ plugin nào, chấp nhận cả tên trần */
function fileExists(rel) {
  const plugins = fs.readdirSync(PLUGINS_ROOT)
    .filter((d) => fs.statSync(path.join(PLUGINS_ROOT, d)).isDirectory());

  // Đường dẫn đã kèm sẵn tên plugin (vd tgs-viettel-invoice/includes/…)
  if (fs.existsSync(path.join(PLUGINS_ROOT, rel))) return true;

  if (plugins.some((p) => fs.existsSync(path.join(PLUGINS_ROOT, p, rel)))) return true;

  // tên trần: quét đệ quy vài thư mục quen thuộc
  const base = path.basename(rel);
  const stack = [PLUGIN];
  while (stack.length) {
    const dir = stack.pop();
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      if (entry.name === 'node_modules' || entry.name.startsWith('.')) continue;
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) stack.push(full);
      else if (entry.name === base) return true;
    }
  }
  return false;
}

let bad = 0;

console.log('đường dẫn file:');
const files = new Set((doc.match(/`([\w./-]+\.(?:php|js|md))`/g) || [])
  .map((m) => m.replace(/`/g, '')));

files.forEach((f) => {
  if (fileExists(f)) console.log('  ok      ' + f);
  else { console.log('  THIẾU   ' + f); bad += 1; }
});

console.log('\ntên hàm / biến:');
const names = new Set();
(doc.match(/`([a-zA-Z_][\w:]*)\(\)`/g) || [])
  .forEach((m) => names.add(m.replace(/[`()]/g, '').split('::').pop()));
(doc.match(/`(\$?[a-zA-Z_][a-zA-Z0-9_]{4,})`/g) || []).forEach((m) => {
  const n = m.replace(/[`$]/g, '');
  if (/[a-z][A-Z]/.test(n) || /_/.test(n)) names.add(n);
});

[...names].sort().forEach((n) => {
  const shouldBeGone = removedSection.includes(n);
  const present = corpus.includes(n);

  if (shouldBeGone && present) {
    console.log(`  CHƯA DỌN  ${n}  (tài liệu nói đã gỡ nhưng code vẫn còn)`);
    bad += 1;
  } else if (shouldBeGone) {
    console.log('  ok (đã gỡ) ' + n);
  } else if (present) {
    console.log('  ok      ' + n);
  } else {
    console.log('  THIẾU   ' + n);
    bad += 1;
  }
});

console.log(`\n${bad} mục lệch giữa tài liệu và code.\n`);
process.exit(bad > 0 ? 1 : 0);
