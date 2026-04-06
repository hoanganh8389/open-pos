<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tgs_pos_render_theme_accent_bootstrap')) {
    function tgs_pos_render_theme_accent_bootstrap()
    {
?>
        <style>
            :root {
                --pos-accent: #2B5BA8;
            }
        </style>
        <script>
            (function() {
                try {
                    const savedAccent = window.localStorage.getItem('tgs_pos_theme_color');
                    if (savedAccent) {
                        document.documentElement.style.setProperty('--pos-accent', savedAccent);
                    }
                } catch (error) {
                    console.warn('Cannot restore POS accent color', error);
                }
            })();
        </script>
<?php
    }
}
