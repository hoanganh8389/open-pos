/**
 * Kiểm cú pháp JS nằm trong <script> của các file PHP template.
 *
 * VÌ SAO CẦN: `php -l` chỉ kiểm PHP, mù hoàn toàn với JS bên trong <script>.
 * Một chuỗi bị xuống dòng giữa chừng làm chết toàn bộ script của trang — trang
 * mở ra trắng trơn, không bảng, không dữ liệu — mà lint vẫn báo sạch.
 *
 * Chạy: node check-inline-js.js <file.php> [file2.php ...]
 */
const fs = require('fs');
const vm = require('vm');

const files = process.argv.slice(2);
let bad = 0;
let checked = 0;

files.forEach((file) => {
  const src = fs.readFileSync(file, 'utf8');
  const re = /<script\b([^>]*)>([\s\S]*?)<\/script>/gi;
  let m;
  let idx = 0;

  while ((m = re.exec(src)) !== null) {
    const attrs = m[1] || '';
    const body = m[2] || '';
    idx += 1;

    // Bỏ qua thẻ chỉ nạp file ngoài, và khối template không phải JS
    if (/\bsrc\s*=/.test(attrs)) continue;
    if (/type\s*=\s*["'](?!text\/javascript|module)/.test(attrs)) continue;
    if (body.trim() === '') continue;

    // Khối có PHP nhúng thì không parse được như JS thuần — thay bằng chỗ trống
    const cleaned = body.replace(/<\?php[\s\S]*?\?>/g, '0').replace(/<\?=[\s\S]*?\?>/g, '0');

    checked += 1;
    const line = src.slice(0, m.index).split('\n').length;

    try {
      new vm.Script(cleaned, { filename: `${file}:<script #${idx}>` });
    } catch (e) {
      bad += 1;
      console.log(`  LOI  ${file}  <script> thu ${idx} (dong ~${line})`);
      console.log(`       ${e.message}`);
    }
  }
});

console.log(`\nDa kiem ${checked} khoi <script> trong ${files.length} file — ${bad} loi.\n`);
process.exit(bad > 0 ? 1 : 0);
