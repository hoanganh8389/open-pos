<?php
if (!defined('ABSPATH'))
    exit;

/**
 * Common POS front layout wrapper
 * Usage:
 *   $page_title = 'POS Orders';
 *   $active_menu = 'orders'; // pos|customers|expiring|orders|settings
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
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/alpine.min.js'); ?>" defer></script>
            <style>
                :root {
                    --pos-accent: #2B5BA8;
                }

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
            <?php wp_head(); ?>
            <script>
                window.posCommonConfig = {
                    ajaxUrl: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
                    nonce: '<?php echo esc_js(wp_create_nonce('tmd_pos_nonce')); ?>',
                };
            </script>
            <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-dashboard.js'); ?>"></script>
        </head>

        <body class="bg-blue-gray-50">
            <script>
                (function() {
                    const c = localStorage.getItem('tgs_pos_theme_color') || '#2B5BA8';
                    document.documentElement.style.setProperty('--pos-accent', c);
                })();
            </script>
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
            <?php include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-mini-dashboard.php'; ?>
            <?php wp_footer(); ?>
        </body>

        </html>
<?php
            }
        }
