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
            <style>
                :root {
                    --pos-accent: #0891b2;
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
        </head>

        <body class="bg-blue-gray-50">
            <script>
                (function () {
                    const c = localStorage.getItem('tgs_pos_theme_color') || '#0891b2';
                    document.documentElement.style.setProperty('--pos-accent', c);
                })();
            </script>
            <div class="flex h-screen">
                <?php tgs_pos_render_sidebar($active_menu); ?>
                <div class="flex-1 overflow-y-auto p-6">
                    <?php
    }
}

if (!function_exists('tgs_pos_layout_footer')) {
    function tgs_pos_layout_footer()
    {
        ?>
                </div>
            </div>

            <!-- Toast Container for POS pages -->
            <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1100;">
                <!-- Success Toast -->
                <div id="successToast" class="toast align-items-center border-0" role="alert" aria-live="assertive"
                    aria-atomic="true" style="background-color: #10b981; color: white;">
                    <div class="d-flex">
                        <div class="toast-body">
                            <svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            <span id="successToastMessage">Thành công!</span>
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                            aria-label="Close"></button>
                    </div>
                </div>

                <!-- Error Toast -->
                <div id="errorToast" class="toast align-items-center border-0" role="alert" aria-live="assertive"
                    aria-atomic="true" style="background-color: #ef4444; color: white;">
                    <div class="d-flex">
                        <div class="toast-body">
                            <svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                            <span id="errorToastMessage">Có lỗi xảy ra!</span>
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                            aria-label="Close"></button>
                    </div>
                </div>

                <!-- Warning Toast -->
                <div id="warningToast" class="toast align-items-center border-0" role="alert" aria-live="assertive"
                    aria-atomic="true" style="background-color: #f59e0b; color: white;">
                    <div class="d-flex">
                        <div class="toast-body">
                            <svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span id="warningToastMessage">Cảnh báo!</span>
                        </div>
                        <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                </div>

                <!-- Info Toast -->
                <div id="infoToast" class="toast align-items-center border-0" role="alert" aria-live="assertive"
                    aria-atomic="true" style="background-color: #3b82f6; color: white;">
                    <div class="d-flex">
                        <div class="toast-body">
                            <svg style="width: 20px; height: 20px; display: inline-block; margin-right: 8px;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span id="infoToastMessage">Thông báo</span>
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                            aria-label="Close"></button>
                    </div>
                </div>
            </div>

            <!-- Global POS Toast Helper Function -->
            <script>
                function showPosToast(type, message) {
                    const toastMap = {
                        'success': 'successToast',
                        'error': 'errorToast',
                        'warning': 'warningToast',
                        'info': 'infoToast'
                    };

                    const toastId = toastMap[type] || 'infoToast';
                    const messageId = toastId + 'Message';

                    const toastEl = document.getElementById(toastId);
                    const messageEl = document.getElementById(messageId);

                    if (toastEl && messageEl) {
                        messageEl.textContent = message;
                        // Try Bootstrap Toast, fallback to CSS animation
                        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
                            const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
                            toast.show();
                        } else {
                            // Fallback: simple show/hide with CSS
                            toastEl.style.display = 'block';
                            toastEl.style.opacity = '1';
                            setTimeout(function () {
                                toastEl.style.opacity = '0';
                                setTimeout(function () {
                                    toastEl.style.display = 'none';
                                }, 300);
                            }, 3000);
                        }
                    }
                }
            </script>

            <?php wp_footer(); ?>
        </body>

        </html>
        <?php
    }
}

