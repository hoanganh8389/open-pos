# Môi trường Redis object cache — server thật & local

> Ghi lại **hiện trạng đã cấu hình** (29/09/2026) để làm cache ở local xong
> đẩy lên server là chạy y hệt. Kế hoạch thiết kế helper cache xem
> [KE_HOACH_CACHE_RUNTIME_DUNG_CHUNG.md](KE_HOACH_CACHE_RUNTIME_DUNG_CHUNG.md)
> — mục 2.2/3.4 của file đó viết lúc CHƯA có Redis, nay đã có (xem dưới).
>
> **Không ghi mật khẩu vào file này** (repo git). Mật khẩu Redis nằm ở
> `/www/server/redis/redis.conf` (dòng `requirepass`) và trong `wp-config.php`.

---

## 1. Sơ đồ hạ tầng

| Máy | Vai trò | Ghi chú |
|---|---|---|
| **103.20.96.106** (aaPanel, Ubuntu 24.04) | **Web**: Nginx + PHP-FPM 8.3 + **Redis 7.4.7** | Site `quantri.thegioisua.com` ở `/www/wwwroot/quantri.thegioisua.com` |
| **103.20.96.129** (aaPanel) | **Database**: MySQL **8.0.45** | `DB_HOST = 103.20.96.129:3306`, ping từ .106 ≈ 0,16 ms |

- Redis nằm **cùng máy với PHP** (.106). Không cài Redis cho WordPress ở máy DB.
- Máy DB cũ (.106) là **MariaDB 10.11**, máy mới là **MySQL 8** — cùng một câu
  SQL có thể nhanh ở MariaDB nhưng chậm ở MySQL (xem mục 7).

---

## 2. Server thật (.106) — đã cấu hình

### 2.1. Tầng server (aaPanel)

| Thành phần | Giá trị | Đặt ở đâu |
|---|---|---|
| Redis | 7.4.7, `bind 127.0.0.1`, cổng 6379, **có `requirepass`** | App Store → Redis → Setting |
| Giới hạn RAM | `maxmemory 1GB`, `maxmemory-policy volatile-lru` | Redis → Optimization + Config file |
| PHP extension | `redis` (PhpRedis **6.3.0**) cho **PHP 8.3** | App Store → PHP-8.3 → Install extensions |
| OPcache | **CHƯA bật** | (việc tồn — mục 8) |

`volatile-lru` chứ không phải `allkeys-lru`: máy có Mail Server dùng chung Redis;
`volatile-lru` chỉ đẩy key có TTL (cache WP luôn có TTL nhờ `WP_REDIS_MAXTTL`).

### 2.2. Plugin

- **Redis Object Cache 3.0.0** (Till Krüss, bản chính thức wordpress.org) — Network Active.
- **Query Monitor** — Network Active, dùng để đo.
- Drop-in `wp-content/object-cache.php` = *Redis Object Cache Drop-In v3.0.0*.
- **Object Cache Pro: KHÔNG dùng.** Máy chủ license trả `deauthorized` cho domain
  này (không phải lỗi cài đặt). Đã gỡ.

### 2.3. `wp-config.php` (trên dòng `/* That's all, stop editing! */`)

```php
// ===== Redis object cache (plugin Redis Object Cache - miễn phí) =====
// CÔNG TẮC KHẨN CẤP: đổi thành true là WordPress bỏ qua Redis.
define( 'WP_REDIS_DISABLED', false );
define( 'WP_REDIS_GRACEFUL', true );       // Redis chết -> tự lùi về cache thường, site KHÔNG sập
define( 'WP_REDIS_CLIENT', 'phpredis' );
define( 'WP_REDIS_HOST', '127.0.0.1' );
define( 'WP_REDIS_PORT', 6379 );
define( 'WP_REDIS_PASSWORD', '<xem /www/server/redis/redis.conf>' );
define( 'WP_REDIS_DATABASE', 2 );
define( 'WP_REDIS_PREFIX', 'tgs_prod:' );
define( 'WP_REDIS_TIMEOUT', 1 );
define( 'WP_REDIS_READ_TIMEOUT', 1 );
define( 'WP_REDIS_MAXTTL', 3600 * 24 * 7 );
define( 'WP_REDIS_DISABLE_METRICS', true );
define( 'WP_REDIS_DISABLE_BANNERS', true );
```

