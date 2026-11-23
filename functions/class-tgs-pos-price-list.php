<?php
/**
 * TGS_POS_Price_List — NGUỒN GIÁ DUY NHẤT của POS
 *
 * Từ 13/08/2026 giá bán KHÔNG còn lấy từ bảng sản phẩm global
 * (global_product_price / global_product_price_after_tax nữa).
 *
 * Luồng mới:
 *   website (blog_id)
 *      → wp_global_htsoft_price_list_blog   (mỗi website áp đúng 1 bảng giá)
 *      → price_list_id
 *      → wp_global_htsoft_stock_convert     (cấu hình ĐVT + giá của bảng giá đó)
 *      → dòng is_default_unit = 1           (ĐVT bán chính — POS ưu tiên đưa ra)
 *
 * Nguyên tắc bắt buộc:
 *   - Không có cấu hình trong bảng giá ⇒ GIÁ = 0 (để trống), tuyệt đối không
 *     rơi về giá ở bảng sản phẩm global.
 *   - Mọi nơi hiển thị / thêm giỏ / đổi ĐVT đều đi qua lớp này.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Price_List')) {

    class TGS_POS_Price_List
    {
        /** Cache price_list_id theo blog trong 1 request */
        private static $list_id_cache = [];

        /**
         * Phiên bản LUẬT GIÁ — nằm trong key cache gói giá. Sửa resolve_unit_prices() /
         * build_pricing() / configs_for_skus() thì TĂNG số này: deploy xong là gói giá
         * tính theo luật cũ trong Redis bị bỏ qua ngay, không phải chờ hết TTL.
         *   2 — 29/09/2026: hàng chính không bao giờ lấy giá chi nhánh; hàng thường
         *       quy đổi theo tỉ lệ từ giá chi nhánh trước khi về công ty.
         */
        const PRICING_RULES_VERSION = 2;

        /** Cache pricing theo "listId:sku" trong 1 request */
        private static $pricing_cache = [];

        public static function convert_table()
        {
            global $wpdb;
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('price');
        }

        public static function price_list_table()
        {
            global $wpdb;
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('price_list');
        }

        public static function price_list_blog_table()
        {
            global $wpdb;
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('price_list_blog');
        }

        /**
         * Bảng có tồn tại không.
         *
         * Hàm này nằm trên đường đi của mọi lần tra giá (một lần POS hỏi khuyến
         * mãi từng bắn hơn 250 câu SHOW TABLES giống hệt nhau). Nay đọc qua tầng
         * cache metadata (nhớ trong request + liên request) — 0 câu SHOW khi nóng.
         */
        private static function table_exists($table)
        {
            return TGS_POS_Cache::table_exists((string) $table);
        }

        /**
         * Bảng quy đổi đã có cột price_list_id chưa (shop chưa chạy migration).
         */
        public static function has_price_list_column()
        {
            static $has = null;
            if ($has !== null) {
                return $has;
            }

            $has = TGS_POS_Cache::column_exists(self::convert_table(), 'price_list_id');
            return $has;
        }

        /**
         * ID bảng giá website hiện tại đang áp dụng.
         *
         * @param int|null $blog_id
         * @return int 0 = hệ thống chưa có bảng giá nào
         */
        public static function current_id($blog_id = null)
        {
            $blog_id = (int) ($blog_id ?: get_current_blog_id());

            if (isset(self::$list_id_cache[$blog_id])) {
                return self::$list_id_cache[$blog_id];
            }

            // Cache nhóm global.price — làm mới khi bảng giá / gán bảng giá cho shop đổi
            // (tgs_htsoft_stock_converter khai qua filter tgs_cache_ajax_writes).
            self::$list_id_cache[$blog_id] = (int) TGS_POS_Cache::remember(
                'global.price',
                'list_id:b' . $blog_id,
                function () use ($blog_id) {
                    return self::resolve_list_id($blog_id);
                }
            );

            return self::$list_id_cache[$blog_id];
        }

        /** Tra bảng giá của shop từ DB (không cache) — dùng trong current_id(). */
        private static function resolve_list_id($blog_id)
        {
            // Site có plugin cấu hình bảng giá (hub) → dùng luôn API gốc
            if (class_exists('TGS_HTSoft_Stock_Converter')
                && method_exists('TGS_HTSoft_Stock_Converter', 'get_price_list_id_for_blog')) {
                return (int) TGS_HTSoft_Stock_Converter::get_price_list_id_for_blog($blog_id);
            }

            global $wpdb;

            $list_table = self::price_list_table();
            $blog_table = self::price_list_blog_table();

            if (!self::table_exists($list_table)) {
                return 0;
            }

            $id = 0;
            if (self::table_exists($blog_table)) {
                $id = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT b.global_htsoft_price_list_id
                     FROM {$blog_table} b
                     INNER JOIN {$list_table} l
                         ON l.global_htsoft_price_list_id = b.global_htsoft_price_list_id
                        AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                     WHERE b.blog_id = %d
                       AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
                     LIMIT 1",
                    $blog_id
                ));
            }

            // Chưa gán riêng → bảng giá mặc định
            if (!$id) {
                $id = (int) $wpdb->get_var(
                    "SELECT global_htsoft_price_list_id FROM {$list_table}
                     WHERE is_default = 1 AND (is_deleted = 0 OR is_deleted IS NULL)
                     ORDER BY global_htsoft_price_list_id ASC LIMIT 1"
                );
            }

            return $id;
        }

        /**
         * Tên bảng giá đang áp (hiển thị cho thu ngân biết đang bán theo bảng nào).
         */
        public static function current_name($blog_id = null)
        {
            $id = self::current_id($blog_id);
            if (!$id) {
                return '';
            }

            return (string) TGS_POS_Cache::remember('global.price', 'list_name:' . $id, function () use ($id) {
                global $wpdb;

                $table = self::price_list_table();
                if (!self::table_exists($table)) {
                    return '';
                }

                return (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT price_list_name FROM {$table} WHERE global_htsoft_price_list_id = %d",
                    $id
                ));
            });
        }

        /**
         * Mệnh đề WHERE giới hạn theo bảng giá đang áp.
         * Shop chưa chạy migration (chưa có cột) → trả chuỗi rỗng để không vỡ query.
         *
         * @param string $alias Alias bảng quy đổi trong câu SQL ('' = không alias)
         */
        public static function where_clause($alias = '', $blog_id = null)
        {
            if (!self::has_price_list_column()) {
                return '';
            }

            $prefix = $alias !== '' ? $alias . '.' : '';
            return ' AND ' . $prefix . 'price_list_id = ' . (int) self::current_id($blog_id) . ' ';
        }

        /**
         * Toàn bộ cấu hình ĐVT của danh sách SKU trong bảng giá đang áp.
         *
         * @return array [sku => [ ['unit','ratio','unit_price','is_default_unit','unit_weight_kg'], … ]]
         */
        public static function configs_for_skus(array $skus, $blog_id = null)
        {
            global $wpdb;

            $skus = self::clean_skus($skus);
            if (empty($skus)) {
                return [];
            }

            $table = self::convert_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $list_id = self::current_id($blog_id);
            if (self::has_price_list_column() && !$list_id) {
                // Có hệ thống bảng giá nhưng website chưa áp bảng nào ⇒ không có giá
                return [];
            }

            $has_default_col = self::has_default_unit_column();
            $default_select  = $has_default_col ? 'is_default_unit' : '0 AS is_default_unit';

            // ── ĐVT lấy từ BẢNG GỐC (unit_base), giá tra theo TỪNG ĐVT ─────────
            // HTsoft: danh sách ĐVT của mã = cấu trúc (MATHANGUNITGRID), KHÔNG phụ
            // thuộc có giá hay không. Giá tra riêng theo (mã, ĐVT) theo luật hàng
            // chính / hàng thường ở resolve_unit_prices(). Nhờ vậy mã như túi (chưa
            // khai giá) vẫn hiện đủ ĐVT giống HTsoft; và fallback đúng THEO TỪNG ĐVT
            // (không phải cả mã). Chỉ áp khi có Bảng gốc đã đồng bộ.
            $structure = self::structure_for_skus($skus);
            if (!empty($structure)) {
                $shop_prices = self::price_map_for_list($skus, (int) $list_id);
                $company_id  = self::has_price_list_column() ? self::company_default_id() : 0;
                // Shop đang áp CHÍNH bảng giá công ty → giá công ty = giá của shop (không
                // nạp lại). Phải có, vì hàng chính chỉ được lấy giá công ty.
                if (!$company_id) {
                    $comp_prices = [];
                } elseif ($company_id === (int) $list_id) {
                    $comp_prices = $shop_prices;
                } else {
                    $comp_prices = self::price_map_for_list($skus, (int) $company_id);
                }

                // Cờ "Hàng chính" (global_product_is_main) quyết định bảng giá — luật ở
                // resolve_unit_prices(). Chưa có bảng giá công ty thì không có gì để ưu
                // tiên → mọi mã chạy như hàng thường.
                $main_set = $company_id ? self::main_skus($skus) : [];

                $out = [];
                foreach ($skus as $sku) {
                    if (empty($structure[$sku])) {
                        continue; // không có cấu trúc → xử ở đường cũ bên dưới
                    }

                    $prices = self::resolve_unit_prices(
                        isset($main_set[$sku]),
                        $structure[$sku],
                        $shop_prices[$sku] ?? [],
                        $comp_prices[$sku] ?? []
                    );

                    foreach ($structure[$sku] as $cfg) {
                        $unit  = $cfg['unit'];
                        $shop  = $shop_prices[$sku][$unit] ?? null;
                        $comp  = $comp_prices[$sku][$unit] ?? null;
                        $price = $prices[$unit] ?? null;

                        $weight = $cfg['unit_weight_kg'];
                        if ($weight === null && $shop) { $weight = $shop['unit_weight_kg']; }
                        if ($weight === null && $comp) { $weight = $comp['unit_weight_kg']; }

                        $out[$sku][] = [
                            'unit'            => $unit,
                            'ratio'           => $cfg['ratio'],
                            'unit_price'      => $price,
                            'unit_weight_kg'  => $weight,
                            'is_default_unit' => $cfg['is_default_unit'],
                        ];
                    }
                }

                // Mã nào KHÔNG có trong Bảng gốc → dùng đường cũ (tương thích).
                $no_struct = [];
                foreach ($skus as $sku) {
                    if (empty($out[$sku])) { $no_struct[] = $sku; }
                }
                if (!empty($no_struct)) {
                    $legacy = self::legacy_configs_for_skus($no_struct, $list_id, $default_select);
                    foreach ($legacy as $sku => $cfgs) { $out[$sku] = $cfgs; }
                }

                return $out;
            }

            // ── Đường CŨ (chưa có Bảng gốc / chưa đồng bộ HTsoft) ─────────────
            return self::legacy_configs_for_skus($skus, $list_id, $default_select);
        }

        /**
         * LUẬT GIÁ THEO ĐVT — hàm thuần (không đọc DB), một chỗ duy nhất quyết định giá.
         *
         * HÀNG CHÍNH (global_product_is_main = 1) — CHỈ bảng giá CÔNG TY, tuyệt đối
         * KHÔNG lấy giá chi nhánh:
         *   1. giá công ty đúng ĐVT
         *   2. quy đổi từ giá công ty: lấy ĐVT công ty đã khai giá có tỉ lệ LỚN nhất
         *      (ĐVT đang bán), chia tỉ lệ ra giá 1 ĐVT nhỏ nhất, nhân tỉ lệ ĐVT cần.
         *      VD công ty chỉ khai Lốc_4 = 32.000 → Hộp (tỉ lệ 1) = 8.000.
         *   3. công ty không có giá nào cho mã → không có giá (0), KHÔNG về chi nhánh.
         *
         * HÀNG THƯỜNG — ưu tiên CHI NHÁNH, cả giá quy đổi:
         *   1. giá chi nhánh đúng ĐVT
         *   2. quy đổi từ giá chi nhánh (như trên, theo bảng chi nhánh)
         *   3. giá công ty đúng ĐVT
         *   4. quy đổi từ giá công ty
         *
         * "Có giá" = khai > 0. ĐVT khai 0 và không suy được từ đâu → giữ 0 (theo thứ tự
         * ưu tiên nguồn); không khai gì → null.
         *
         * @param bool  $is_main   mã là hàng chính
         * @param array $structure [ ['unit' => 'Hộp', 'ratio' => 1], … ] — ĐVT của mã (Bảng gốc)
         * @param array $shop      [unit => ['unit_price' => ?float], …] — bảng giá chi nhánh
         * @param array $comp      [unit => ['unit_price' => ?float], …] — bảng giá công ty
         * @return array<string,?float> unit => giá
         */
        public static function resolve_unit_prices($is_main, array $structure, array $shop, array $comp)
        {
            $sources = $is_main ? [$comp] : [$shop, $comp];

            // Giá 1 ĐVT nhỏ nhất của từng nguồn, suy từ ĐVT có tỉ lệ lớn nhất đã khai > 0.
            $bases = [];
            foreach ($sources as $i => $src) {
                $bases[$i] = null;
                $best      = 0.0;
                foreach ($structure as $cfg) {
                    $r = (float) $cfg['ratio'];
                    $p = $src[$cfg['unit']]['unit_price'] ?? null;
                    if ($p !== null && $p > 0 && $r > 0 && $r >= $best) {
                        $bases[$i] = $p / $r;
                        $best      = $r;
                    }
                }
            }

            $out = [];
            foreach ($structure as $cfg) {
                $unit  = $cfg['unit'];
                $ratio = (float) $cfg['ratio'];
                $price = null;

                foreach ($sources as $i => $src) {
                    $exact = $src[$unit]['unit_price'] ?? null;
                    if ($exact !== null && $exact > 0) {
                        $price = (float) $exact;
                        break;
                    }
                    if ($bases[$i] !== null && $ratio > 0) {
                        $price = round($bases[$i] * $ratio, 4);
                        break;
                    }
                }

                // Không suy được: ĐVT có khai 0 ở nguồn ưu tiên → giữ 0.
                if ($price === null) {
                    foreach ($sources as $src) {
                        if (isset($src[$unit]) && ($src[$unit]['unit_price'] ?? null) !== null) {
                            $price = (float) $src[$unit]['unit_price'];
                            break;
                        }
                    }
                }

                $out[$unit] = $price;
            }

            return $out;
        }

        /**
         * Đường CŨ: ĐVT + giá lấy thẳng từ bảng giá (stock_convert), fallback cả-mã
         * về bảng giá công ty. Dùng khi chưa có Bảng gốc (unit_base) đồng bộ.
         */
        private static function legacy_configs_for_skus(array $skus, $list_id, $default_select)
        {
            $company_id = self::has_price_list_column() ? self::company_default_id() : 0;

            // Cờ "Hàng chính" đảo thứ tự ưu tiên bảng giá (xem configs_for_skus).
            // Cột chưa migrate / không có bảng giá công ty -> mọi mã chạy như cũ.
            $main_set  = ($company_id && $company_id !== (int) $list_id) ? self::main_skus($skus) : [];
            $main_list = [];
            $norm_list = [];
            foreach ($skus as $sku) {
                if (isset($main_set[$sku])) { $main_list[] = $sku; }
                else { $norm_list[] = $sku; }
            }

            $out = [];

            // Thường: chi nhánh trước, fallback công ty (hành vi cũ, giữ nguyên).
            if (!empty($norm_list)) {
                $o = self::fetch_configs_for_list($norm_list, $list_id, $default_select);
                if ($company_id && $company_id !== (int) $list_id) {
                    $missing = [];
                    foreach ($norm_list as $sku) {
                        if (empty($o[$sku])) { $missing[] = $sku; }
                    }
                    if (!empty($missing)) {
                        $fb = self::fetch_configs_for_list($missing, $company_id, $default_select);
                        foreach ($fb as $sku => $cfgs) {
                            if (!empty($cfgs)) { $o[$sku] = $cfgs; }
                        }
                    }
                }
                foreach ($o as $sku => $cfgs) { $out[$sku] = $cfgs; }
            }

            // Hàng chính: CHỈ bảng giá công ty — công ty không khai thì không có giá,
            // tuyệt đối không lấy giá chi nhánh (luật ở resolve_unit_prices()).
            // ĐVT công ty chưa khai giá được suy từ ĐVT khác trong build_pricing().
            if (!empty($main_list)) {
                $o = self::fetch_configs_for_list($main_list, $company_id, $default_select);
                foreach ($o as $sku => $cfgs) { $out[$sku] = $cfgs; }
            }

            return $out;
        }

        public static function unit_base_table()
        {
            global $wpdb;
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('unit');
        }

        /**
         * Cấu trúc ĐVT của các SKU từ BẢNG GỐC (unit_base) — global, không theo bảng giá.
         *
         * @return array [sku => [ ['unit','ratio','is_default_unit','unit_weight_kg'], … ]]
         */
        public static function structure_for_skus(array $skus)
        {
            global $wpdb;

            $skus  = self::clean_skus($skus);
            $table = self::unit_base_table();
            if (empty($skus) || !self::table_exists($table)) {
                return [];
            }

            $out = [];
            foreach (array_chunk($skus, 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '%s'));
                $sql = "SELECT global_product_sku, convert_unit, convert_to_htsoft, is_default_unit, unit_weight_kg
                        FROM {$table}
                        WHERE global_product_sku IN ({$ph})
                          AND (is_deleted = 0 OR is_deleted IS NULL)
                        ORDER BY convert_to_htsoft ASC, global_htsoft_unit_base_id ASC";
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_results($wpdb->prepare($sql, ...$chunk), ARRAY_A) ?: [];
                foreach ($rows as $row) {
                    $sku = (string) ($row['global_product_sku'] ?? '');
                    if ($sku === '') { continue; }
                    $out[$sku][] = [
                        'unit'            => (string) ($row['convert_unit'] ?? ''),
                        'ratio'           => (float) ($row['convert_to_htsoft'] ?? 1),
                        'is_default_unit' => ((int) ($row['is_default_unit'] ?? 0) === 1) ? 1 : 0,
                        'unit_weight_kg'  => ($row['unit_weight_kg'] === null || $row['unit_weight_kg'] === '')
                                                ? null : (float) $row['unit_weight_kg'],
                    ];
                }
            }

            return $out;
        }

        /** Cache ĐVT nhỏ nhất theo SKU trong 1 request */
        private static $base_unit_cache = [];

        /**
         * ĐƠN VỊ NHỎ NHẤT (ĐVT tỉ lệ 1) của từng SKU — lấy từ BẢNG GỐC
         * (wp_global_htsoft_unit_base, mã BASE: "Khai báo tỉ lệ quy đổi", lưu ở
         * BTsoft, đồng bộ từ HTsoft). ĐÂY LÀ NGUỒN CHUẨN cho mọi báo cáo có cột
         * "ĐVT (nhỏ nhất)" / "ĐVCB" — số lượng trong sổ kho (quantity) luôn theo
         * đơn vị này.
         *
         * KHÔNG dùng global_product_unit (bảng sản phẩm global khai không chuẩn,
         * vd ghi "Vỉ_4" trong khi nhỏ nhất là "Hộp"). Giỏ hàng POS cũng đã lấy
         * dòng tỉ lệ 1 của Bảng gốc (structure_for_skus) làm đơn vị gốc.
         *
         * Nhiều dòng tỉ lệ 1 cho cùng mã (khai ẩu, vd "Gói" + "Lốc_3"): ưu tiên
         * dòng TRÙNG tên với global_product_unit, không có thì dòng khai SỚM NHẤT
         * — cùng luật với TGS_BCTK_Report::base_unit() để hai nơi ra một kết quả.
         *
         * Mã chưa có trong Bảng gốc → KHÔNG có key; chỗ gọi tự lùi về nguồn cũ.
         *
         * @return array [sku => 'Lon']
         */
        public static function base_units_for_skus(array $skus)
        {
            $skus = self::clean_skus($skus);
            if (empty($skus) || !self::table_exists(self::unit_base_table())) {
                return [];
            }

            $missing = array_values(array_filter($skus, static function ($sku) {
                return !array_key_exists($sku, self::$base_unit_cache);
            }));

            if (!empty($missing)) {
                /*
                 * Cache liên request nhóm `global.pricing` (Bảng gốc + ĐVT global của
                 * sản phẩm — làm mới khi một trong hai đổi). Mã chưa có trong Bảng gốc
                 * (null) chỉ nhớ 5 phút (ttl_empty); khai Bảng gốc → hook làm mới ngay.
                 */
                $key_of = [];
                foreach ($missing as $sku) {
                    $key_of['bu:' . $sku] = $sku;
                }
                $loaded = TGS_POS_Cache::remember_many(
                    'global.pricing',
                    array_keys($key_of),
                    function (array $keys) use ($key_of) {
                        $skus = [];
                        foreach ($keys as $k) {
                            $skus[] = $key_of[$k];
                        }
                        $picks = self::compute_base_units($skus);
                        $out   = [];
                        foreach ($keys as $k) {
                            $out[$k] = $picks[$key_of[$k]] ?? null;
                        }
                        return $out;
                    }
                );
                if (!is_array($loaded)) {
                    $picks  = self::compute_base_units($missing);
                    $loaded = [];
                    foreach ($key_of as $k => $sku) {
                        $loaded[$k] = $picks[$sku] ?? null;
                    }
                }
                foreach ($key_of as $k => $sku) {
                    self::$base_unit_cache[$sku] = $loaded[$k] ?? null; // null = chưa có trong Bảng gốc
                }
            }

            $out = [];
            foreach ($skus as $sku) {
                if (isset(self::$base_unit_cache[$sku]) && self::$base_unit_cache[$sku] !== '') {
                    $out[$sku] = self::$base_unit_cache[$sku];
                }
            }
            return $out;
        }

        /**
         * Tính ĐVT nhỏ nhất từ DB (không cache) — luật chọn xem base_units_for_skus().
         *
         * @return array<string,string|null> sku => ĐVT, null = chưa có trong Bảng gốc
         */
        private static function compute_base_units(array $skus)
        {
            global $wpdb;

            $table = self::unit_base_table();
            $picks = [];
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ) — giữ khung ba dòng, hai nhánh cùng bảng
            $product_table = defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')
                ? tgs_catalog_table('product')
                : tgs_catalog_table('product');
            $has_products = self::table_exists($product_table);

            foreach (array_chunk($skus, 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '%s'));
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT global_product_sku AS sku, convert_unit AS unit
                       FROM {$table}
                      WHERE global_product_sku IN ({$ph})
                        AND ABS(convert_to_htsoft - 1) < 0.0005
                        AND convert_unit <> ''
                        AND (is_deleted = 0 OR is_deleted IS NULL)
                      ORDER BY global_htsoft_unit_base_id ASC",
                    ...$chunk
                ), ARRAY_A) ?: [];

                $candidates = [];
                foreach ($rows as $row) {
                    $candidates[(string) $row['sku']][] = trim((string) $row['unit']);
                }

                // Chỉ hỏi ĐVT global cho mã có >1 dòng tỉ lệ 1 (để phân xử)
                $global_units = [];
                $ambiguous = array_keys(array_filter($candidates, static function ($list) {
                    return count($list) > 1;
                }));
                if ($ambiguous && $has_products) {
                    $ph2 = implode(',', array_fill(0, count($ambiguous), '%s'));
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    foreach ((array) $wpdb->get_results($wpdb->prepare(
                        "SELECT global_product_sku AS sku, global_product_unit AS unit
                           FROM {$product_table} WHERE global_product_sku IN ({$ph2})",
                        ...$ambiguous
                    ), ARRAY_A) as $g) {
                        $global_units[(string) $g['sku']] = trim((string) $g['unit']);
                    }
                }

                foreach ($chunk as $sku) {
                    $list = $candidates[$sku] ?? [];
                    $pick = null;
                    if ($list) {
                        $pick = $list[0];
                        $g = $global_units[$sku] ?? '';
                        if ($g !== '') {
                            foreach ($list as $u) {
                                if (mb_strtolower($u) === mb_strtolower($g)) {
                                    $pick = $u;
                                    break;
                                }
                            }
                        }
                    }
                    $picks[$sku] = $pick; // null = chưa có trong Bảng gốc
                }
            }

            return $picks;
        }

        /** ĐVT nhỏ nhất của 1 SKU theo Bảng gốc; $fallback nếu mã chưa khai. */
        public static function base_unit_for_sku($sku, $fallback = '')
        {
            $map = self::base_units_for_skus([(string) $sku]);
            return $map[trim((string) $sku)] ?? (string) $fallback;
        }

        /**
         * Bản đồ giá theo (SKU, ĐVT) của MỘT bảng giá: [sku][unit] => ['unit_price','unit_weight_kg'].
         */
        private static function price_map_for_list(array $skus, $list_id)
        {
            global $wpdb;

            $skus  = self::clean_skus($skus);
            $table = self::convert_table();
            if (empty($skus) || !self::table_exists($table)) {
                return [];
            }

            $where_list = '';
            if (self::has_price_list_column()) {
                $where_list = ' AND price_list_id = ' . (int) $list_id . ' ';
            }

            $map = [];
            foreach (array_chunk($skus, 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '%s'));
                $sql = "SELECT global_product_sku, convert_unit, unit_price, unit_weight_kg
                        FROM {$table}
                        WHERE global_product_sku IN ({$ph})
                          AND (is_deleted = 0 OR is_deleted IS NULL)
                          {$where_list}";
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_results($wpdb->prepare($sql, ...$chunk), ARRAY_A) ?: [];
                foreach ($rows as $row) {
                    $sku  = (string) ($row['global_product_sku'] ?? '');
                    $unit = (string) ($row['convert_unit'] ?? '');
                    if ($sku === '' || $unit === '') { continue; }
                    $map[$sku][$unit] = [
                        'unit_price'     => ($row['unit_price'] === null || $row['unit_price'] === '')
                                                ? null : (float) $row['unit_price'],
                        'unit_weight_kg' => ($row['unit_weight_kg'] === null || $row['unit_weight_kg'] === '')
                                                ? null : (float) $row['unit_weight_kg'],
                    ];
                }
            }

            return $map;
        }

        /**
         * Đọc cấu hình ĐVT + giá của MỘT bảng giá cụ thể cho danh sách SKU.
         * Tách riêng để dùng lại cho fallback bảng giá công ty.
         *
         * @return array [sku => [ ['unit','ratio','unit_price','unit_weight_kg','is_default_unit'], … ]]
         */
        private static function fetch_configs_for_list(array $skus, $list_id, $default_select)
        {
            global $wpdb;

            $skus = self::clean_skus($skus);
            if (empty($skus)) {
                return [];
            }

            $table = self::convert_table();
            if (!self::table_exists($table)) {
                return [];
            }

            // Lọc theo đúng bảng giá (khi hệ thống đa bảng giá).
            $where_list = '';
            if (self::has_price_list_column()) {
                $where_list = ' AND price_list_id = ' . (int) $list_id . ' ';
            }

            $out = [];
            foreach (array_chunk($skus, 500) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '%s'));

                $sql = "SELECT global_product_sku, convert_unit, convert_to_htsoft,
                               unit_price, unit_weight_kg, {$default_select}
                        FROM {$table}
                        WHERE global_product_sku IN ({$placeholders})
                          AND (is_deleted = 0 OR is_deleted IS NULL)
                          {$where_list}
                        ORDER BY convert_to_htsoft ASC, global_htsoft_stock_convert_id ASC";

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_results($wpdb->prepare($sql, ...$chunk), ARRAY_A) ?: [];

                foreach ($rows as $row) {
                    $sku = (string) ($row['global_product_sku'] ?? '');
                    if ($sku === '') {
                        continue;
                    }
                    $out[$sku][] = [
                        'unit'            => (string) ($row['convert_unit'] ?? ''),
                        'ratio'           => (float) ($row['convert_to_htsoft'] ?? 1),
                        'unit_price'      => ($row['unit_price'] === null || $row['unit_price'] === '')
                                                ? null : (float) $row['unit_price'],
                        'unit_weight_kg'  => ($row['unit_weight_kg'] === null || $row['unit_weight_kg'] === '')
                                                ? null : (float) $row['unit_weight_kg'],
                        'is_default_unit' => ((int) ($row['is_default_unit'] ?? 0) === 1) ? 1 : 0,
                    ];
                }
            }

            return $out;
        }

        private static function has_default_unit_column()
        {
            static $has = null;
            if ($has !== null) {
                return $has;
            }

            $has = TGS_POS_Cache::column_exists(self::convert_table(), 'is_default_unit');
            return $has;
        }

        /** Bảng price_list đã có cột is_company_default chưa (shop chưa migrate) */
        private static function has_company_default_column()
        {
            static $has = null;
            if ($has !== null) {
                return $has;
            }

            $has = TGS_POS_Cache::column_exists(self::price_list_table(), 'is_company_default');
            return $has;
        }

        /**
         * ID bảng giá công ty mặc định (nguồn FALLBACK — is_company_default = 1).
         * 0 = không có / shop chưa migrate.
         */
        public static function company_default_id()
        {
            static $id = null;
            if ($id !== null) {
                return $id;
            }

            if (!self::has_company_default_column()) {
                $id = 0;
                return $id;
            }

            $id = (int) TGS_POS_Cache::remember('global.price', 'company_default', function () {
                global $wpdb;
                $table = self::price_list_table();

                return (int) $wpdb->get_var(
                    "SELECT global_htsoft_price_list_id FROM {$table}
                     WHERE is_company_default = 1 AND (is_deleted = 0 OR is_deleted IS NULL)
                     ORDER BY global_htsoft_price_list_id ASC LIMIT 1"
                );
            });
            return $id;
        }

        /**
         * Gói giá đầy đủ cho từng SKU — dùng cho tìm kiếm, preload, thêm giỏ.
         *
         * Trả về mỗi SKU:
         *   price            giá 1 ĐVT NHỎ NHẤT (0 nếu bảng giá không khai)
         *   sale_unit        ĐVT bán chính (is_default_unit = 1)
         *   sale_unit_price  giá của ĐVT bán chính
         *   sale_unit_ratio  tỷ lệ quy đổi của ĐVT bán chính
         *   base_unit        tên ĐVT nhỏ nhất (ratio = 1)
         *   configs          toàn bộ cấu hình (cho việc đổi ĐVT trong giỏ)
         *
         * @return array [sku => [...]]
         */
        public static function pricing_for_skus(array $skus, $blog_id = null)
        {
            $skus = self::clean_skus($skus);
            if (empty($skus)) {
                return [];
            }

            $list_id = self::current_id($blog_id);
            $missing = [];
            $result  = [];

            foreach ($skus as $sku) {
                $key = $list_id . ':' . $sku;
                if (isset(self::$pricing_cache[$key])) {
                    $result[$sku] = self::$pricing_cache[$key];
                } else {
                    $missing[] = $sku;
                }
            }

            if (!empty($missing)) {
                /*
                 * Cache liên request nhóm `global.pricing`, key theo (bảng giá, SKU) —
                 * shop nào dùng chung bảng giá thì dùng chung cache. Làm mới khi giá/ĐVT
                 * đổi (global.price) hoặc sản phẩm đổi cờ hàng chính (global.product).
                 * Mã KHÔNG có cấu hình giá chỉ nhớ ttl_empty (5 phút) của nhóm: mã
                 * chưa khai giá không bị tra lại liên tục, còn nếu "rỗng" là do lỗi đọc
                 * tạm thời thì cũng tự đúng lại sau tối đa 5 phút. Khai giá mới →
                 * hook làm mới ngay, không phải chờ.
                 */
                $key_of = [];
                foreach ($missing as $sku) {
                    $key_of['p' . self::PRICING_RULES_VERSION . ':' . $list_id . ':' . $sku] = $sku;
                }

                $loaded = TGS_POS_Cache::remember_many(
                    'global.pricing',
                    array_keys($key_of),
                    function (array $keys) use ($key_of, $blog_id) {
                        $skus = [];
                        foreach ($keys as $k) {
                            $skus[] = $key_of[$k];
                        }
                        $configs = self::configs_for_skus($skus, $blog_id);

                        $out = [];
                        foreach ($keys as $k) {
                            if (!empty($configs[$key_of[$k]])) {
                                $out[$k] = self::build_pricing($configs[$key_of[$k]]);
                            }
                        }
                        return $out;
                    }
                );

                if (!is_array($loaded)) {
                    // Tầng cache lỗi → tính thẳng, không bao giờ trả giá 0 vì cache.
                    $configs = self::configs_for_skus($missing, $blog_id);
                    $loaded  = [];
                    foreach ($key_of as $k => $sku) {
                        $loaded[$k] = self::build_pricing($configs[$sku] ?? []);
                    }
                }

                foreach ($key_of as $k => $sku) {
                    $pricing = is_array($loaded) && is_array($loaded[$k] ?? null)
                        ? $loaded[$k]
                        : self::build_pricing([]);
                    $result[$sku] = $pricing;
                    self::$pricing_cache[$list_id . ':' . $sku] = $pricing;
                }
            }

            return $result;
        }

        /** Gói giá của 1 SKU */
        public static function pricing_for_sku($sku, $blog_id = null)
        {
            $map = self::pricing_for_skus([$sku], $blog_id);
            return $map[(string) $sku] ?? self::build_pricing([]);
        }

        /**
         * Dựng gói giá từ danh sách cấu hình của 1 SKU.
         * KHÔNG có cấu hình ⇒ mọi giá = 0 (không mượn giá bảng global).
         */
        private static function build_pricing(array $configs)
        {
            $empty = [
                'price'           => 0.0,
                'sale_unit'       => null,
                'sale_unit_price' => null,
                'sale_unit_ratio' => null,
                'base_unit'       => null,
                'has_price'       => false,
                'configs'         => [],
            ];

            if (empty($configs)) {
                return $empty;
            }

            // ĐVT bán chính do người quản trị đánh dấu
            $default_cfg = null;
            $base_cfg    = null;

            foreach ($configs as $cfg) {
                if ($default_cfg === null && (int) $cfg['is_default_unit'] === 1) {
                    $default_cfg = $cfg;
                }
                if ($base_cfg === null && abs((float) $cfg['ratio'] - 1.0) < 0.0005) {
                    $base_cfg = $cfg;
                }
            }

            // Chưa đánh dấu ĐVT chính → dùng ĐVT nhỏ nhất, rồi tới dòng đầu tiên
            if ($default_cfg === null) {
                $default_cfg = $base_cfg ?: $configs[0];
            }

            // Giá 1 ĐVT nhỏ nhất: ưu tiên dòng ratio = 1 có giá, nếu không thì suy ngược
            $base_price = 0.0;
            if ($base_cfg !== null && $base_cfg['unit_price'] !== null && $base_cfg['unit_price'] > 0) {
                $base_price = (float) $base_cfg['unit_price'];
            } else {
                foreach ($configs as $cfg) {
                    $ratio = (float) $cfg['ratio'];
                    if ($cfg['unit_price'] !== null && $cfg['unit_price'] > 0 && $ratio > 0) {
                        $base_price = round((float) $cfg['unit_price'] / $ratio, 4);
                        break;
                    }
                }
            }

            $sale_price = ($default_cfg['unit_price'] !== null && $default_cfg['unit_price'] > 0)
                ? (float) $default_cfg['unit_price']
                : null;

            // ĐVT chính chưa có giá nhưng suy được từ giá đơn vị nhỏ nhất
            if ($sale_price === null && $base_price > 0) {
                $ratio = (float) $default_cfg['ratio'];
                if ($ratio > 0) {
                    $sale_price = round($base_price * $ratio, 4);
                }
            }

            return [
                'price'           => $base_price,
                'sale_unit'       => (string) $default_cfg['unit'],
                'sale_unit_price' => $sale_price,
                'sale_unit_ratio' => (float) $default_cfg['ratio'],
                'base_unit'       => $base_cfg ? (string) $base_cfg['unit'] : null,
                'has_price'       => ($base_price > 0 || ($sale_price !== null && $sale_price > 0)),
                'configs'         => $configs,
            ];
        }

        /**
         * Tập SKU "Hàng chính" (global_product_is_main = 1) — kéo từ HTsoft
         * (MATHANG.MAINITEM). Quyết định lấy bảng giá công ty thay vì chi nhánh.
         *
         * Bảng sản phẩm là bảng NETWORK (base_prefix), is_main theo từng mã.
         * Cột chưa migrate (shop cũ) hoặc bảng chưa có -> trả rỗng, mọi mã chạy
         * như cũ (chi nhánh trước, fallback công ty).
         *
         * @return array [sku => true]
         */
        private static function main_skus(array $skus)
        {
            global $wpdb;

            $skus = self::clean_skus($skus);
            if (empty($skus)) {
                return [];
            }

            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ) — giữ khung ba dòng, hai nhánh cùng bảng
            $table = defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')
                ? tgs_catalog_table('product')
                : tgs_catalog_table('product');
            if (!TGS_POS_Cache::column_exists($table, 'global_product_is_main')) {
                return [];
            }

            $out = [];
            foreach (array_chunk($skus, 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '%s'));
                $sql = "SELECT global_product_sku FROM {$table}
                        WHERE global_product_is_main = 1 AND global_product_sku IN ({$ph})";
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_col($wpdb->prepare($sql, ...$chunk)) ?: [];
                foreach ($rows as $s) {
                    $out[(string) $s] = true;
                }
            }

            return $out;
        }

        private static function clean_skus(array $skus)
        {
            return array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $skus), static function ($sku) {
                return $sku !== '';
            })));
        }

        /** Xóa cache trong request (dùng sau khi ghi dữ liệu) */
        public static function flush_cache()
        {
            self::$pricing_cache = [];
            self::$list_id_cache = [];
            self::$base_unit_cache = [];
        }
    }
}
