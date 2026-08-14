<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tgs_pos_render_shared_ui_styles')) {
    function tgs_pos_render_shared_ui_styles()
    {
?>
<style>
.pos-page-shell {
    padding: 1.5rem;
}

.pos-page-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    padding: 1rem;
}

.pos-page-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}

.pos-page-title-wrap {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.pos-page-title {
    font-size: 1.25rem;
    line-height: 1.75rem;
    font-weight: 700;
    color: var(--pos-accent);
    margin: 0;
}

.pos-section-title {
    font-size: 1.125rem;
    line-height: 1.5rem;
    font-weight: 600;
    color: #1f2937;
    margin: 0;
}

.pos-section-subtitle {
    font-size: 0.875rem;
    line-height: 1.25rem;
    color: #6b7280;
    margin: 0;
}

.pos-back-link {
    font-size: 0.875rem;
    color: #6b7280;
    text-decoration: none;
}

.pos-back-link--hidden {
    display: none !important;
}

.pos-back-link:hover {
    color: #374151;
    text-decoration: none;
}

.pos-filter-grid {
    display: grid;
    grid-template-columns: repeat(1, minmax(0, 1fr));
    gap: 0.75rem;
}

.pos-filter-label {
    display: block;
}

.pos-filter-label-text {
    font-size: 0.75rem;
    line-height: 1rem;
    color: #6b7280;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.pos-filter-input {
    margin-top: 0.25rem;
    width: 100%;
    height: 2.5rem;
    border-radius: 0.5rem;
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    padding: 0 0.75rem;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
    outline: none;
}

.pos-filter-input:focus {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
    background: #fff;
}

.pos-btn {
    height: 2.5rem;
    margin-top: auto;
    padding: 0 1rem;
    border-radius: 0.5rem;
    border: 1px solid transparent;
    font-size: 0.875rem;
    font-weight: 500;
    transition: all 0.18s ease;
}

.pos-btn-sm {
    height: 2rem;
    margin-top: 0;
    padding: 0 0.75rem;
    border-radius: 0.375rem;
    font-size: 0.75rem;
    font-weight: 600;
}

.pos-btn-primary {
    color: #fff;
    background-color: var(--pos-accent);
    border-color: var(--pos-accent);
}

.pos-btn-primary:hover {
    filter: brightness(0.95);
}

.pos-btn-secondary {
    border-color: #e5e7eb;
    color: #4b5563;
    background: #fff;
}

.pos-btn-secondary:hover {
    background: #f9fafb;
}

.pos-today-btn {
    position: relative;
    isolation: isolate;
}

.pos-today-btn::before {
    content: "";
    position: absolute;
    inset: -2px;
    border-radius: inherit;
    background: linear-gradient(120deg, #60a5fa, var(--pos-accent), #34d399, #f59e0b, #60a5fa);
    background-size: 220% 220%;
    opacity: 0;
    z-index: -1;
    transition: opacity 0.2s ease;
    animation: pos-today-ring 2.8s linear infinite;
}

.pos-today-btn::after {
    content: "";
    position: absolute;
    inset: 1px;
    border-radius: calc(0.5rem - 1px);
    background: #fff;
    z-index: -1;
}

.pos-today-btn.is-active {
    color: var(--pos-accent);
    border-color: color-mix(in srgb, var(--pos-accent) 45%, #dbeafe);
    box-shadow: 0 10px 24px rgba(37, 99, 235, 0.14);
}

.pos-today-btn.is-active::before {
    opacity: 1;
}

@keyframes pos-today-ring {
    0% {
        background-position: 0% 50%;
    }

    100% {
        background-position: 200% 50%;
    }
}

.pos-chip-btn {
    padding: 0.5rem 1rem;
    font-size: 0.875rem;
    line-height: 1.25rem;
    border-radius: 9999px;
    border: 1px solid #cbd5e1;
    font-weight: 500;
    transition: color 0.18s ease, background-color 0.18s ease, border-color 0.18s ease;
}

.pos-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
}

.pos-table-head-row {
    text-align: left;
    color: #4b5563;
    border-bottom: 1px solid #e5e7eb;
}

.pos-table-filter-row {
    border-bottom: 1px solid #e5e7eb;
}

.pos-table-th {
    padding: 4px;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
}

.pos-table-th-right {
    padding: 4px;
    text-align: right;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
}

.pos-table td {
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
    border-bottom-width: 1px;
}

.pos-table tbody tr:last-child td {
    border-bottom: none;
}

.pos-column-filter,
.column-filter {
    width: 100%;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 4px;
    font-size: 12px;
    font-weight: 500;
    color: #4b5563;
    background: #f9fafb;
    outline: none;
}

.pos-column-filter:focus,
.column-filter:focus {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
    background: #fff;
}

.pos-table-scroll-frame {
    max-height: min(62vh, 700px);
    overflow: auto;
}

.pos-table-scroll-frame thead tr:first-child th {
    position: sticky;
    top: 0;
    z-index: 30;
    background: #fff;
}

.pos-table-scroll-frame thead tr:nth-child(2) th {
    position: sticky;
    top: 29px;
    z-index: 29;
    background: #fff;
}

.pos-table-tools {
    display: flex;
    justify-content: flex-end;
    gap: 0.5rem;
    flex-wrap: wrap;
    padding: 12px;
}

.spinner {
    width: 20px;
    height: 20px;
    border: 2px solid #e5e7eb;
    border-top-color: var(--pos-accent);
    border-radius: 50%;
    animation: spin 0.6s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.mobile-menu-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 40;
}

.mobile-menu-overlay.active {
    display: block;
}

@media (min-width: 768px) {
    .pos-filter-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

@media (max-width: 1024px) {
    .sidebar-panel {
        position: fixed !important;
        left: 0;
        top: 0;
        height: 100vh;
        transform: translateX(-100%);
        transition: transform 0.3s ease;
        z-index: 50;
    }

    .sidebar-panel.open {
        transform: translateX(0);
    }

    #mobile-menu-toggle {
        display: flex !important;
    }
}

@media (min-width: 1025px) {
    #mobile-menu-toggle {
        display: none !important;
    }
}
</style>
<?php
    }
}