- **`WP_REDIS_GRACEFUL` là bắt buộc.** Bản free mặc định KHÔNG graceful: thiếu
  dòng này thì Redis chết = cả 92 site chết. Đã thử: có dòng này, Redis tắt
  hay sai mật khẩu → site vẫn HTTP 200 (chỉ chậm).
- Cùng file còn: `WP_DEBUG = true` (nên tắt — mục 8), và WordPress đang **cấm
  sửa file** (Diagnostics: *"File modifications are not allowed"*) → nút
  *Enable Object Cache* của plugin bị mờ, drop-in phải chép tay (mục 5).

### 2.4. Diagnostics (Settings → Redis → Diagnostics), 29/09/2026

```
Status: Connected            Drop-in: Valid          Errors: []
Client: PhpRedis (v6.3.0)    PHP Version: 8.3.30     Redis Version: 7.4.7
Plugin Version: 3.0.0        Multisite: Yes
Database: 2   Prefix: "tgs_prod:"   Timeout/Read Timeout: 1   MaxTTL: 604800
Global Prefix: ""   Blog Prefix: 1
Filesystem: File modifications are not allowed.
```

### 2.5. Hiệu quả đo được

| Đo | Trước | Sau |
|---|---|---|
| Trang admin (Query Monitor) | 117 query | 41 query |
| Đọc option 100 site (CLI) | 16 query (lượt đầu) | 9 query |

---

## 3. Local (XAMPP) — tương đương server

| | Local | Server |
|---|---|---|
| PHP | 8.0.30 ZTS (Apache) | 8.3.30 FPM |
| PhpRedis | 5.3.7 (`C:\xampp\php\ext\php_redis.dll`, `extension=redis` cuối `php.ini`) | 6.3.0 |
| Redis | Redis for Windows 5.0.14 ở `C:\xampp\redis`, **không mật khẩu** | 7.4.7, có mật khẩu |
| Plugin + drop-in | Redis Object Cache 3.0.0 (giống hệt bản server) | như nhau |
| Prefix | `tgs_local:` | `tgs_prod:` |
| Database | **MariaDB 10.4** | **MySQL 8.0.45** ⚠️ |

**Khác biệt duy nhất trong `wp-config.php`:** local không có dòng
`WP_REDIS_PASSWORD`, và `WP_REDIS_PREFIX = 'tgs_local:'`. Code viết ở local
chạy nguyên trên server — không cần sửa gì.

### 3.1. Bật Redis ở local (không tự chạy khi khởi động lại máy)

```bash
# Git Bash
cmd //c "start /B C:\\xampp\\redis\\redis-server.exe C:\\xampp\\redis\\redis.tgs.conf"
/c/xampp/redis/redis-cli.exe ping          # -> PONG
```

Quên bật Redis thì site local vẫn chạy (graceful) nhưng **không có cache** —
đo hiệu năng lúc đó là sai. Kiểm tra: Network Admin → Settings → Redis → *Connected*.

### 3.2. Xem / xoá cache ở local

```bash
R=/c/xampp/redis/redis-cli.exe
$R -n 2 dbsize                              # số key
$R -n 2 keys "*tgs_cache*"                  # key của tgs_cache (bản Windows không chạy --scan với -n)
$R -n 2 flushdb                             # xoá sạch cache local
```

---

## 4. Những điều helper cache PHẢI biết (rút từ Diagnostics)

### 4.1. Key có dạng `tgs_prod:<blog_id>:<group>:<key>`

`Blog Prefix: 1` → mỗi group **mặc định tách theo từng site**. Group nằm trong
danh sách *Global Groups* thì không có `<blog_id>` — dùng chung cả network.

Global Groups hiện có (do WordPress/plugin đăng ký):
`blog-details, blog-id-cache, blog-lookup, global-posts, networks, rss, sites,
site-details, site-lookup, site-options, site-transient, users, useremail,
userlogins, usermeta, user_meta, userslugs, redis-cache, blog_meta,
image_editor, network-queries, site-queries, theme_files, translation_files,
user-queries`.

