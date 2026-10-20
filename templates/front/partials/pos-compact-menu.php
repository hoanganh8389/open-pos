<?php
/**
 * THANH MENU CHỨC NĂNG CỦA MÀN BÁN HÀNG.
 *
 * Tách ra một file vì hai chỗ cùng dùng:
 *
 *   1. Màn bán hàng của máy bàn (bảng nhiều cột)
 *   2. "Chế độ bán hàng có hình ảnh" khi chạy trên máy bàn
 *
 * Menu này được xếp nhóm và đặt tên theo việc mà người bán quầy thật sự cần —
 * chép tay thành hai bản thì sớm muộn thêm mục ở một bên, quên bên kia.
 *
 * ── HAI BIẾN PHẢI CÓ SẴN TRƯỚC KHI include ────────────────────────────────
 *
 *   $tgs_account_html  markup thẻ nhân viên (partials/pos-compact-account.php)
 *   $tgs_touch_theme   true thì KHÔNG in thẻ nhân viên vào trong menu — giao
 *                      diện đó đã in nó ở hàng đầu trang rồi
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

$tgs_account_html = isset($tgs_account_html) ? $tgs_account_html : '';
$tgs_touch_theme  = isset($tgs_touch_theme) ? (bool) $tgs_touch_theme : false;
?>
                        <div class="pos-compact-menu">
                            <?php
                            $compact_sidebar_groups = function_exists('tgs_pos_get_sidebar_items') ? tgs_pos_get_sidebar_items() : [];
                            $compact_menu_groups = [
                                'overview' => ['label' => 'Tổng quan', 'icon' => 'chart', 'items' => []],
                                'warehouse' => ['label' => 'Đề nghị · Chuyển kho · Xuất điều chỉnh', 'header' => 'Chuyển kho', 'icon' => 'swap', 'items' => []],
                                'fund' => ['label' => 'Quỹ - Ngân hàng', 'icon' => 'safe', 'items' => []],
                                'reports' => ['label' => 'Báo cáo', 'icon' => 'chart', 'items' => []],
                                'settings' => ['label' => 'Thiết lập', 'icon' => 'settings', 'items' => []],
                            ];
                            $compact_menu_group_keys = [
                                'dashboard' => 'overview',
                                // "Nhật ký hoạt động" + "Giao diện bán hàng" chuyển vào Thiết lập
                                // (trước là nút riêng ngoài thanh menu).
                                'activity_log' => 'settings',
                                'shop_theme' => 'settings',
                                'training' => 'overview',
                                // Gộp 3 mục của "Bán hàng" (Đơn hàng/Khách hàng/Hoàn hàng)
                                // vào "Tổng quan" — nhóm "Bán hàng" đã bỏ khỏi thanh menu.
                                'orders' => 'overview',
                                'customers' => 'overview',
                                'return_history' => 'overview',
                                'internal_transfers' => 'warehouse',
                                'transfer_log' => 'warehouse',
                                'transfer_request' => 'warehouse',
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
                                // "Chính sách bán hàng" + "Kiểm tra gửi thuế" chuyển sang menu Báo cáo
                                // (xếp khối bên dưới: chính sách -> Bán hàng, gửi thuế -> Quỹ - Ngân hàng)
                                'selling_policies' => 'reports',
                                'qr_config' => 'settings',
                                'viettel_tax' => 'reports',
                                /*
                                 * Bảng này là DANH SÁCH TRẮNG: khoá nào không có
                                 * ở đây thì mục đó bị bỏ khỏi menu gọn, im lặng
                                 * (xem vòng lặp dựng nhóm bên dưới). Thêm mục mới
                                 * vào pos-sidebar.php mà quên khai ở đây là mục đó
                                 * không bao giờ hiện, và không có lỗi nào báo.
                                 */
                                // 'touch_mode' (Chế độ bán hàng có hình ảnh) tạm ẩn khỏi menu —
                                // để dành phát triển sau. Bỏ khỏi whitelist là nó không hiện.
                                /*
                                 * "Cài đặt" (trang pos-settings.php — màu chủ đạo,
                                 * quét camera, thông tin hóa đơn, danh mục hiển thị…)
                                 * nằm trong sidebar nhưng trước đây không khai ở đây
                                 * nên bị bộ lọc bỏ im lặng khỏi menu gọn. Mở trong
                                 * hộp thoại như mọi trang con khác của "Thiết lập".
                                 */
                                'settings' => 'settings',
                            ];
                            /*
                             * CHIA CỘT (mega-menu) cho vài nhóm nhiều mục — mỗi tiểu mục là 1 CỘT
                             * có tiêu đề, giàn ngang cho rành mạch (giống menu HTsoft):
                             *   'reports' -> Kho / Bán hàng / Khách hàng / Quỹ - Ngân hàng
                             *   'fund'    -> Ngân hàng / Quỹ tiền mặt
                             * 'labels' = thứ tự + tên cột; 'of' = khoá mục -> cột. Mục chưa khai rơi "Khác".
                             */
                            $menu_subgroups = [
                                'reports' => [
                                    'labels' => [
                                        'kho'        => 'Kho',
                                        'ban_hang'   => 'Bán hàng',
                                        'khach_hang' => 'Khách hàng',
                                        'thue'       => 'Thuế',
                                    ],
                                    'of' => [
                                        'stock_report'            => 'kho',
                                        'stock_ledger'            => 'kho',
                                        'stock_card'              => 'kho',
                                        'internal_transfer_report'=> 'kho',
                                        'sales_report'            => 'ban_hang',
                                        'sales_summary'           => 'ban_hang',
                                        'sales_collection_report' => 'ban_hang',
                                        'category_sales_report'   => 'ban_hang',
                                        'daily_sales_report'      => 'ban_hang',
                                        'selling_policies'        => 'ban_hang',
                                        'vtb_transactions'        => 'ban_hang',
                                        'cskh_log'                => 'khach_hang',
                                        'customer_lookup'         => 'khach_hang',
                                        'viettel_tax'             => 'thue',
                                    ],
                                ],
                                'fund' => [
                                    'labels' => [
                                        'tien_mat'  => 'Quỹ tiền mặt',
                                        'ngan_hang' => 'Ngân hàng',
                                    ],
                                    'of' => [
                                        'money_transfer' => 'ngan_hang', // Chuyển quỹ (nộp ngân hàng)
                                        'cash_fund'      => 'tien_mat',  // Quản lý quỹ (sổ quỹ két)
                                    ],
                                ],
                            ];
                            /*
                             * Đẩy thẳng ra thanh trên cùng, không nằm trong menu con.
                             *
                             * Chỉ dành cho thứ cần người dùng NHÌN THẤY LÀ CÓ, chứ không
                             * phải thứ hay dùng — hay dùng thì nằm trong nhóm cũng tìm ra.
                             * Giao diện bán hàng là tính năng mới: chôn trong menu con
                             * thì không ai biết là có thứ đó để chọn.
                             */
                            // Không còn nút nào đẩy riêng ra thanh: "Giao diện bán hàng" và
                            // "Nhật ký hoạt động" đã chuyển vào dropdown Thiết lập.
                            $compact_promoted_keys = [];

                            // Đổi tên HIỂN THỊ một số mục CHỈ trong menu gọn POS (tên gốc ở
                            // sidebar giữ nguyên).
                            $compact_label_overrides = [
                                'internal_transfers' => 'Phiếu chuyển kho',
                                'transfer_log'       => 'Nhật ký thay đổi',
                                'transfer_request'   => 'Đề nghị chuyển kho',
                                'adjustment_export'  => 'Phiếu xuất điều chỉnh',
                            ];

                            // Nút tô nổi bật cho tới khi site này mở xem một lần
                            $compact_theme_is_new = class_exists('TGS_POS_Shop_Theme')
                                && !TGS_POS_Shop_Theme::has_been_seen();
                            $compact_promoted_items = [];
                            foreach ($compact_sidebar_groups as $sidebar_group) {
                                foreach (($sidebar_group['items'] ?? []) as $item) {
                                    $item_key = $item['key'] ?? '';
                                    if (in_array($item_key, $compact_promoted_keys, true)) {
                                        $compact_promoted_items[] = $item;
                                        continue;
                                    }
                                    if (in_array($item_key, ['pos', 'expiring'], true) || !isset($compact_menu_group_keys[$item_key])) {
                                        continue;
                                    }
                                    if (isset($compact_label_overrides[$item_key])) {
                                        $item['label'] = $compact_label_overrides[$item_key];
                                    }
                                    // Bỏ chấm nháy vàng "mới" ở nhóm Quỹ - Ngân hàng (không cần nữa)
                                    if ($compact_menu_group_keys[$item_key] === 'fund') {
                                        unset($item['highlight']);
                                    }
                                    $compact_menu_groups[$compact_menu_group_keys[$item_key]]['items'][] = $item;
                                }
                            }
                            foreach ($compact_menu_groups as $compact_group_key => $compact_group) :
                                if (empty($compact_group['items'])) {
                                    continue;
                                }
                                // Mục con nằm trong nhóm đang đóng thì không ai thấy nó nhấp
                                // nháy — nên nhóm cha phải đeo chấm báo có tính năng mới.
                                $compact_group_highlight = false;
                                foreach ($compact_group['items'] as $compact_group_item) {
                                    if (!empty($compact_group_item['highlight'])) {
                                        $compact_group_highlight = true;
                                        break;
                                    }
                                }

                                // Nhóm có cấu hình chia cột (reports/fund): mỗi tiểu mục -> 1 CỘT có
                                // tiêu đề (mega-menu giàn ngang); nhóm khác giữ danh sách phẳng.
                                $compact_render_items = $compact_group['items'];
                                $compact_is_mega = isset($menu_subgroups[$compact_group_key]);
                                if ($compact_is_mega) {
                                    $sub_cfg = $menu_subgroups[$compact_group_key];
                                    $compact_render_items = [];
                                    $seen_keys = [];
                                    foreach ($sub_cfg['labels'] as $sub_key => $sub_label) {
                                        $sub_items = [];
                                        foreach ($compact_group['items'] as $ri) {
                                            if (($sub_cfg['of'][$ri['key'] ?? ''] ?? '') === $sub_key) {
                                                $sub_items[] = $ri;
                                                $seen_keys[$ri['key'] ?? ''] = true;
                                            }
                                        }
                                        if (!$sub_items) {
                                            continue;
                                        }
                                        $compact_render_items[] = ['__subhead__' => $sub_label];
                                        foreach ($sub_items as $si) {
                                            $compact_render_items[] = $si;
                                        }
                                    }
                                    $leftover = [];
                                    foreach ($compact_group['items'] as $ri) {
                                        if (empty($seen_keys[$ri['key'] ?? ''])) {
                                            $leftover[] = $ri;
                                        }
                                    }
                                    if ($leftover) {
                                        $compact_render_items[] = ['__subhead__' => 'Khác'];
                                        foreach ($leftover as $li) {
                                            $compact_render_items[] = $li;
                                        }
                                    }
                                    if (!$compact_render_items) { // không khớp tiểu mục -> phẳng
                                        $compact_render_items = $compact_group['items'];
                                        $compact_is_mega = false;
                                    }
                                }
                                // Dropdown 1 cột (không mega): chèn header màu mang tên nhóm ở đầu
                                // cho đồng bộ với mega (mỗi menu có một "khối" tiêu đề rõ ràng).
                                if (!$compact_is_mega) {
                                    $compact_head_label = $compact_group['header'] ?? $compact_group['label'];
                                    array_unshift($compact_render_items, ['__subhead__' => $compact_head_label]);
                                }
                                // Đếm số CỘT (mỗi __subhead__ = 1 cột) để CSS tính bề rộng
                                // panel theo công thức, không phụ thuộc intrinsic-sizing (hay tràn).
                                $compact_mega_cols = 0;
                                if ($compact_is_mega) {
                                    foreach ($compact_render_items as $__ri) {
                                        if (isset($__ri['__subhead__'])) {
                                            $compact_mega_cols++;
                                        }
                                    }
                                }
                            ?>
                            <div class="pos-compact-menu__group" data-compact-menu-group="<?php echo esc_attr($compact_group_key); ?>">
                                <button type="button" class="pos-compact-menu__btn pos-compact-menu__group-toggle<?php echo $compact_group_highlight ? ' has-highlight' : ''; ?>"
                                    aria-expanded="false">
                                    <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <?php echo tgs_pos_render_sidebar_icon($compact_group['icon']); ?>
                                    </svg>
                                    <span><?php echo esc_html($compact_group['label']); ?></span>
                                </button>
                                <div class="pos-compact-menu__group-items<?php echo $compact_is_mega ? ' pos-compact-menu__group-items--mega' : ''; ?>"<?php echo $compact_is_mega ? ' style="--mega-cols:' . intval($compact_mega_cols) . ';"' : ''; ?>>
                                    <?php $compact_col_open = false; ?>
                                    <?php foreach ($compact_render_items as $compact_item_index => $item) : ?>
                                        <?php if (isset($item['__subhead__'])) : ?>
                                            <?php if ($compact_is_mega && $compact_col_open) : ?></div><?php endif; ?>
                                            <?php if ($compact_is_mega) : ?><div class="pos-compact-menu__col"><?php $compact_col_open = true; ?><?php endif; ?>
                                            <div class="pos-compact-menu__subhead"><?php echo esc_html($item['__subhead__']); ?></div>
                                            <?php continue; ?>
                                        <?php endif; ?>
                                        <?php
                                        /*
                                         * Mặc định mọi mục menu mở trang con trong hộp thoại.
                                         *
                                         * Mục khai 'navigate' => true thì ĐIỀU HƯỚNG THẬT: nó đổi
                                         * một cấu hình rồi quay về màn bán hàng, mở trong hộp thoại
                                         * sẽ thành màn bán hàng lồng trong màn bán hàng.
                                         */
                                        $compact_navigate = !empty($item['navigate']);
                                        ?>
                                    <?php if ($compact_navigate) : ?>
                                    <a href="<?php echo esc_url($item['url'] ?? '#'); ?>"
                                        class="pos-compact-menu__btn pos-compact-menu__btn--child<?php echo !empty($item['highlight']) ? ' is-highlight' : ''; ?>"
                                        style="--pos-menu-item-index: <?php echo intval($compact_item_index); ?>;">
                                        <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <?php echo tgs_pos_render_sidebar_icon($item['icon'] ?? ''); ?>
                                        </svg>
                                        <span><?php echo esc_html($item['label'] ?? ''); ?></span>
                                    </a>
                                    <?php else : ?>
                                    <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--child<?php echo !empty($item['highlight']) ? ' is-highlight' : ''; ?>" data-compact-page-trigger="1"
                                        style="--pos-menu-item-index: <?php echo intval($compact_item_index); ?>;"
                                        data-modal-title="<?php echo esc_attr($item['label'] ?? ''); ?>"
                                        data-modal-url="<?php echo esc_url($item['url'] ?? '#'); ?>">
                                        <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <?php echo tgs_pos_render_sidebar_icon($item['icon'] ?? ''); ?>
                                        </svg>
                                        <span><?php echo esc_html($item['label'] ?? ''); ?></span>
                                    </button>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if ($compact_is_mega && $compact_col_open) : ?></div><?php endif; ?>
                                </div>
                            </div>
                            <?php
                            endforeach;
                            ?>
                            <?php foreach ($compact_promoted_items as $promoted_item) : ?>
                            <button type="button"
                                class="pos-compact-menu__btn pos-compact-menu__btn--promoted pos-compact-menu__btn--promoted-<?php echo esc_attr(sanitize_html_class($promoted_item['key'] ?? '')); ?><?php echo (($promoted_item['key'] ?? '') === 'shop_theme' && $compact_theme_is_new) ? ' is-new' : ''; ?>"
                                data-compact-page-trigger="1"
                                data-modal-title="<?php echo esc_attr($promoted_item['label'] ?? ''); ?>"
                                data-modal-url="<?php echo esc_url($promoted_item['url'] ?? '#'); ?>">
                                <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <?php echo tgs_pos_render_sidebar_icon($promoted_item['icon'] ?? ''); ?>
                                </svg>
                                <span><?php echo esc_html($promoted_item['label'] ?? ''); ?></span>
                            </button>
                            <?php endforeach; ?>
                            <!--
                                NÚT ĐIỀU CHỈNH TỒN — CHỈ DÀNH CHO NGƯỜI TEST.

                                Cố ý thu về một ô vuông nhỏ, xám, không chữ: người
                                test biết nó ở đâu là đủ, còn nhân viên đứng quầy
                                thì không có lý do gì phải nhìn thấy một nút "điều
                                chỉnh tồn kho" giữa thanh menu. Bấm vào vẫn phải
                                nhập mật khẩu mới tạo được phiếu.

                                CHỈ HIỆN ở máy test (WP_ENVIRONMENT_TYPE = local /
                                development / staging): shop thật mà nghịch tồn kho
                                test rất nguy hiểm. Bật tay: filter
                                'tgs_pos_show_fake_stock_button'.
                            -->
                            <?php if (apply_filters('tgs_pos_show_fake_stock_button', wp_get_environment_type() !== 'production')) : ?>
                            <button type="button" x-on:click="openFakeStockModal()"
                                class="pos-compact-menu__btn pos-compact-menu__btn--tester"
                                aria-label="Điều chỉnh tồn kho (test)"
                                title="Điều chỉnh tồn kho (test) — cần mật khẩu">
                                <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M12 4.75v14.5M4.75 12h14.5" />
                                </svg>
                            </button>
                            <?php endif; ?>
                            <!--
                                MỘT LỐI VÀO CHO MỌI VIỆC THUỘC VỀ TÀI KHOẢN.

                                Trước đây "Đăng xuất" là một nút riêng nằm chình ình
                                cuối thanh menu, còn tên nhân viên thì ở tận panel
                                khách hàng phía dưới — hai thứ cùng trả lời một câu
                                ("mình đang là ai") mà nằm hai đầu màn hình.

                                Nay gộp: bấm vào tên nhân viên thì đổ xuống Đổi mật
                                khẩu / Đăng xuất. Thanh menu bớt một nút, và chỗ tìm
                                cũng là chỗ người ta quen tìm.

                                Dùng LẠI đúng cơ chế dropdown của các nhóm menu bên
                                trái (.pos-compact-menu__group + __group-toggle) nên
                                được sẵn: đóng khi bấm ra ngoài, đóng khi bấm Esc,
                                mở nhóm này thì nhóm kia tự đóng.
                            -->
<?php
                            /*
                             * THẺ NHÂN VIÊN: in ở đâu tuỳ giao diện.
                             *
                             * Bản PC in ngay tại đây — cuối thanh menu, ghim góc phải trên.
                             * Bản điện thoại thì menu nằm trong khối gập, mà thẻ nhân viên là
                             * thứ phải THẤY NGAY (biết đang đăng nhập bằng ai) và BẤM ĐƯỢC NGAY
                             * (đổi mật khẩu, đăng xuất) — chôn trong khối gập là mỗi lần dùng
                             * phải mở menu ra.
                             *
                             * Nên với giao diện điện thoại, khối này được in ở hàng đầu trang,
                             * cạnh logo. Markup y hệt nhau, chỉ khác chỗ in.
                             */
                            if (!$tgs_touch_theme) {
                                echo $tgs_account_html;
                            }
                            ?>
                        </div>