if (!function_exists('tgs_pos_render_page_topbar')) {
    function tgs_pos_render_page_topbar($title, $actions_html = '')
    {
        $is_compact_embed = isset($_GET['compact_embed']) && (string) $_GET['compact_embed'] === '1';
?>
<div class="pos-page-topbar">
    <div class="pos-page-title-wrap">
        <button id="mobile-menu-toggle"
            class="w-10 h-10 text-white rounded-lg flex items-center justify-center lg:hidden"
            style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
        <h1 class="pos-page-title"><?php echo esc_html($title); ?></h1>
    </div>
    <div class="pos-page-topbar-actions flex items-center gap-2">
        <?php if ($actions_html !== ''): ?>
        <?php echo $actions_html; ?>
        <?php endif; ?>
        <a href="<?php echo esc_url(home_url('pos')); ?>"
            class="pos-back-link<?php echo $is_compact_embed ? ' pos-back-link--hidden' : ''; ?>">← Quay về POS</a>
    </div>
</div>
<?php
    }
}

if (!function_exists('tgs_pos_render_date_filter_card')) {
    function tgs_pos_render_date_filter_card($config = [])
    {
        $start_id = isset($config['start_id']) ? $config['start_id'] : 'start-date';
        $end_id = isset($config['end_id']) ? $config['end_id'] : 'end-date';
        $apply_id = isset($config['apply_id']) ? $config['apply_id'] : 'apply-date';
        $reset_id = isset($config['reset_id']) ? $config['reset_id'] : 'reset-date';
        $apply_text = isset($config['apply_text']) ? $config['apply_text'] : 'Lọc theo ngày';
        $reset_text = isset($config['reset_text']) ? $config['reset_text'] : 'Hôm nay';
        $extra_html = isset($config['extra_html']) ? $config['extra_html'] : '';
?>
<div class="pos-page-card mb-4" data-pos-date-filter-card="1" data-start-id="<?php echo esc_attr($start_id); ?>"
    data-end-id="<?php echo esc_attr($end_id); ?>" data-reset-id="<?php echo esc_attr($reset_id); ?>">
    <div class="pos-filter-grid">
        <label class="pos-filter-label">
            <span class="pos-filter-label-text">Từ ngày</span>
            <input type="date" id="<?php echo esc_attr($start_id); ?>" class="pos-filter-input" data-date-locale="vi"
                lang="vi">
        </label>
        <label class="pos-filter-label">
            <span class="pos-filter-label-text">Đến ngày</span>
            <input type="date" id="<?php echo esc_attr($end_id); ?>" class="pos-filter-input" data-date-locale="vi"
                lang="vi">
        </label>
        <button type="button" id="<?php echo esc_attr($apply_id); ?>" class="pos-btn pos-btn-primary">
            <?php echo esc_html($apply_text); ?>
        </button>
        <button type="button" id="<?php echo esc_attr($reset_id); ?>" class="pos-btn pos-btn-secondary pos-today-btn">
            <?php echo esc_html($reset_text); ?>
        </button>
    </div>
    <?php if ($extra_html !== ''): ?>
    <?php echo $extra_html; ?>
    <?php endif; ?>
</div>
<?php
    }
}

