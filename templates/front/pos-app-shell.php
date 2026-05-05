<?php
/**
 * TGS POS — React app shell (Phase 1).
 *
 * Renders a minimal HTML shell that mounts the React SPA at #pos-root.
 * The bundled JS/CSS (built from `tgs_pos/pos-app/`) lives at
 * `assets/dist/` and is committed to the repo.
 *
 * Asset hashes are read from Vite's manifest (`assets/dist/.vite/manifest.json`).
 *
 * Activated via `?app=react` on any POS page (Strangler Fig). Default route
 * still serves the legacy Alpine templates until each page is verified.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Locate the manifest produced by `npm run build`.
 * Vite 5 writes it to `<outDir>/.vite/manifest.json` when build.manifest = true.
 */
function tgs_pos_react_get_manifest() {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $candidates = array(
        TMDPOS_PLUGIN_PATH . 'assets/dist/.vite/manifest.json',
        TMDPOS_PLUGIN_PATH . 'assets/dist/manifest.json', // legacy Vite < 5
    );
    foreach ($candidates as $path) {
        if (file_exists($path)) {
            $raw = file_get_contents($path);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $cache = $decoded;
                return $cache;
            }
        }
    }
    $cache = array();
    return $cache;
}

/**
 * Build the data-config payload consumed by `src/lib/boot.ts`.
 */
function tgs_pos_react_boot_config() {
    $current = wp_get_current_user();
    $role    = !empty($current->roles) ? reset($current->roles) : '';

    // Theme accent (already migrated to emerald) — see partials/pos-theme-accent.php.
    $accent = function_exists('tgs_pos_get_theme_accent')
        ? tgs_pos_get_theme_accent()
        : '#059669';

    // Resolve POS base URL from the "Pos" page.
    $pos_base = home_url('/pos/');
    $query    = new WP_Query(array('post_type' => 'page', 'title' => 'Pos'));
    if (!empty($query->post)) {
        $permalink = get_permalink($query->post->ID);
        if ($permalink) {
            $pos_base = trailingslashit($permalink);
        }
    }

    return array(
        'ajaxUrl'     => admin_url('admin-ajax.php'),
        'nonce'       => wp_create_nonce('tgs_pos_nonce'),
        'legacyNonce' => wp_create_nonce('tmd_pos_nonce'),
        'restUrl'     => esc_url_raw(rest_url()),
        'currentUser' => array(
            'id'   => (int) $current->ID,
            'name' => $current->display_name ?: $current->user_login,
            'role' => $role,
        ),
        'shopId'      => (int) get_current_blog_id(),
        'posBase'     => $pos_base,
        'themeAccent' => $accent,
        'store'       => array(
            'name'    => get_bloginfo('name'),
            'address' => get_option('tgs_shop_address', get_bloginfo('description')),
            'phone'   => get_option('tgs_shop_phone', ''),
            'website' => get_option('tgs_shop_website', ''),
            'hours'   => get_option('tgs_shop_hours', ''),
            'logo'    => get_option('tgs_shop_logo', ''),
        ),
    );
}

$tgs_pos_react_manifest = tgs_pos_react_get_manifest();
$tgs_pos_react_entry    = isset($tgs_pos_react_manifest['src/main.tsx'])
    ? $tgs_pos_react_manifest['src/main.tsx']
    : null;

$tgs_pos_react_dev = defined('TGS_POS_REACT_DEV') && TGS_POS_REACT_DEV;
$tgs_pos_react_dev_origin = $tgs_pos_react_dev ? 'http://localhost:5173' : '';

$tgs_pos_react_config = tgs_pos_react_boot_config();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo esc_attr($tgs_pos_react_config['themeAccent']); ?>">
    <title><?php wp_title('|', true, 'right'); bloginfo('name'); ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?php if ($tgs_pos_react_dev) : ?>
        <script type="module" src="<?php echo esc_url($tgs_pos_react_dev_origin . '/@vite/client'); ?>"></script>
    <?php elseif ($tgs_pos_react_entry) : ?>
        <?php if (!empty($tgs_pos_react_entry['css']) && is_array($tgs_pos_react_entry['css'])) : ?>
            <?php foreach ($tgs_pos_react_entry['css'] as $css_file) : ?>
                <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/dist/' . $css_file); ?>">
            <?php endforeach; ?>
        <?php endif; ?>
        <link rel="modulepreload" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/dist/' . $tgs_pos_react_entry['file']); ?>">
    <?php endif; ?>

    <style>
        html, body { margin: 0; padding: 0; height: 100%; background: #f8fafc; }
        body { overflow: hidden; }
        #pos-root { height: 100vh; }
        .tgs-pos-fallback {
            display: flex; align-items: center; justify-content: center;
            height: 100vh; font-family: 'Inter', system-ui, sans-serif;
            color: #64748b; font-size: 14px; text-align: center; padding: 2rem;
        }
    </style>
    <?php wp_head(); ?>
</head>
<body data-pos-theme="modern">
<div id="pos-root" data-config='<?php echo esc_attr(wp_json_encode($tgs_pos_react_config)); ?>'>
    <div class="tgs-pos-fallback">
        <?php if ($tgs_pos_react_dev || $tgs_pos_react_entry) : ?>
            Đang tải POS…
        <?php else : ?>
            <div>
                <strong>Chưa có bundle React.</strong><br>
                Chạy <code>npm install &amp;&amp; npm run build</code> trong thư mục
                <code>tgs_pos/pos-app/</code> rồi tải lại trang.
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($tgs_pos_react_dev) : ?>
    <script type="module" src="<?php echo esc_url($tgs_pos_react_dev_origin . '/src/main.tsx'); ?>"></script>
<?php elseif ($tgs_pos_react_entry) : ?>
    <script type="module" src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/dist/' . $tgs_pos_react_entry['file']); ?>"></script>
<?php endif; ?>

<script>
// Tạm thời gỡ service worker cũ (đăng ký từ Alpine layout) trong giai đoạn rebuild
// để tránh cache bundle React cũ. Sẽ register SW mới ở Phase 6.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(function (regs) {
        regs.forEach(function (r) { r.unregister(); });
    }).catch(function () {});
    if ('caches' in window) {
        caches.keys().then(function (keys) {
            keys.forEach(function (k) { caches.delete(k); });
        }).catch(function () {});
    }
}
</script>

<?php wp_footer(); ?>
</body>
</html>
