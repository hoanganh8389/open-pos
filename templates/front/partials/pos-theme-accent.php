<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tgs_pos_get_theme_accent_default')) {
    function tgs_pos_get_theme_accent_default()
    {
        // Modern emerald — gentle retail/healthcare tone
        return '#059669';
    }
}

if (!function_exists('tgs_pos_get_theme_accent_legacy_defaults')) {
    function tgs_pos_get_theme_accent_legacy_defaults()
    {
        // Old defaults that should auto-migrate to the current default if the
        // user never customized them. Hex values are lowercased for comparison.
        return ['#2b5ba8'];
    }
}

if (!function_exists('tgs_pos_get_theme_accent')) {
    function tgs_pos_get_theme_accent()
    {
        $default_accent = tgs_pos_get_theme_accent_default();
        $stored = get_option('tgs_pos_theme_color', $default_accent);
        $accent = sanitize_hex_color($stored);

        // Auto-migrate legacy defaults so existing installs pick up the new theme.
        if ($accent && in_array(strtolower($accent), tgs_pos_get_theme_accent_legacy_defaults(), true)) {
            $accent = $default_accent;
        }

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
                const legacyDefaults = <?php echo wp_json_encode(tgs_pos_get_theme_accent_legacy_defaults()); ?>;

                try {
                    let savedAccent = window.localStorage.getItem('tgs_pos_theme_color');

                    // Auto-migrate old default colors so existing users get the new theme.
                    if (savedAccent && legacyDefaults.indexOf(String(savedAccent).toLowerCase()) !== -1) {
                        savedAccent = defaultAccent;
                    }

                    const accent = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(savedAccent || '') ? savedAccent : defaultAccent;

                    if (window.localStorage.getItem('tgs_pos_theme_color') !== accent) {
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