if (!function_exists('tgs_pos_render_filter_table_card')) {
    function tgs_pos_render_filter_table_card($config = [])
    {
        $card_class = isset($config['card_class']) ? $config['card_class'] : 'pos-page-card';
        $table_wrap_class = isset($config['table_wrap_class']) ? $config['table_wrap_class'] : 'overflow-x-auto pos-table-scroll-frame';
        $table_class = isset($config['table_class']) ? $config['table_class'] : 'pos-table min-w-full text-sm';
        $table_id = isset($config['table_id']) ? $config['table_id'] : '';
        $thead_class = isset($config['thead_class']) ? $config['thead_class'] : '';
        $header_row_class = isset($config['header_row_class']) ? $config['header_row_class'] : 'pos-table-head-row';
        $filter_row_class = isset($config['filter_row_class']) ? $config['filter_row_class'] : 'pos-table-filter-row';
        $columns = isset($config['columns']) && is_array($config['columns']) ? $config['columns'] : [];
        $render_filter_row = isset($config['render_filter_row']) ? (bool) $config['render_filter_row'] : true;
        $filter_input_class = isset($config['filter_input_class']) ? $config['filter_input_class'] : 'pos-column-filter';
        $tbody_id = isset($config['tbody_id']) ? $config['tbody_id'] : '';
        $tbody_html = isset($config['tbody_html']) ? $config['tbody_html'] : '';
        $render_empty_row = isset($config['render_empty_row']) ? (bool) $config['render_empty_row'] : true;
        $empty_row_id = isset($config['empty_row_id']) ? $config['empty_row_id'] : '';
        $empty_colspan = isset($config['empty_colspan']) ? intval($config['empty_colspan']) : count($columns);
        $empty_text = isset($config['empty_text']) ? $config['empty_text'] : 'Chưa có dữ liệu.';
        $empty_td_class = isset($config['empty_td_class']) ? $config['empty_td_class'] : 'text-center text-gray-400 py-8';
        $before_table_html = isset($config['before_table_html']) ? $config['before_table_html'] : '';
        $after_table_html = isset($config['after_table_html']) ? $config['after_table_html'] : '';
        $colgroup_html = isset($config['colgroup_html']) ? $config['colgroup_html'] : '';
        $excel_tools = isset($config['excel_tools']) ? (bool) $config['excel_tools'] : true;
        $excel_export = isset($config['excel_export']) ? (bool) $config['excel_export'] : true;
        $excel_filename = isset($config['excel_filename']) ? $config['excel_filename'] : 'pos-table-export';
        $smart_grid = isset($config['smart_grid']) ? (bool) $config['smart_grid'] : true;
        $smart_grid_filters = isset($config['smart_grid_filters']) ? (bool) $config['smart_grid_filters'] : true;
        $smart_grid_stt = isset($config['smart_grid_stt']) ? (bool) $config['smart_grid_stt'] : true;
        $smart_grid_schema = isset($config['smart_grid_schema']) ? (string) $config['smart_grid_schema'] : '1';
        $tfoot_html = isset($config['tfoot_html']) ? $config['tfoot_html'] : '';

        if ($table_id === '') {
            $excel_tools = false;
        }
?>
<div class="<?php echo esc_attr($card_class); ?>">
    <?php if ($before_table_html !== ''): ?>
    <?php echo $before_table_html; ?>
    <?php endif; ?>

    <?php if ($excel_tools && $excel_export): ?>
    <div class="pos-table-tools" data-pos-excel-tools="1" data-pos-excel-origin="component"
        data-table-id="<?php echo esc_attr($table_id); ?>"
        data-export-filename="<?php echo esc_attr($excel_filename); ?>">
        <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
    </div>
    <?php endif; ?>

    <div class="<?php echo esc_attr($table_wrap_class); ?>">
        <table class="<?php echo esc_attr(trim($table_class . ($smart_grid ? ' pos-smart-grid' : ''))); ?>"
            <?php echo $table_id !== '' ? 'id="' . esc_attr($table_id) . '"' : ''; ?>
            <?php echo $smart_grid ? 'data-pos-smart-grid="1"' : 'data-pos-smart-grid="off"'; ?>
            data-smart-grid-filters="<?php echo $smart_grid_filters ? 'true' : 'false'; ?>"
            data-smart-grid-stt="<?php echo $smart_grid_stt ? 'true' : 'false'; ?>"
            data-grid-schema="<?php echo esc_attr($smart_grid_schema); ?>">
            <?php if ($colgroup_html !== ''): ?>
            <?php echo $colgroup_html; ?>
            <?php endif; ?>
            <thead <?php echo $thead_class !== '' ? 'class="' . esc_attr($thead_class) . '"' : ''; ?>>
                <tr class="<?php echo esc_attr($header_row_class); ?>">
                    <?php foreach ($columns as $column): ?>
                    <?php
                                $th_class = isset($column['th_class']) ? $column['th_class'] : 'pos-table-th';
                                $label = isset($column['label']) ? $column['label'] : '';
                                ?>
                    <?php
                                $type = isset($column['type']) ? $column['type'] : '';
                                $sortable = !isset($column['sortable']) || (bool) $column['sortable'];
                                $is_action = !empty($column['action']);
                                ?>
                    <th class="<?php echo esc_attr($th_class); ?>"
                        <?php echo $type !== '' ? 'data-type="' . esc_attr($type) . '"' : ''; ?>
                        <?php echo !$sortable ? 'data-sortable="false"' : ''; ?>
                        <?php echo $is_action ? 'data-grid-action="1"' : ''; ?>><?php echo esc_html($label); ?></th>
                    <?php endforeach; ?>
                </tr>
                <?php if ($render_filter_row): ?>
                <tr class="<?php echo esc_attr($filter_row_class); ?>">
                    <?php foreach ($columns as $column): ?>
                    <?php
                                    $th_class = isset($column['th_class']) ? $column['th_class'] : 'pos-table-th';
                                    $key = isset($column['key']) ? $column['key'] : '';
                                    $placeholder = isset($column['placeholder']) ? $column['placeholder'] : '';
                                    $filter_id = isset($column['filter_id']) ? $column['filter_id'] : '';
                                    ?>
                    <th class="<?php echo esc_attr($th_class); ?>">
                        <input type="text" <?php echo $filter_id !== '' ? 'id="' . esc_attr($filter_id) . '"' : ''; ?>
                            <?php echo $key !== '' ? 'data-col-filter="' . esc_attr($key) . '"' : ''; ?>
                            class="<?php echo esc_attr($filter_input_class); ?>"
                            placeholder="<?php echo esc_attr($placeholder); ?>">
                    </th>
                    <?php endforeach; ?>
                </tr>
                <?php endif; ?>
            </thead>
            <tbody <?php echo $tbody_id !== '' ? 'id="' . esc_attr($tbody_id) . '"' : ''; ?>>
                <?php if ($tbody_html !== ''): ?>
                <?php echo $tbody_html; ?>
                <?php elseif ($render_empty_row): ?>
                <tr <?php echo $empty_row_id !== '' ? 'id="' . esc_attr($empty_row_id) . '"' : ''; ?>>
                    <td colspan="<?php echo esc_attr(max(1, $empty_colspan)); ?>"
                        class="<?php echo esc_attr($empty_td_class); ?>"><?php echo esc_html($empty_text); ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
            <?php if ($tfoot_html !== ''): ?>
            <tfoot><?php echo $tfoot_html; ?></tfoot>
            <?php endif; ?>
        </table>
    </div>

    <?php if ($after_table_html !== ''): ?>
    <?php echo $after_table_html; ?>
    <?php endif; ?>
</div>
<?php
    }
}

