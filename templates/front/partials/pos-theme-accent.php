<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tgs_pos_get_theme_accent_default')) {
    function tgs_pos_get_theme_accent_default()
    {
        return '#2B5BA8';
    }
}

if (!function_exists('tgs_pos_get_theme_accent')) {
    function tgs_pos_get_theme_accent()
    {
        $default_accent = tgs_pos_get_theme_accent_default();
        $accent = sanitize_hex_color(get_option('tgs_pos_theme_color', $default_accent));

        return $accent ?: $default_accent;
    }
}

if (!function_exists('tgs_pos_render_theme_accent_bootstrap')) {
    function tgs_pos_render_theme_accent_bootstrap()
    {
        $default_accent = tgs_pos_get_theme_accent();
?>
        <style>
            :root {
                --pos-accent: <?php echo esc_html($default_accent); ?>;
                --bs-border-color: #d0d1d2;
            }
        </style>
        <script>
            (function() {
                const defaultAccent = <?php echo wp_json_encode($default_accent); ?>;

                try {
                    const savedAccent = window.localStorage.getItem('tgs_pos_theme_color');
                    const accent = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(savedAccent || '') ? savedAccent : defaultAccent;

                    if (savedAccent !== accent) {
                        window.localStorage.setItem('tgs_pos_theme_color', accent);
                    }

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
