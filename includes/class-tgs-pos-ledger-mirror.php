<?php
/**
 * Bản sao chứng từ POS (PG) → local_ledger* của shop (docs/ke-hoach-react-api/08 §3, 16 §2; việc D1).
 *
 * `POST /wp-json/tgs-pos/v1/ledger-mirror`, ký HMAC. Module `pos` gửi SNAPSHOT ĐẦY ĐỦ của một chứng từ (đơn, phiếu
 * hoàn…) sau mỗi lần đổi; endpoint ghi đè tại chỗ theo khoá `pg:<uuid>` + vai trò (sale, export, receipt…), giữ
 * nguyên local_ledger_id (hoá đơn Viettel gắn theo id này). Không bắn hook nghiệp vụ cũ (tgs_sale_completed…), chỉ
 * bắn `tgs_pos_ledger_mirrored`.
 *
 * Header:
 * - X-TGS-Timestamp: giây Unix, lệch quá 5 phút thì từ chối.
 * - X-TGS-Signature: hex(hmac-sha256("<timestamp>.<body>", secret)). Gắn timestamp vào chữ ký để không phát lại
 *   được body cũ với timestamp mới.
 * Secret: TGS_POS_MIRROR_SECRET, thiếu thì TGS_POS_SSO_SECRET, thiếu nữa thì wp_salt('auth') (chỉ dùng local).
 *
 * Body (một chứng từ, hoặc mảng nhiều chứng từ cùng lúc):
 * {
 *   "blog_id": 2, "entity": "order", "id": "<uuid PG>", "version": 3, "deleted": false,
 *   "rows": {
 *     "ledger": [ { "role": "sale", "local_ledger_type": 10, …cột local_ledger, "meta": {…}, "parent_role": "…",
 *                   "item_ids_from": "export" } ],
 *     "items":  [ { "ledger_role": "export", …cột local_ledger_item } ],
 *     "person": { "local_ledger_person_phone": "09…", …cột local_ledger_person }
 *   }
 * }
 * - `meta`: JSON ghi vào local_ledger_meta (một dòng / phiếu), gắn qua local_ledger_meta_id.
 * - `parent_role`: phiếu cha trong cùng chứng từ (bill Z → sale, phiếu xuất → sale…).
 * - `item_ids_from`: cột JSON local_ledger_item_id lấy id dòng của vai trò đó (POS cũ: phiếu bán, phiếu xuất, phiếu
 *   thu cùng giữ danh sách id dòng của phiếu xuất). Phiếu có dòng riêng thì lấy id dòng của chính nó.
 * - Vai trò có ở lần trước mà lần này không có → xoá mềm phiếu đó, xoá dòng.
 * - version ≤ bản đã ghi → bỏ qua, trả lại id đã có (gửi lại / gửi sai thứ tự không ghi đè bằng bản cũ).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Ledger_Mirror
{
    const ROUTE_NS = 'tgs-pos/v1';
    const MAX_SKEW = 300;
    /** Số lần chạy một chứng từ khi đụng deadlock / chờ khoá quá hạn. */
    const MAX_TRIES = 3;
    /** fallback_order: đơn ghi ở chế độ dự phòng (D4, class-tgs-pos-fallback.php) — bản sao chính thức `order` ghi đè. */
    // [2026-12-24 Võ Hoàng] G5 — local_order: đơn ghi GỐC ở WP của shop nguồn `local` (TGS_POS_Local_Orders); bản của kế toán không ghi đè (đóng góp)
    // [2026-12-25 Võ Hoàng] G8 — local_return: phiếu trả / đổi ghi GỐC ở WP của shop nguồn `local` (TGS_POS_Local_Returns), cùng luật local_order (đóng góp)
    const ENTITIES = ['order', 'return', 'payment', 'cash_entry', 'stock_doc', 'fallback_order', 'local_order', 'local_return'];
    /** Chứng từ ghi gốc ở WP: chỉ chính nó ghi lại khoá pg:<id> của mình. */
    const LOCAL_ENTITIES = ['local_order', 'local_return'];

    /** Đang ghi bản sao: hàng rào ghi cho qua, bridge kế toán không hứng (docs 08 §6, §7). */
    private static $mirroring = false;

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function is_mirroring()
    {
        return self::$mirroring;
    }

    public static function routes()
    {
        register_rest_route(self::ROUTE_NS, '/ledger-mirror', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'handle'],
            'permission_callback' => [__CLASS__, 'verify'],
        ]);
    }

    public static function secret()
    {
        if (defined('TGS_POS_MIRROR_SECRET')) return (string) TGS_POS_MIRROR_SECRET;
        if (defined('TGS_POS_SSO_SECRET')) return (string) TGS_POS_SSO_SECRET;
        return wp_salt('auth');
    }

    public static function sign($timestamp, $body)
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, self::secret());
    }

    /** @param WP_REST_Request $request */
    public static function verify($request)
    {
        $ts = (string) $request->get_header('x_tgs_timestamp');
        $sig = strtolower((string) $request->get_header('x_tgs_signature'));
        if ($ts === '' || $sig === '' || !ctype_digit($ts)) {
            return new WP_Error('tgs_mirror_unsigned', 'Thiếu chữ ký', ['status' => 401]);
        }
        if (abs(time() - (int) $ts) > self::MAX_SKEW) {
            return new WP_Error('tgs_mirror_expired', 'Chữ ký quá hạn (lệch giờ > 5 phút)', ['status' => 401]);
        }
        if (!hash_equals(self::sign($ts, $request->get_body()), $sig)) {
            return new WP_Error('tgs_mirror_bad_signature', 'Sai chữ ký', ['status' => 401]);
        }
        return true;
    }

    /** @param WP_REST_Request $request */
    public static function handle($request)
    {
        $payload = json_decode($request->get_body(), true);
        if (!is_array($payload)) {
            return new WP_Error('tgs_mirror_bad_body', 'Body không phải JSON', ['status' => 422]);
        }
        $docs = isset($payload['entity']) ? [$payload] : $payload;
        $results = [];
        foreach ($docs as $doc) {
            // [2026-12-23 Nguyễn Văn Thủy] G2 — shop ghi gốc ở POS (tgs_pos_source_mode = local): kế toán không ghi / xoá qua cửa này;
            // chứng từ POS đã có → biên nhận 'mirror_refused', chưa có → không ghi; luôn cảnh báo. Đường dự phòng (fallback) gọi apply() thẳng, không qua đây (đóng góp)
            // [2026-12-24 Võ Hoàng] G5 — on_write chỉ dành cho người gọi PHP trong tiến trình (Closure); thân JSON không mang được (đóng góp)
            if (is_array($doc)) unset($doc['on_write']);
            $r = is_array($doc) ? self::refuse_local($doc) : null;
            if ($r === null) $r = self::apply(is_array($doc) ? $doc : []);
            if (is_wp_error($r)) {
                $data = $r->get_error_data();
                return new WP_Error($r->get_error_code(), $r->get_error_message(), [
                    'status' => is_array($data) && isset($data['status']) ? $data['status'] : 500,
                    'id' => is_array($doc) ? ($doc['id'] ?? null) : null,
                    'done' => $results,
                ]);
            }
            $results[] = $r;
        }
        return rest_ensure_response(isset($payload['entity']) ? $results[0] : $results);
    }

    /** Shop local: trả kết quả "bỏ qua" (không ghi) + biên nhận + cảnh báo; shop ketoan: null (đi tiếp như cũ). */
    private static function refuse_local(array $doc)
    {
        $blog_id = (int) ($doc['blog_id'] ?? 0);
        if ($blog_id <= 0 || !class_exists('TGS_POS_Source_Mode') || !class_exists('TGS_POS_Ketoan_Guard') || !TGS_POS_Source_Mode::is_local($blog_id)) {
            return null;
        }
        $pg_id = (string) ($doc['id'] ?? '');
        $ref = '';
        foreach ((array) ($doc['rows']['ledger'] ?? []) as $l) {
            if (is_array($l) && ($l['role'] ?? '') === 'sale') $ref = (string) ($l['local_ledger_code'] ?? '');
        }
        $owner = TGS_POS_Ketoan_Guard::owner($blog_id, $pg_id);
        $fields = !empty($doc['deleted']) ? ['deleted'] : ['rows'];
        TGS_POS_Ketoan_Guard::warn($blog_id, !empty($doc['deleted']) ? TGS_POS_Ketoan_Guard::R_CANCEL_POS : TGS_POS_Ketoan_Guard::R_LOCAL_MIRROR, $ref, $pg_id, $fields);
        if ($owner !== '' && TGS_POS_Ketoan_Guard::group($owner) === 'pos') {
            TGS_POS_Ketoan_Guard::receipt($blog_id, $pg_id, ['version' => (int) ($doc['version'] ?? 0), 'status' => 'mirror_refused', 'mismatch' => $fields]);
        }
        return ['id' => $pg_id, 'version' => (int) ($doc['version'] ?? 0), 'skipped' => true, 'refused' => 'local_source', 'ledger_ids' => [], 'person_id' => null];
    }

    /**
     * Ghi một chứng từ. Trả {id, version, skipped, ledger_ids: {role: id}, person_id} hoặc WP_Error.
     */
    public static function apply(array $doc)
    {
        $blog_id = (int) ($doc['blog_id'] ?? 0);
        $pg_id = (string) ($doc['id'] ?? '');
        $entity = (string) ($doc['entity'] ?? '');
        $version = (int) ($doc['version'] ?? 0);
        if ($blog_id <= 0 || !preg_match('/^[0-9a-f-]{8,64}$/i', $pg_id) || !in_array($entity, self::ENTITIES, true) || $version <= 0) {
            return new WP_Error('tgs_mirror_invalid', 'Thiếu blog_id / id / entity / version hợp lệ', ['status' => 422]);
        }
        $ledgers = array_values(array_filter((array) ($doc['rows']['ledger'] ?? []), 'is_array'));
        $roles = array_map(function ($l) { return (string) ($l['role'] ?? ''); }, $ledgers);
        if (!$ledgers || in_array('', $roles, true) || count(array_unique($roles)) !== count($roles)) {
            return new WP_Error('tgs_mirror_invalid', 'rows.ledger phải có ít nhất một phiếu, mỗi phiếu một role khác nhau', ['status' => 422]);
        }
        if (is_multisite() && !get_site($blog_id)) {
            return new WP_Error('tgs_mirror_no_blog', 'Không có site ' . $blog_id, ['status' => 404]);
        }
        if (!TGS_POS_React_Shell::is_react($blog_id)) {
            return new WP_Error('tgs_mirror_not_react', 'Shop chưa bật POS React, không nhận bản sao', ['status' => 409]);
        }

        $switched = is_multisite() && get_current_blog_id() !== $blog_id;
        if ($switched) switch_to_blog($blog_id);
        global $wpdb;
        $bridge = self::detach_bridge();
        self::$mirroring = true;
        // [2026-12-10 Võ Hoàng] Mất đơn khi nhiều bản sao về cùng lúc: MySQL chọn giao dịch này làm nạn nhân deadlock (1213) thì
        // HUỶ CẢ giao dịch và các câu sau chạy tự commit — trước đây các câu không kiểm lỗi (ghi bảng trạng thái…) vẫn ghi, COMMIT
        // không làm gì, endpoint báo 200: phiếu mất, bảng trạng thái trỏ phiếu không có (gặp CN01BT10000). Nay mọi câu kiểm lỗi,
        // lỗi đầu tiên dừng ngay + ROLLBACK + trả 500 (bên gửi gửi lại); deadlock / chờ khoá quá hạn thì tự chạy lại cả chứng từ.
        // CREATE TABLE ngầm commit nên dựng bảng trạng thái TRƯỚC khi mở giao dịch.
        try {
            self::ensure_state_table();
            for ($attempt = 1; ; $attempt++) {
                try {
                    self::must($wpdb->query('START TRANSACTION'), 'Mở giao dịch');
                    $result = self::write($pg_id, $entity, $version, !empty($doc['deleted']), $ledgers, (array) ($doc['rows']['items'] ?? []), $doc['rows']['person'] ?? null);
                    // [2026-12-24 Võ Hoàng] G5 — việc ghi kèm CÙNG giao dịch (đơn gốc WP: dòng idempotency + hộp thư đi G6); lỗi → huỷ cả chứng từ (đóng góp)
                    if (!is_wp_error($result) && isset($doc['on_write']) && $doc['on_write'] instanceof Closure) {
                        $extra = ($doc['on_write'])($result);
                        if (is_wp_error($extra)) $result = $extra;
                    }
                    if (is_wp_error($result)) {
                        $wpdb->query('ROLLBACK');
                    } else {
                        self::must($wpdb->query('COMMIT'), 'Chốt giao dịch');
                    }
                } catch (TGS_POS_Mirror_DB_Exception $e) {
                    $wpdb->query('ROLLBACK');
                    $result = new WP_Error('tgs_mirror_db', $e->getMessage(), ['status' => 500, 'lock_conflict' => $e->lock_conflict]);
                }
                if ($attempt < self::MAX_TRIES && is_wp_error($result) && !empty($result->get_error_data()['lock_conflict'])) {
                    usleep(random_int(50, 250) * 1000 * $attempt);
                    continue;
                }
                break;
            }
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            $result = new WP_Error('tgs_mirror_failed', $e->getMessage(), ['status' => 500]);
        } finally {
            self::$mirroring = false;
            self::attach_bridge($bridge);
        }
        if (!is_wp_error($result) && !$result['skipped']) {
            do_action('tgs_pos_ledger_mirrored', $entity, $result['ledger_ids'], $pg_id);
        }
        if ($switched) restore_current_blog();
        return $result;
    }

    /**
     * [2026-12-25 Võ Hoàng] G8 — ghi một chứng từ TRONG giao dịch của bên gọi (không mở / chốt giao dịch riêng): đổi hàng ghi phiếu trả gốc WP
     * cùng giao dịch với đơn mới (TGS_POS_Local_Orders on_write). Blog = blog đang đứng. Lỗi → WP_Error, bên gọi huỷ cả giao dịch (đóng góp)
     * @return array|WP_Error như apply()
     */
    public static function apply_nested(array $doc)
    {
        $pg_id = (string) ($doc['id'] ?? '');
        $entity = (string) ($doc['entity'] ?? '');
        $version = (int) ($doc['version'] ?? 0);
        if (!preg_match('/^[0-9a-f-]{8,64}$/i', $pg_id) || !in_array($entity, self::LOCAL_ENTITIES, true) || $version <= 0) {
            return new WP_Error('tgs_mirror_invalid', 'Thiếu id / entity gốc WP / version hợp lệ', ['status' => 422]);
        }
        $ledgers = array_values(array_filter((array) ($doc['rows']['ledger'] ?? []), 'is_array'));
        $roles = array_map(function ($l) { return (string) ($l['role'] ?? ''); }, $ledgers);
        if (!$ledgers || in_array('', $roles, true) || count(array_unique($roles)) !== count($roles)) {
            return new WP_Error('tgs_mirror_invalid', 'rows.ledger phải có ít nhất một phiếu, mỗi phiếu một role khác nhau', ['status' => 422]);
        }
        $bridge = self::detach_bridge();
        $was = self::$mirroring;
        self::$mirroring = true;
        try {
            self::ensure_state_table_checked();
            $result = self::write($pg_id, $entity, $version, !empty($doc['deleted']), $ledgers, (array) ($doc['rows']['items'] ?? []), $doc['rows']['person'] ?? null);
        } catch (TGS_POS_Mirror_DB_Exception $e) {
            $result = new WP_Error('tgs_mirror_db', $e->getMessage(), ['status' => 500]);
        } finally {
            self::$mirroring = $was;
            self::attach_bridge($bridge);
        }
        if (!is_wp_error($result) && !empty($result['skipped'])) {
            return new WP_Error('tgs_mirror_conflict', 'Khoá pg:<id> đã có chứng từ — không ghi', ['status' => 409]);
        }
        if (!is_wp_error($result)) do_action('tgs_pos_ledger_mirrored', $entity, $result['ledger_ids'], $pg_id);
        return $result;
    }

    /** Bảng trạng thái phải có sẵn khi ghi lồng (CREATE TABLE ngầm commit — không dựng trong giao dịch của bên gọi). */
    private static function ensure_state_table_checked()
    {
        global $wpdb;
        $state = $wpdb->prefix . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $state)) !== $state) {
            throw new TGS_POS_Mirror_DB_Exception('Chưa có bảng trạng thái bản sao — ghi một chứng từ thường trước', 0);
        }
    }

    private static function write($pg_id, $entity, $version, $deleted, array $ledgers, array $items, $person)
    {
        global $wpdb;
        $state = $wpdb->prefix . 'tgs_pos_mirror';
        $known = [];
        $stored_version = 0;
        $stored_fallback = false;
        $stored_local = false;
        foreach ((array) self::must($wpdb->get_results($wpdb->prepare("SELECT role, ledger_id, version, entity FROM {$state} WHERE pg_id = %s FOR UPDATE", $pg_id)), 'Đọc bảng trạng thái') as $r) {
            $known[$r->role] = (int) $r->ledger_id;
            $stored_version = max($stored_version, (int) $r->version);
            if ((string) $r->entity === 'fallback_order') $stored_fallback = true;
            if (in_array((string) $r->entity, self::LOCAL_ENTITIES, true)) $stored_local = true;
            // [2026-12-23 Nguyễn Văn Thủy] G2 — khoá pg:<id> của phiếu kế toán lập (manual_*) không bị chứng từ máy bán ghi đè (đóng góp)
            if (in_array((string) $r->entity, ['manual_sale', 'manual_return'], true)) {
                return new WP_Error('tgs_mirror_cross_source', 'Khoá pg:<id> thuộc phiếu kế toán lập — không ghi chứng từ máy bán lên', ['status' => 409]);
            }
        }
        // [2026-12-24 Võ Hoàng] G5 — đơn gốc WP (local_order): chỉ chính nó ghi lại; chứng từ khác cùng khoá (bản sao kế toán sau khi nhận
        // đơn qua hộp thư đi, đơn dự phòng…) bỏ qua, giữ nguyên dòng — POS là nơi gốc của chứng từ bán (ADR G0) (đóng góp)
        if ($stored_local && !in_array($entity, self::LOCAL_ENTITIES, true)) {
            return ['id' => $pg_id, 'version' => $stored_version, 'skipped' => true, 'refused' => 'local_origin', 'ledger_ids' => $known, 'person_id' => null];
        }
        if (in_array($entity, self::LOCAL_ENTITIES, true) && $known && !$stored_local) {
            return new WP_Error('tgs_mirror_cross_source', 'Khoá pg:<id> đã có chứng từ khác — không ghi đơn gốc WP lên', ['status' => 409]);
        }
        // Bản dự phòng (D4) luôn nhường bản chính thức, bất kể số bản; dự phòng gửi lại thì ghi đè chính nó.
        if ($stored_fallback && $entity !== 'fallback_order') $stored_version = 0;
        if ($entity === 'fallback_order' && $known && !$stored_fallback) {
            return ['id' => $pg_id, 'version' => $stored_version, 'skipped' => true, 'ledger_ids' => $known, 'person_id' => null];
        }
        if ($entity === 'fallback_order') $stored_version = 0;
        if ($known && $version <= $stored_version) {
            return ['id' => $pg_id, 'version' => $stored_version, 'skipped' => true, 'ledger_ids' => $known, 'person_id' => null];
        }

        $now = current_time('mysql');
        $person_id = is_array($person) ? self::upsert_person($person, $now) : null;
        if (is_wp_error($person_id)) return $person_id;

        $ledger_t = $wpdb->prefix . 'local_ledger';
        $item_t = $wpdb->prefix . 'local_ledger_item';
        $ledger_cols = self::columns($ledger_t, ['local_ledger_id', 'local_ledger_item_id', 'local_ledger_meta_id', 'local_ledger_parent_id', 'local_ledger_source_id']);
        $item_cols = self::columns($item_t, ['local_ledger_item_id', 'local_ledger_id']);

        // Phiếu cha trước phiếu con.
        usort($ledgers, function ($a, $b) {
            return (int) !empty($a['parent_role']) - (int) !empty($b['parent_role']);
        });
        $ids = [];
        foreach ($ledgers as $l) {
            $role = (string) $l['role'];
            $row = array_intersect_key($l, array_flip($ledger_cols));
            $row['local_ledger_source_id'] = 'pg:' . $pg_id;
            if (!isset($row['local_ledger_source'])) $row['local_ledger_source'] = 1;
            if ($person_id && !isset($row['local_ledger_person_id'])) $row['local_ledger_person_id'] = $person_id;
            if (!empty($l['parent_role'])) {
                if (!isset($ids[$l['parent_role']])) {
                    return new WP_Error('tgs_mirror_invalid', "Phiếu {$role}: không có phiếu cha {$l['parent_role']} trong chứng từ", ['status' => 422]);
                }
                $row['local_ledger_parent_id'] = $ids[$l['parent_role']];
            } elseif (!empty($l['parent_ledger_id'])) {
                // G8: phiếu trả gốc WP gắn phiếu bán của đơn gốc (chứng từ khác) — như cầu nối kế toán (TGS_Acc_Ledger_Mirror parent_ledger_id).
                $row['local_ledger_parent_id'] = (int) $l['parent_ledger_id'];
            }
            $row['is_deleted'] = $deleted ? 1 : 0;
            $row['deleted_at'] = $deleted ? $now : null;
            $row['updated_at'] = $now;
            $existing = $known[$role] ?? 0;
            if (array_key_exists('meta', $l)) {
                $meta_id = $existing ? (int) self::must($wpdb->get_var($wpdb->prepare("SELECT local_ledger_meta_id FROM {$ledger_t} WHERE local_ledger_id = %d", $existing)), "Đọc meta phiếu {$role}") : 0;
                $meta_id = self::upsert_meta($meta_id, $l['meta'], $now, $row['user_id'] ?? null);
                if (is_wp_error($meta_id)) return $meta_id;
                $row['local_ledger_meta_id'] = $meta_id;
            }
            $row = self::encode_json($row);
            if ($existing && self::must($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$ledger_t} WHERE local_ledger_id = %d", $existing)), "Đọc phiếu {$role}")) {
                if ($wpdb->update($ledger_t, $row, ['local_ledger_id' => $existing]) === false) {
                    return self::db_error("Sửa phiếu {$role}");
                }
                $ids[$role] = $existing;
            } else {
                $row['created_at'] = $row['created_at'] ?? $now;
                if (!$wpdb->insert($ledger_t, $row)) return self::db_error("Ghi phiếu {$role}");
                $ids[$role] = (int) $wpdb->insert_id;
            }
        }

        // Dòng hàng: snapshot thay hẳn lần trước.
        $item_ids = [];
        $by_role = [];
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $role = (string) ($it['ledger_role'] ?? '');
            if (!isset($ids[$role])) {
                return new WP_Error('tgs_mirror_invalid', "Dòng hàng gắn vai trò {$role} không có trong rows.ledger", ['status' => 422]);
            }
            $by_role[$role][] = $it;
        }
        // [2026-11-28 08:30 PM Võ Hoàng] Ghi lại đơn (kế toán tăng version — vd lưu người mua, xuất hoá đơn) GIỮ id dòng hàng: ghép
        // dòng mới với dòng cũ cùng sản phẩm theo thứ tự, sửa tại chỗ, chỉ thêm / xoá phần dư (như cầu nối 7208de1). Xoá - chèn làm
        // đổi id → bản chụp dòng của hoá đơn Viettel và dòng hoàn trỏ dòng đã mất, phiếu hoàn bị bỏ qua điều chỉnh (thử 28/11) (đóng góp)
        foreach ($ids as $role => $ledger_id) {
            $pool = [];
            foreach ((array) self::must($wpdb->get_results($wpdb->prepare(
                "SELECT local_ledger_item_id, local_product_name_id FROM {$item_t} WHERE local_ledger_id = %d ORDER BY local_ledger_item_id",
                $ledger_id
            )), "Đọc dòng hàng phiếu {$role}") as $old) {
                $pool[(int) $old->local_product_name_id][] = (int) $old->local_ledger_item_id;
            }
            foreach ($by_role[$role] ?? [] as $it) {
                $row = self::encode_json(array_intersect_key($it, array_flip($item_cols)));
                $row['local_ledger_id'] = $ledger_id;
                $row['updated_at'] = $now;
                $product = (int) ($row['local_product_name_id'] ?? 0);
                $reuse = !empty($pool[$product]) ? array_shift($pool[$product]) : 0;
                if ($reuse) {
                    unset($row['created_at']);
                    if ($wpdb->update($item_t, $row, ['local_ledger_item_id' => $reuse]) === false) return self::db_error("Sửa dòng hàng phiếu {$role}");
                    $item_ids[$role][] = $reuse;
                } else {
                    $row['created_at'] = $row['created_at'] ?? $now;
                    if (!$wpdb->insert($item_t, $row)) return self::db_error("Ghi dòng hàng phiếu {$role}");
                    $item_ids[$role][] = (int) $wpdb->insert_id;
                }
            }
            foreach ($pool as $left) {
                foreach ($left as $gone) {
                    self::must($wpdb->delete($item_t, ['local_ledger_item_id' => $gone]), "Xoá dòng thừa phiếu {$role}");
                }
            }
        }
        foreach ($ledgers as $l) {
            $role = (string) $l['role'];
            $list = $item_ids[$role] ?? (!empty($l['item_ids_from']) ? ($item_ids[$l['item_ids_from']] ?? []) : []);
            self::must($wpdb->update($ledger_t, ['local_ledger_item_id' => wp_json_encode($list)], ['local_ledger_id' => $ids[$role]]), "Gắn id dòng phiếu {$role}");
        }
        if (in_array($entity, ['return', 'local_return'], true) && !$deleted && !empty($ids['return']) && !empty($item_ids['return'])) {
            self::link_return_sources((int) $ids['return'], $item_ids['return']);
        }

        // Vai trò lần trước có, lần này không: xoá mềm phiếu, xoá dòng.
        foreach (array_diff_key($known, $ids) as $role => $ledger_id) {
            self::must($wpdb->update($ledger_t, ['is_deleted' => 1, 'deleted_at' => $now, 'updated_at' => $now], ['local_ledger_id' => $ledger_id]), "Xoá mềm phiếu {$role}");
            self::must($wpdb->delete($item_t, ['local_ledger_id' => $ledger_id]), "Xoá dòng phiếu {$role}");
            self::must($wpdb->delete($state, ['pg_id' => $pg_id, 'role' => $role]), 'Xoá trạng thái');
        }
        foreach ($ids as $role => $ledger_id) {
            self::must($wpdb->replace($state, ['pg_id' => $pg_id, 'role' => $role, 'ledger_id' => $ledger_id, 'entity' => $entity, 'version' => $version, 'updated_at' => $now]), 'Ghi bảng trạng thái');
        }
        return ['id' => $pg_id, 'version' => $version, 'skipped' => false, 'ledger_ids' => $ids, 'person_id' => $person_id];
    }

    // [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — ghi bản sao khách tạo trên máy bán không cần đơn, cùng đường khách kèm đơn (đóng góp)
    /**
     * Ghi một khách vào local_ledger_person của blog hiện tại đúng như khách đi kèm đơn (upsert_person: theo SĐT, có thì
     * sửa). Đặt cờ đang ghi bản sao để hàng rào ghi cho qua, gỡ bộ hứng của bridge kế toán (khách đã có bên kế toán rồi).
     * @return int|WP_Error local_ledger_person_id
     */
    public static function save_person(array $person)
    {
        $bridge = self::detach_bridge();
        self::$mirroring = true;
        try {
            $id = self::upsert_person($person, current_time('mysql'));
        } catch (Throwable $e) {
            $id = new WP_Error('tgs_mirror_failed', $e->getMessage(), ['status' => 500]);
        } finally {
            self::$mirroring = false;
            self::attach_bridge($bridge);
        }
        return $id;
    }

    /**
     * Khách theo SĐT trong blog: có thì sửa, chưa có thì thêm. `{"guest": true}` = khách lẻ: dùng chung một dòng
     * `CUS-GUEST` như POS cũ (order-handler, docs 20 §2.1), chưa có thì tạo đúng hình dạng cũ.
     */
    private static function upsert_person(array $person, $now)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_person';
        if (!empty($person['guest'])) {
            $id = (int) self::must($wpdb->get_var("SELECT local_ledger_person_id FROM {$t} WHERE local_ledger_person_code = 'CUS-GUEST' AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_person_id LIMIT 1"), 'Đọc khách lẻ');
            if ($id) return $id;
            $guest = ['local_ledger_person_code' => 'CUS-GUEST', 'local_ledger_person_name' => 'Khách lẻ', 'local_ledger_person_phone' => '',
                'local_ledger_person_type' => 2, 'local_ledger_person_status' => 1, 'user_id' => (int) ($person['user_id'] ?? 0),
                'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now];
            if (!$wpdb->insert($t, $guest)) return self::db_error('Ghi khách lẻ');
            return (int) $wpdb->insert_id;
        }
        $row = self::encode_json(array_intersect_key($person, array_flip(self::columns($t, ['local_ledger_person_id']))));
        $phone = preg_replace('/\D+/', '', (string) ($row['local_ledger_person_phone'] ?? ''));
        // POS cũ: 84xxxxxxxxx (11 số) → 0xxxxxxxxx.
        if (strlen($phone) === 11 && strpos($phone, '84') === 0) $phone = '0' . substr($phone, 2);
        if ($phone === '') {
            return new WP_Error('tgs_mirror_invalid', 'rows.person thiếu local_ledger_person_phone', ['status' => 422]);
        }
        $row['local_ledger_person_phone'] = $phone;
        $row['updated_at'] = $now;
        $id = (int) self::must($wpdb->get_var($wpdb->prepare("SELECT local_ledger_person_id FROM {$t} WHERE local_ledger_person_phone = %s AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_person_id LIMIT 1", $phone)), 'Đọc khách');
        if ($id) {
            if ($wpdb->update($t, $row, ['local_ledger_person_id' => $id]) === false) return self::db_error('Sửa khách');
            return $id;
        }
        $row['created_at'] = $now;
        if (!$wpdb->insert($t, $row)) return self::db_error('Ghi khách');
        return (int) $wpdb->insert_id;
    }

    /** Meta một phiếu, như POS cũ ghi (user_id = người lập phiếu, is_deleted = 0; docs 20 §2.2). */
    private static function upsert_meta($meta_id, $value, $now, $user_id = null)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_meta';
        $json = wp_json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($meta_id > 0 && self::must($wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE local_ledger_meta_id = %d", $meta_id)), 'Đọc meta')) {
            self::must($wpdb->update($t, ['local_ledger_meta_value' => $json, 'updated_at' => $now], ['local_ledger_meta_id' => $meta_id]), 'Sửa meta');
            return $meta_id;
        }
        $row = ['local_ledger_meta_value' => $json, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now];
        if ($user_id !== null) $row['user_id'] = (int) $user_id;
        if (!$wpdb->insert($t, $row)) return self::db_error('Ghi meta');
        return (int) $wpdb->insert_id;
    }

    /** Cột JSON gửi dạng mảng / object → chuỗi JSON. */
    /**
     * Gắn mỗi dòng phiếu hoàn với dòng của đơn bán gốc (`source_ledger_item_id` trong meta), như
     * dịch vụ hoàn của POS cũ vẫn ghi. Plugin Viettel đọc khoá này để biết dòng hoàn nằm ở dòng nào
     * trên hoá đơn gốc (thiếu thì coi như "không nằm trên hoá đơn" và bỏ qua điều chỉnh thuế);
     * POS cũ đọc nó để tính số đã hoàn của từng dòng.
     *
     * open-ketoan chỉ biết id dòng của nó, không biết id dòng WP, nên khớp ở đây: cùng sản phẩm,
     * cùng SKU, cùng cờ quà; nhiều dòng trùng thì ưu tiên dòng còn đủ số lượng và đơn giá gần nhất.
     * Dòng đã có khoá (gửi sẵn từ nguồn) thì giữ nguyên.
     */
    private static function link_return_sources($return_id, array $return_item_ids)
    {
        global $wpdb;
        $ledger_t = $wpdb->prefix . 'local_ledger';
        $item_t = $wpdb->prefix . 'local_ledger_item';
        $parent = (int) self::must($wpdb->get_var($wpdb->prepare("SELECT local_ledger_parent_id FROM {$ledger_t} WHERE local_ledger_id = %d", $return_id)), 'Đọc phiếu gốc của phiếu hoàn');
        if ($parent <= 0) return;
        $sale_ids = json_decode((string) self::must($wpdb->get_var($wpdb->prepare("SELECT local_ledger_item_id FROM {$ledger_t} WHERE local_ledger_id = %d", $parent)), 'Đọc dòng đơn gốc'), true);
        $sale_ids = is_array($sale_ids) ? array_values(array_filter(array_map('intval', $sale_ids))) : [];
        if (!$sale_ids) return;

        $read = function (array $ids) use ($wpdb, $item_t) {
            $ph = implode(',', array_fill(0, count($ids), '%d'));
            return (array) self::must($wpdb->get_results($wpdb->prepare(
                "SELECT local_ledger_item_id, local_product_name_id, quantity, price, local_ledger_item_meta FROM {$item_t} WHERE local_ledger_item_id IN ({$ph}) ORDER BY local_ledger_item_id",
                ...$ids
            ), ARRAY_A), 'Đọc dòng hàng');
        };
        $meta_of = function ($row) {
            $m = json_decode((string) ($row['local_ledger_item_meta'] ?? ''), true);
            return is_array($m) ? $m : [];
        };
        $sales = [];
        foreach ($read($sale_ids) as $s) {
            $m = $meta_of($s);
            $sales[] = ['id' => (int) $s['local_ledger_item_id'], 'product' => (int) $s['local_product_name_id'], 'sku' => (string) ($m['sku'] ?? ''),
                'gift' => !empty($m['is_gift']), 'price' => (float) $s['price'], 'left' => (float) $s['quantity']];
        }

        foreach ($read(array_map('intval', $return_item_ids)) as $r) {
            $m = $meta_of($r);
            // [2026-11-28 08:30 PM Võ Hoàng] Khoá trỏ dòng còn sống của đơn gốc thì giữ; trỏ dòng đã mất (bản cũ xoá - chèn) thì gắn lại (đóng góp)
            if (!empty($m['source_ledger_item_id']) && in_array((int) $m['source_ledger_item_id'], $sale_ids, true)) continue;
            $qty = (float) $r['quantity'];
            $best = null;
            foreach ($sales as $k => $s) {
                if ($s['product'] !== (int) $r['local_product_name_id'] || $s['gift'] !== !empty($m['is_gift'])) continue;
                if ($s['sku'] !== '' && isset($m['sku']) && (string) $m['sku'] !== $s['sku']) continue;
                $score = [$s['left'] + 1e-9 >= $qty ? 0 : 1, abs($s['price'] - (float) $r['price'])];
                if ($best === null || $score < $best[1]) $best = [$k, $score];
            }
            if ($best === null) continue;
            $k = $best[0];
            $sales[$k]['left'] -= $qty;
            $m['source_ledger_item_id'] = $sales[$k]['id'];
            $m['source_export_ledger_id'] = $parent;
            self::must($wpdb->update($item_t, ['local_ledger_item_meta' => wp_json_encode($m, JSON_UNESCAPED_UNICODE)], ['local_ledger_item_id' => (int) $r['local_ledger_item_id']]), 'Gắn dòng hoàn với dòng gốc');
        }
    }

    private static function encode_json(array $row)
    {
        foreach ($row as $k => $v) {
            if (is_array($v)) $row[$k] = wp_json_encode($v, JSON_UNESCAPED_UNICODE);
        }
        return $row;
    }

    /** Cột của bảng (trừ các cột endpoint tự quản), để body không ghi được cột lạ. */
    private static function columns($table, array $except)
    {
        static $cache = [];
        if (!isset($cache[$table])) {
            global $wpdb;
            $cols = (array) self::must($wpdb->get_col("SHOW COLUMNS FROM {$table}"), "Đọc cột {$table}");
            if (!$cols) throw new TGS_POS_Mirror_DB_Exception("Đọc cột {$table}: bảng không có cột");
            $cache[$table] = $cols;
        }
        return array_values(array_diff($cache[$table], $except));
    }

    private static function ensure_state_table()
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_mirror';
        if (get_option('tgs_pos_mirror_table') === '1' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
            return;
        }
        // Bảng nhớ chứng từ PG ↔ phiếu WP (cùng nội dung với pos_ledger_map bên PG, để WP tự biết đường ghi đè).
        $wpdb->query("CREATE TABLE IF NOT EXISTS {$t} (
            pg_id varchar(64) NOT NULL,
            role varchar(32) NOT NULL,
            ledger_id bigint unsigned NOT NULL,
            entity varchar(20) NOT NULL,
            version int unsigned NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (pg_id, role),
            KEY ledger_id (ledger_id)
        ) {$wpdb->get_charset_collate()}");
        update_option('tgs_pos_mirror_table', '1', true);
    }

    /** Câu ghi / đọc trả lỗi: ném lỗi để apply() ROLLBACK (không chạy tiếp câu nào sau lỗi). */
    private static function db_error($what)
    {
        throw TGS_POS_Mirror_DB_Exception::from_wpdb($what);
    }

    /**
     * Kiểm câu vừa chạy: $wpdb báo lỗi (last_error) hoặc trả false thì ném lỗi, không thì trả lại kết quả.
     * get_var / get_results lỗi chỉ trả null / [] — không kiểm last_error thì "lỗi" bị hiểu thành "không có dòng".
     */
    private static function must($result, $what)
    {
        global $wpdb;
        if ($result === false || (string) $wpdb->last_error !== '') {
            throw TGS_POS_Mirror_DB_Exception::from_wpdb($what);
        }
        return $result;
    }

    /**
     * D5 (docs 08 §7): chứng từ bản sao đã sinh ở PG, bridge kế toán không được hứng lại. Gỡ bộ bắt `query` của
     * tgs_accounting_bridge trong lúc ghi (không sửa plugin của bên kia). Trước khi gỡ chạy một câu qua filter để
     * bridge xử lý nốt INSERT đang chờ của chính nó.
     */
    private static function detach_bridge()
    {
        $cb = ['TGS_Acc_Events', 'on_query'];
        if (!class_exists('TGS_Acc_Events') || has_filter('query', $cb) === false) {
            return null;
        }
        global $wpdb;
        $wpdb->query('SELECT 1');
        $priority = has_filter('query', $cb);
        remove_filter('query', $cb, $priority);
        return $priority;
    }

    private static function attach_bridge($priority)
    {
        if ($priority !== null && $priority !== false) {
            add_filter('query', ['TGS_Acc_Events', 'on_query'], $priority);
        }
    }
}

/** Lỗi CSDL khi ghi bản sao; lock_conflict = deadlock (1213) / chờ khoá quá hạn (1205): chạy lại cả chứng từ được. */
final class TGS_POS_Mirror_DB_Exception extends RuntimeException
{
    public $lock_conflict = false;

    public static function from_wpdb($what)
    {
        global $wpdb;
        $msg = (string) ($wpdb->last_error ?: 'lỗi DB');
        $errno = (isset($wpdb->dbh) && $wpdb->dbh instanceof mysqli) ? (int) mysqli_errno($wpdb->dbh) : 0;
        $e = new self($what . ': ' . $msg);
        $e->lock_conflict = in_array($errno, [1205, 1213], true) || preg_match('/deadlock|lock wait timeout/i', $msg) === 1;
        return $e;
    }
}

TGS_POS_Ledger_Mirror::init();