**Hệ quả cho nhóm "Global" (sản phẩm, khách, NCC, nhân viên — bảng `wp_global_*`):**
dữ liệu dùng chung 92 shop nhưng nếu cache vào group chưa khai báo global thì
mỗi shop giữ **một bản riêng**. Shop A sửa sản phẩm → chỉ xoá được bản của shop A,
91 shop kia vẫn đọc bản cũ tới khi hết TTL. Bắt buộc khai báo sớm (trước khi
dùng) ở plugin load:

```php
wp_cache_add_global_groups(['tgs_global_product', 'tgs_global_customer', /* ... */]);
```

Nhóm "Chứng từ/phiếu" (bảng `wp_<n>_local_*`) thì để mặc định — tách theo site là đúng.

### 4.2. Dữ liệu không được giữ qua request

Dùng group không lưu Redis cho thứ chỉ được nhớ trong 1 request:

```php
wp_cache_add_non_persistent_groups(['tgs_runtime']);
```

**Tuyệt đối không cache persistent:** cấp số phiếu (`claim_sale_sequence`),
tồn kho lúc chốt bán, trạng thái hoá đơn Viettel. Code cấp số phiếu hiện đọc
thẳng DB bằng `SELECT` và `wp_cache_delete($option,'options')` sau mỗi `UPDATE`
(`includes/class-tgs-pos-sale-code.php`) — giữ nguyên như vậy.

### 4.3. Ghi thẳng SQL vào bảng WordPress = cache cũ

`$wpdb->query("UPDATE {$wpdb->options} ...")` không báo cho object cache.
Nếu phải ghi thẳng → `wp_cache_delete()` ngay sau đó. Lưu ý option
`autoload = yes` nằm trong key `alloptions`, xoá `wp_cache_delete($name, 'options')`
**không đủ** — phải xoá cả `alloptions`.

### 4.4. `switch_to_blog()`

Object cache đổi blog prefix theo `switch_to_blog()`. Đọc/ghi cache của shop
khác thì phải ở trong `switch_to_blog($id) ... restore_current_blog()`, hoặc
dùng global group.

### 4.5. Đo trước và sau khi tối ưu

Trên trình duyệt: thanh admin Query Monitor (số query, thời gian, Object Cache hit rate).
Trên server (.106), in 8 query chậm nhất lúc nạp WordPress:

```bash
cd /www/wwwroot/quantri.thegioisua.com && sudo -u www /www/server/php/83/bin/php -r 'define("SAVEQUERIES",true); $_SERVER["HTTP_HOST"]="quantri.thegioisua.com"; $_SERVER["REQUEST_URI"]="/"; $t0=microtime(true); require "wp-load.php"; global $wpdb; $q=$wpdb->queries ?? []; echo "TONG: ",round((microtime(true)-$t0)*1000),"ms | ",count($q)," query, ",round(array_sum(array_column($q,1))*1000),"ms\n"; usort($q,fn($a,$b)=>$b[1]<=>$a[1]); foreach(array_slice($q,0,8) as $r) echo round($r[1]*1000),"ms | ",substr(preg_replace("/\s+/"," ",$r[0]),0,160),"\n   <- ",substr($r[2],-150),"\n";'
```

---

## 5. Việc cần làm trên server khi deploy

| Khi nào | Làm gì |
|---|---|
| Đẩy code tgs_pos có cache mới | Không cần gì thêm. Nếu đổi **cấu trúc dữ liệu được cache** (thêm/bớt field) → Flush Cache (dưới) để khỏi đọc bản cũ |
| **Cập nhật plugin redis-cache** | Chép lại drop-in (vì cấm sửa file): `sudo -u www cp /www/wwwroot/quantri.thegioisua.com/wp-content/plugins/redis-cache/includes/object-cache.php /www/wwwroot/quantri.thegioisua.com/wp-content/object-cache.php` |
| Restore DB từ backup | **Bắt buộc** Flush Cache — Redis đang giữ dữ liệu mới hơn bản restore |
| Redis chết rồi sống lại | Flush Cache — lúc chết, các lệnh xoá cache không tới được Redis |
| Đổi mật khẩu Redis (aaPanel) | Sửa `WP_REDIS_PASSWORD` trong `wp-config.php`. Quên → cache **tắt âm thầm** (site chậm, không báo lỗi) |
| Gỡ redis-cache | Xoá `wp-content/object-cache.php` **TRƯỚC**, rồi mới động vào thư mục plugin |

