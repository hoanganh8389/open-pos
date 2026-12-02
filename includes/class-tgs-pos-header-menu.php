<?php
/**
 * [2026-11-25 Võ Hoàng] Mô hình thanh menu chức năng của màn bán (đóng góp).
 *
 * Một nơi dựng danh sách nhóm menu — nhóm, tiểu mục (cột mega-menu), mục, nhãn đổi riêng cho menu gọn, chấm "mới" — từ
 * tgs_pos_get_sidebar_items() (partials/pos-sidebar.php: công tắc quỹ, sổ quỹ két, chế độ có hình ảnh…). Hai chỗ dùng chung:
 *   - partials/pos-compact-menu.php (POS cũ, mọi shop tgs_pos_engine=legacy) in HTML từ model();
 *   - TGS_POS_React_Shell (máy bán React) gửi to_json() trong window.__POS_BOOT__.header, React dựng menu từ đó.
 * Cùng một hàm nên menu hai bên luôn cùng mục, cùng thứ tự, cùng nhãn. Chỉ đọc — không ghi gì.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Header_Menu
{
    /** Nhóm trên thanh menu, theo thứ tự in. */
    private static function base_groups()
    {
        return [
            'overview' => ['label' => 'Tổng quan', 'icon' => 'chart', 'items' => []],
            'warehouse' => ['label' => 'Đề nghị · Chuyển kho · Xuất điều chỉnh', 'header' => 'Chuyển kho', 'icon' => 'swap', 'items' => []],
            'fund' => ['label' => 'Quỹ - Ngân hàng', 'icon' => 'safe', 'items' => []],
            'reports' => ['label' => 'Báo cáo', 'icon' => 'chart', 'items' => []],
            'settings' => ['label' => 'Thiết lập', 'icon' => 'settings', 'items' => []],
        ];
    }

    /**
     * Khoá mục → nhóm. Bảng này là DANH SÁCH TRẮNG: khoá nào không có ở đây thì mục đó bị bỏ khỏi menu gọn, im lặng. Thêm mục
     * mới vào pos-sidebar.php mà quên khai ở đây là mục đó không bao giờ hiện, và không có lỗi nào báo.
     * 'touch_mode' (Chế độ bán hàng có hình ảnh) tạm ẩn khỏi menu — để dành phát triển sau.
     */
    const GROUP_OF = [
        'dashboard' => 'overview',
        // "Nhật ký hoạt động" + "Giao diện bán hàng" chuyển vào Thiết lập (trước là nút riêng ngoài thanh menu).
        'activity_log' => 'settings',
        'shop_theme' => 'settings',
        'training' => 'overview',
        // Gộp 3 mục của "Bán hàng" (Đơn hàng/Khách hàng/Hoàn hàng) vào "Tổng quan" — nhóm "Bán hàng" đã bỏ khỏi thanh menu.
        'orders' => 'overview',
        // [2026-11-30 10:26 AM Võ Hoàng] NGHIEM-THU — NT-BH-073: mục "Đơn giao" (chỉ có màn React) vào nhóm Tổng quan, cạnh Đơn hàng (đóng góp)
        'delivery_orders' => 'overview',
        'customers' => 'overview',
        'return_history' => 'overview',
        'internal_transfers' => 'warehouse',
        'transfer_log' => 'warehouse',
        'cash_fund' => 'fund',
        'money_transfer' => 'fund',
        'adjustment_export' => 'warehouse',
        'stock_report' => 'reports',
        'stock_ledger' => 'reports',
        'stock_card' => 'reports',
        'internal_transfer_report' => 'reports',
        'cskh_log' => 'reports',
        'customer_lookup' => 'reports',
        'sales_report' => 'reports',
        'sales_summary' => 'reports',
        'sales_collection_report' => 'reports',
        'category_sales_report' => 'reports',
        'daily_sales_report' => 'reports',
        'vtb_transactions' => 'reports',
        'stock_max_existing' => 'settings',
        'stock_max_new' => 'settings',
        'shelf_layout' => 'settings',
        // "Chính sách bán hàng" + "Kiểm tra gửi thuế" chuyển sang menu Báo cáo.
        'selling_policies' => 'reports',
        'qr_config' => 'settings',
        'viettel_tax' => 'reports',
        // "Cài đặt" (pos-settings.php) — mở trong hộp thoại như mọi trang con khác của "Thiết lập".
        'settings' => 'settings',
    ];

    /**
     * CHIA CỘT (mega-menu) cho vài nhóm nhiều mục — mỗi tiểu mục là 1 CỘT có tiêu đề. 'labels' = thứ tự + tên cột; 'of' = khoá
     * mục → cột. Mục chưa khai rơi "Khác".
     */
    const SUBGROUPS = [
        'reports' => [
            'labels' => ['kho' => 'Kho', 'ban_hang' => 'Bán hàng', 'khach_hang' => 'Khách hàng', 'thue' => 'Thuế'],
            'of' => [
                'stock_report' => 'kho',
                'stock_ledger' => 'kho',
                'stock_card' => 'kho',
                'internal_transfer_report' => 'kho',
                'sales_report' => 'ban_hang',
                'sales_summary' => 'ban_hang',
                'sales_collection_report' => 'ban_hang',
                'category_sales_report' => 'ban_hang',
                'daily_sales_report' => 'ban_hang',
                'selling_policies' => 'ban_hang',
                'vtb_transactions' => 'ban_hang',
                'cskh_log' => 'khach_hang',
                'customer_lookup' => 'khach_hang',
                'viettel_tax' => 'thue',
            ],
        ],
        'fund' => [
            'labels' => ['tien_mat' => 'Quỹ tiền mặt', 'ngan_hang' => 'Ngân hàng'],
            'of' => [
                'money_transfer' => 'ngan_hang', // Chuyển quỹ (nộp ngân hàng)
                'cash_fund' => 'tien_mat',       // Quản lý quỹ (sổ quỹ két)
            ],
        ],
    ];

    /**
     * Đẩy thẳng ra thanh trên cùng, không nằm trong menu con — chỉ cho thứ cần người dùng NHÌN THẤY LÀ CÓ. Hiện không còn mục
     * nào ("Giao diện bán hàng", "Nhật ký hoạt động" đã vào dropdown Thiết lập).
     */
    const PROMOTED_KEYS = [];

    /** Tên HIỂN THỊ riêng trong menu gọn POS (tên gốc ở sidebar giữ nguyên). */
    const LABEL_OVERRIDES = [
        // [2026-12-02 Võ Hoàng] gộp Phiếu chuyển kho + Đề nghị chuyển kho; đổi tên "Chuyển kho" → "Phiếu chuyển kho" (đóng góp)
        'internal_transfers' => 'Phiếu chuyển kho',
        'adjustment_export' => 'Phiếu xuất điều chỉnh',
        'transfer_log' => 'Nhật ký thay đổi',
    ];

    /**
     * Mô hình menu như partial pos-compact-menu.php in: mỗi nhóm có 'items' = danh sách in theo thứ tự, phần tử
     * ['__subhead__' => tên] là tiêu đề cột / khối; 'mega' (chia cột), 'cols' (số cột), 'highlight' (nhóm đeo chấm "mới").
     *
     * @return array{groups: array<string, array>, promoted: array<int, array>}
     */
    public static function model()
    {
        $sidebar_groups = function_exists('tgs_pos_get_sidebar_items') ? tgs_pos_get_sidebar_items() : [];
        $groups = self::base_groups();
        $promoted = [];
        foreach ($sidebar_groups as $sidebar_group) {
            foreach (($sidebar_group['items'] ?? []) as $item) {
                $key = $item['key'] ?? '';
                if (in_array($key, self::PROMOTED_KEYS, true)) {
                    $promoted[] = $item;
                    continue;
                }
                if (in_array($key, ['pos', 'expiring'], true) || !isset(self::GROUP_OF[$key])) {
                    continue;
                }
                if (isset(self::LABEL_OVERRIDES[$key])) {
                    $item['label'] = self::LABEL_OVERRIDES[$key];
                }
                // Bỏ chấm nháy vàng "mới" ở nhóm Quỹ - Ngân hàng (không cần nữa)
                if (self::GROUP_OF[$key] === 'fund') {
                    unset($item['highlight']);
                }
                $groups[self::GROUP_OF[$key]]['items'][] = $item;
            }
        }

        $out = [];
        foreach ($groups as $group_key => $group) {
            if (empty($group['items'])) {
                continue;
            }
            // Mục con nằm trong nhóm đang đóng thì không ai thấy nó nhấp nháy — nên nhóm cha phải đeo chấm báo có tính năng mới.
            $highlight = false;
            foreach ($group['items'] as $gi) {
                if (!empty($gi['highlight'])) {
                    $highlight = true;
                    break;
                }
            }

            $render = $group['items'];
            $mega = isset(self::SUBGROUPS[$group_key]);
            if ($mega) {
                $cfg = self::SUBGROUPS[$group_key];
                $render = [];
                $seen = [];
                foreach ($cfg['labels'] as $sub_key => $sub_label) {
                    $sub_items = [];
                    foreach ($group['items'] as $ri) {
                        if (($cfg['of'][$ri['key'] ?? ''] ?? '') === $sub_key) {
                            $sub_items[] = $ri;
                            $seen[$ri['key'] ?? ''] = true;
                        }
                    }
                    if (!$sub_items) {
                        continue;
                    }
                    $render[] = ['__subhead__' => $sub_label];
                    foreach ($sub_items as $si) {
                        $render[] = $si;
                    }
                }
                $leftover = [];
                foreach ($group['items'] as $ri) {
                    if (empty($seen[$ri['key'] ?? ''])) {
                        $leftover[] = $ri;
                    }
                }
                if ($leftover) {
                    $render[] = ['__subhead__' => 'Khác'];
                    foreach ($leftover as $li) {
                        $render[] = $li;
                    }
                }
                if (!$render) { // không khớp tiểu mục -> phẳng
                    $render = $group['items'];
                    $mega = false;
                }
            }
            // Dropdown 1 cột (không mega): chèn header mang tên nhóm ở đầu cho đồng bộ với mega.
            if (!$mega) {
                array_unshift($render, ['__subhead__' => $group['header'] ?? $group['label']]);
            }
            $cols = 0;
            if ($mega) {
                foreach ($render as $ri) {
                    if (isset($ri['__subhead__'])) {
                        $cols++;
                    }
                }
            }
            $out[$group_key] = [
                'label' => $group['label'],
                'icon' => $group['icon'],
                'highlight' => $highlight,
                'mega' => $mega,
                'cols' => $cols,
                'items' => $render,
            ];
        }
        return ['groups' => $out, 'promoted' => $promoted];
    }

    /** Một mục cho React: url như partial in, thứ tự trong khối (biến CSS --pos-menu-item-index). */
    private static function item_json(array $item, $index)
    {
        return [
            'key' => (string) ($item['key'] ?? ''),
            'label' => (string) ($item['label'] ?? ''),
            // Như partial in esc_url(...) vào thuộc tính (trình duyệt giải mã &#038;) — ở đây bản không mã hoá thực thể.
            'url' => esc_url_raw((string) ($item['url'] ?? '#')),
            'icon' => (string) ($item['icon'] ?? ''),
            'highlight' => !empty($item['highlight']),
            // 'navigate' => true: điều hướng thật (đổi cấu hình rồi về màn bán), không mở thành tab.
            'navigate' => !empty($item['navigate']),
            'index' => (int) $index,
        ];
    }

    /**
     * Menu cho máy bán React: nhóm → khối (tiêu đề cột) → mục, cùng thứ tự / nhãn / url partial in.
     *
     * @return array{groups: array<int, array>, promoted: array<int, array>}
     */
    public static function to_json()
    {
        $model = self::model();
        $groups = [];
        foreach ($model['groups'] as $key => $g) {
            $sections = [];
            foreach ($g['items'] as $index => $item) {
                if (isset($item['__subhead__'])) {
                    $sections[] = ['title' => (string) $item['__subhead__'], 'items' => []];
                    continue;
                }
                if (!$sections) {
                    $sections[] = ['title' => '', 'items' => []];
                }
                $sections[count($sections) - 1]['items'][] = self::item_json($item, $index);
            }
            $groups[] = [
                'key' => (string) $key,
                'label' => (string) $g['label'],
                'icon' => (string) $g['icon'],
                'highlight' => (bool) $g['highlight'],
                'mega' => (bool) $g['mega'],
                'cols' => (int) $g['cols'],
                'sections' => $sections,
            ];
        }
        $promoted = [];
        foreach ($model['promoted'] as $i => $item) {
            $promoted[] = self::item_json($item, $i);
        }
        return ['groups' => $groups, 'promoted' => $promoted];
    }
}
