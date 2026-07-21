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
        wp_enqueue_style('tmdpos-tailwind', TMDPOS_PLUGIN_URL . 'assets/css/tailwind.min.css', [], '3');
        wp_enqueue_script('jquery');
?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>

        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html($page_title); ?></title>
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>">
            <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind-utilities.css'); ?>">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/alpine.min.js'); ?>" defer></script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-table-excel-tools.js'); ?>" defer></script>
            <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
            <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/vn.js"></script>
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

                // Keep native date pickers in Vietnamese where browser supports it.
                document.documentElement.setAttribute('lang', 'vi');
                document.addEventListener('DOMContentLoaded', function() {
                    document.querySelectorAll('input[type="date"]').forEach(function(input) {
                        input.setAttribute('lang', 'vi');
                        input.setAttribute('data-date-locale', 'vi');
                    });

                    if (!window.flatpickr) {
                        return;
                    }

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
                        });

                        input.dataset.fpBound = '1';
                    });
                });
            </script>
        </head>

        <body class="bg-blue-gray-50">
            <div class="flex h-screen">
                <?php tgs_pos_render_sidebar($active_menu); ?>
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
            <?php wp_footer(); ?>
        </body>

        </html>
<?php
            }
        }