**Flush Cache** — chỉ DB 2 của WordPress, không đụng Mail Server:

```bash
/www/server/redis/src/redis-cli -a '<requirepass>' --no-auth-warning -n 2 flushdb
```

(hoặc nút *Flush Cache* ở Settings → Redis). **Không dùng `FLUSHALL`.**

**Tắt khẩn cấp:** xoá `wp-content/object-cache.php` (site chạy tiếp, chỉ chậm),
hoặc đổi `WP_REDIS_DISABLED` thành `true`.

**Theo dõi RAM:**

```bash
/www/server/redis/src/redis-cli -a '<requirepass>' --no-auth-warning info memory | grep used_memory_human
```

---

## 6. Bẫy đã gặp (đừng lặp lại)

1. **Chép drop-in khi server chưa có Redis + phpredis** → cả network sập (28/09 chiều).
   Thứ tự đúng: Redis chạy → phpredis nạp trong PHP-FPM → config → plugin → drop-in.
2. **File `.php` lẻ trong `wp-content/plugins/`** có dòng `Plugin Name:` sẽ hiện
   thành plugin. Bản drop-in OCP để tạm ở `plugins/object-cache.php` đã bị kích
   hoạt và báo lỗi mỗi request; với `WP_DEBUG = true` nó **ném exception làm sập
   trang**. Không để file drop-in lẻ trong thư mục plugins.
3. **Bản redis-cache 2.5.3 từng bị sửa tay** (`class-plugin.php`) để giả "Drop-in
   Valid". Chỉ dùng bản tải từ wordpress.org.
4. **Object Cache Pro với `strict => true`** → Redis chết là HTTP 500 toàn site.

---

## 7. MariaDB → MySQL 8: DDL trong request

29/09/2026: sau khi chuyển DB sang MySQL 8, mỗi lượt tải trang chậm thêm 4,4s do
`TGS_Global_Customer_History::ensure_profile_columns()` chạy
`ALTER TABLE ... MODIFY COLUMN ... AFTER` ở **mọi request** — MariaDB xử lý nhanh
nên không ai thấy, MySQL 8 dựng lại cả bảng. Đã sửa (tgs_shop_management
`145d49d`, chuyển sang migration).

Quy tắc: **không chạy `ALTER`/`CREATE`/`SHOW COLUMNS` trong request thường**.
Schema thuộc migration có version (`tgs_shop_management/docs/huong-dan-thay-doi-database.md`).
Local chạy MariaDB nên lỗi kiểu này **không lộ ở local** — đo trên server bằng
lệnh mục 4.5 sau mỗi lần deploy thay đổi DB.

---

## 8. Việc còn tồn

- [ ] Bật **OPcache** cho PHP 8.3 trên .106 (giảm CPU; không đụng dữ liệu).
- [ ] Tắt `WP_DEBUG` trên server (hiện `true`, ghi `debug.log` rất nhiều). Kiểm tra
      `https://quantri.thegioisua.com/wp-content/debug.log` có bị tải công khai không.
- [ ] `tgs_shop_management`: migration `2026_09_29_000100` đã thêm nhưng
      `DB_VERSION` chưa bump (vẫn `1.1.55`) → chưa chạy trên site cũ. Bump khi gỡ
      nốt phần tự vá cột trong tgs_pos; làm giờ vắng (bump = 92 site chạy `create_tables()`).
- [ ] Đổi mật khẩu Redis (đã lộ trong chat khi cài) → nhớ sửa `WP_REDIS_PASSWORD`.
- [ ] Máy DB .129: bật Auto Backup Database; khoá cổng 3306 chỉ cho IP .106.