if (!function_exists('tgs_pos_render_form_section_start')) {
    function tgs_pos_render_form_section_start($title = '', $description = '', $class = '')
    {
?>
<section class="pos-form-section <?php echo esc_attr($class); ?>">
    <?php if ($title !== '' || $description !== ''): ?>
    <header class="mb-3 border-b border-slate-300 pb-2">
        <?php if ($title !== ''): ?><h2 class="text-lg font-bold text-slate-900"><?php echo esc_html($title); ?></h2>
        <?php endif; ?>
        <?php if ($description !== ''): ?><p class="mt-1 text-sm text-slate-600"><?php echo esc_html($description); ?>
        </p><?php endif; ?>
    </header>
    <?php endif; ?>
    <?php
    }
}

if (!function_exists('tgs_pos_render_form_section_end')) {
    function tgs_pos_render_form_section_end()
    {
?>
</section>
<?php
    }
}

if (!function_exists('tgs_pos_render_form_actions')) {
    function tgs_pos_render_form_actions($actions_html, $feedback_id = '')
    {
?>
<div class="pos-form-actions">
    <?php if ($feedback_id !== ''): ?><div id="<?php echo esc_attr($feedback_id); ?>" class="mr-auto hidden"
        role="alert" aria-live="polite"></div><?php endif; ?>
    <?php echo $actions_html; ?>
</div>
<?php
    }
}