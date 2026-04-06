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
                    const accent = savedAccent || getComputedStyle(document.documentElement).getPropertyValue('--pos-accent').trim() || '#2B5BA8';
                    document.documentElement.style.setProperty('--pos-accent', accent);

                    const themeMeta = document.querySelector('meta[name="theme-color"]');
                    if (themeMeta) {
                        themeMeta.setAttribute('content', accent);
                    }
                } catch (error) {
                    console.warn('Cannot restore POS accent color', error);
                }
            })();
        </script>
<?php
    }
}
