<?php
if (!defined('ABSPATH'))
    exit;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-theme-accent.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-ui-components.php';

/**
 * Common POS front layout wrapper
 * Usage:
 *   $page_title = 'POS Orders';
 *   $active_menu = 'orders'; // pos|dashboard|customers|expiring|orders|settings
 *   include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
 *   // put page content inside after calling tgs_pos_layout_header($page_title, $active_menu)
 */

if (!function_exists('tgs_pos_layout_header')) {
    function tgs_pos_layout_header($page_title = 'POS', $active_menu = 'pos')
    {
        /*
         * Vá cột thiếu của bảng phiếu ngay khi shop mở trang POS.
         *
         * `local_ledger_item` là bảng riêng từng shop, không thể bắt 650+ shop huỷ
         * kích hoạt rồi kích hoạt lại plugin để chạy migration. Sau lần đầu chỉ tốn
         * một lần đọc option — xem TGS_POS_Index_Helper::ensure_ledger_item_columns().
         */
        if (class_exists('TGS_POS_Index_Helper')) {
            TGS_POS_Index_Helper::ensure_ledger_item_columns();
        }

        wp_enqueue_style('tmdpos-tailwind', TMDPOS_PLUGIN_URL . 'assets/css/tailwind.min.css', [], '3');
        wp_enqueue_script('jquery');
?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>

        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html($page_title); ?></title>

            <?php
            /*
             * Trả tỉ lệ phóng về mốc mặc định. Đặt NGAY ĐÂY, trước mọi thẻ
             * <link>: nó phải chạy xong trước lần vẽ đầu tiên, không thì người
             * dùng thấy trang nảy một cái từ 150% về 100%.
             */
            require TMDPOS_PLUGIN_PATH . 'templates/front/partials/dat-ti-le-man.php';
            ?>

            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>">
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind-utilities.css'); ?>">
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-ui-system.css?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-ui-system.css')); ?>">
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-column-resizer.css?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-column-resizer.css')); ?>">
            <?php
            /*
             * Lớp điện thoại cho TẤT CẢ trang con.
             *
             * Layout này không đi qua hệ thống chủ đề của màn bán hàng (nó tự
             * phát <body> riêng, lại nằm trong iframe), nên theme-dien-thoai
             * không với tới đây. Đặt một file dùng chung ở đây thay vì rải CSS
             * vào từng trang. Nạp SAU pos-ui-system.css để đè được.
             */
            ?>
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-mobile-subpage.css?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-mobile-subpage.css')); ?>">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/alpine.min.js'); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-ui-system.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-ui-system.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-pagination.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-pagination.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-order-detail-modal.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-order-detail-modal.js')); ?>" defer></script>
            <script src="https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js" defer></script>
            <!-- Modal hoàn dùng chung: màn Đơn hàng và Sổ chăm sóc khách hàng cùng gọi -->
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-return-modal.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-return-modal.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-table-excel-tools.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-table-excel-tools.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-column-resizer.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-column-resizer.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-smart-grid.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-smart-grid.js')); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-tab-sync.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-tab-sync.js')); ?>"></script>
            <?php
            /*
             * Gắn nhãn cho từng ô bảng để bảng thành thẻ trên điện thoại.
             *
             * Nạp SAU pos-smart-grid.js: bảng nào do smart-grid dựng lại thì
             * phải có ô rồi mới gắn nhãn được. Cả hai đều `defer` nên chạy đúng
             * thứ tự khai ở đây.
             *
             * Phần bày nằm ở assets/css/pos-mobile-subpage.css (nạp phía trên).
             */
            ?>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-mobile-subpage.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-mobile-subpage.js')); ?>" defer></script>
            <?php
            /*
             * GOM SỰ KIỆN — nạp cho MỌI trang tiện ích.
             *
             * Trang tiện ích chạy trong iframe nên là document riêng, không với
             * sang được window.tgsPosActivity của màn bán hàng. Nạp ở layout
             * dùng chung thì Đơn hàng, Sổ CSKH, Gửi thuế… đều ghi nhận được
             * bằng cùng một cơ chế, không phải mỗi trang tự chế một kiểu.
             *
             * KHÔNG dùng defer: mấy màn này gọi tgsPosActivity ngay trong xử lý
             * bấm nút, mà nhân viên bấm được từ rất sớm. File chỉ khai vài hàm
             * rồi thôi, không chặn gì đáng kể.
             */
            ?>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-activity-beacon.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-activity-beacon.js')); ?>"></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-return-tax-preview.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-return-tax-preview.js')); ?>" defer></script>
            <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
            <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/vn.js"></script>
            <?php
            /*
             * Tên người đang đăng nhập, cho mọi trang con dùng chung.
             * Trang POS chính có `posTailwindConfig.cashierName`, nhưng các
             * trang con mở trong iframe là document riêng — không với sang
             * được. Phiếu hoàn cần ghi ai đứng hoàn, nên khai ở đây một lần.
             */
            $tgs_pos_common_user = wp_get_current_user();
            ?>
            <script>
                /*
                 * ESC TRONG IFRAME PHẢI ĐÓNG ĐƯỢC CẢ HỘP THOẠI BÊN NGOÀI.
                 *
                 * Trang chủ có bắt Esc, nhưng phím chỉ đến được document đang
                 * giữ con trỏ. Nhân viên bấm vào bảng một cái là từ đó Esc rơi
                 * hết vào iframe, trang ngoài không nghe thấy gì — nên có người
                 * bảo Esc đóng được, có người bảo không.
                 *
                 * Chỉ chuyển ra ngoài khi trang con KHÔNG còn hộp thoại nào mở:
                 * lúc đó Esc là của hộp thoại đó, đóng cả trang là cướp phím.
                 */
                document.addEventListener('keydown', function (event) {
                    if (event.key !== 'Escape' || event.defaultPrevented) return;
                    if (window.parent === window) return;

                    var busy = Array.prototype.some.call(
                        document.querySelectorAll('[id$="-modal"]'),
                        function (node) { return node.offsetParent !== null; }
                    );
                    if (busy) return;

                    window.parent.postMessage({ type: 'tgs_pos_close_page_modal' }, window.location.origin);
                });

                window.tgsPosCurrentUser = {
                    name: '<?php echo esc_js($tgs_pos_common_user->display_name); ?>',
                    login: '<?php echo esc_js($tgs_pos_common_user->user_login); ?>'
                };
            </script>
            <?php tgs_pos_render_theme_accent_bootstrap(); ?>
            <style>
                .pos-accent {
                    color: var(--pos-accent);
                }

                .pos-accent-bg {
                    background: var(--pos-accent);
                }

                body {
                    background-image: none !important;
                    background-color: #f8fafc !important;
                }
            </style>
            <?php tgs_pos_render_shared_ui_styles(); ?>
            <?php wp_head(); ?>
            <script>
                window.posCommonConfig = {
                    ajaxUrl: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
                    nonce: '<?php echo esc_js(wp_create_nonce('tmd_pos_nonce')); ?>',
                    blogId: <?php echo (int) get_current_blog_id(); ?>,
                    dashboardUrl: '<?php echo esc_js(home_url('pos-dashboard')); ?>',
                };

                window.posFormatLocalDate = function(date) {
                    var target = date instanceof Date ? date : new Date();
                    var year = target.getFullYear();
                    var month = String(target.getMonth() + 1).padStart(2, '0');
                    var day = String(target.getDate()).padStart(2, '0');
                    return year + '-' + month + '-' + day;
                };

                window.posGetTodayIso = function() {
                    return window.posFormatLocalDate(new Date());
                };

                window.posFormatDateTime = function(value) {
                    var text = String(value || '').trim();
                    var match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::\d{2})?)?/);
                    if (!match) return text || '-';
                    return match[3] + '/' + match[2] + '/' + match[1] + (match[4] ? ' ' + match[4] + ':' + match[5] : '');
                };

                window.posSetDateInputValue = function(inputOrId, value) {
                    var input = typeof inputOrId === 'string' ? document.getElementById(inputOrId) : inputOrId;
                    if (!input) {
                        return;
                    }

                    var normalizedValue = String(value || '').trim();
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(normalizedValue)) {
                        normalizedValue = window.posGetTodayIso();
                    }

                    if (input._flatpickr) {
                        input._flatpickr.setDate(normalizedValue, false, 'Y-m-d');
                    } else {
                        input.value = normalizedValue;
                    }
                };

                window.posRefreshTodayButtons = function(scope) {
                    var root = scope && scope.nodeType === 1 ? scope : document;
                    var today = window.posGetTodayIso();
                    root.querySelectorAll('[data-pos-date-filter-card="1"]').forEach(function(card) {
                        var startInput = document.getElementById(card.dataset.startId || '');
                        var endInput = document.getElementById(card.dataset.endId || '');
                        var resetButton = document.getElementById(card.dataset.resetId || '');
                        if (!startInput || !endInput || !resetButton) {
                            return;
                        }

                        var isTodayRange = startInput.value === today && endInput.value === today;
                        resetButton.classList.toggle('is-active', isTodayRange);
                        resetButton.setAttribute('aria-pressed', isTodayRange ? 'true' : 'false');
                    });
                };

                // Keep native date pickers in Vietnamese where browser supports it.
                document.documentElement.setAttribute('lang', 'vi');
                document.addEventListener('DOMContentLoaded', function() {
                    document.querySelectorAll('input[type="date"]').forEach(function(input) {
                        input.setAttribute('lang', 'vi');
                        input.setAttribute('data-date-locale', 'vi');
                    });

                    if (window.flatpickr) {
                        var viLocale = (window.flatpickr.l10ns && (window.flatpickr.l10ns.vn || window.flatpickr.l10ns.vi))
                            ? (window.flatpickr.l10ns.vn || window.flatpickr.l10ns.vi)
                            : 'vn';

                        document.querySelectorAll('input[data-date-locale="vi"]').forEach(function(input) {
                            if (input.dataset.fpBound === '1') {
                                return;
                            }

                            window.flatpickr(input, {
                                locale: viLocale,
                                dateFormat: 'Y-m-d',
                                altInput: true,
                                altFormat: 'd/m/Y',
                                allowInput: false,
                                disableMobile: true,
                                onReady: function(selectedDates, dateStr, instance) {
                                    if (!instance.calendarContainer || instance.calendarContainer.querySelector('.pos-flatpickr-today')) {
                                        return;
                                    }

                                    var footer = document.createElement('div');
                                    footer.className = 'pos-flatpickr-footer';
                                    var todayButton = document.createElement('button');
                                    todayButton.type = 'button';
                                    todayButton.className = 'pos-flatpickr-today';
                                    todayButton.textContent = 'Hôm nay';
                                    todayButton.addEventListener('click', function(event) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                        instance.setDate(window.posGetTodayIso(), true, 'Y-m-d');
                                        instance.close();
                                    });
                                    footer.appendChild(todayButton);
                                    instance.calendarContainer.appendChild(footer);
                                },
                                onChange: function() {
                                    window.posRefreshTodayButtons();
                                },
                            });

                            input.dataset.fpBound = '1';
                        });
                    }

                    document.querySelectorAll('[data-pos-date-filter-card="1"]').forEach(function(card) {
                        var startInput = document.getElementById(card.dataset.startId || '');
                        var endInput = document.getElementById(card.dataset.endId || '');
                        [startInput, endInput].forEach(function(input) {
                            if (!input) {
                                return;
                            }

                            ['change', 'input'].forEach(function(eventName) {
                                input.addEventListener(eventName, function() {
                                    window.posRefreshTodayButtons(card);
                                });
                            });
                        });
                    });

                    window.posRefreshTodayButtons();
                });
            </script>
    <?php
    /*
     * Luật "khách lẻ ⇒ Bán cho người tiêu dùng" nằm ở MỘT file duy nhất,
     * dùng chung với bill in ở quầy và trang tra cứu hoá đơn của khách.
     * Phải khớp với TGS_Viettel_Invoice_Flow_Service::is_retail_buyer() bên PHP.
     */
    ?>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/tgs-retail-buyer.js?v=' . filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/tgs-retail-buyer.js')); ?>"></script>
        </head>

        <body class="pos-ui-v2 bg-blue-gray-50<?php echo (isset($_GET['compact_embed']) && (string) $_GET['compact_embed'] === '1') ? ' pos-compact-embed' : ''; ?>">
            <div class="flex h-screen">
                <div class="flex-1 overflow-y-auto p-0">
                <?php
            }
        }

        if (!function_exists('tgs_pos_layout_footer')) {
            function tgs_pos_layout_footer()
            {
                ?>
                </div>
            </div>
            <?php
                /*
                 * Modal đổi mật khẩu — tự chứa, gọi bằng TGSChangePassword.open().
                 * Đặt CUỐI <body>, không đặt trong <head>: trình duyệt đẩy markup
                 * ra khỏi head, modal sẽ nằm ở chỗ không ai lường được.
                 */
                include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-change-password-modal.php';
                wp_footer();
            ?>
        </body>

        </html>
<?php
            }
        }
