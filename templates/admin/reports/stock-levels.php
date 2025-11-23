<?php
/**
 * Stock Levels Report Template
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get inventory reports instance
$inventory_reports = new WCAR_Inventory_Reports();

// Get filter parameters
$category = isset($_GET['category']) ? intval($_GET['category']) : '';
$status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'all';
$sort_by = isset($_GET['sort_by']) ? sanitize_text_field($_GET['sort_by']) : 'stock_quantity';
$sort_order = isset($_GET['sort_order']) ? sanitize_text_field($_GET['sort_order']) : 'ASC';
$search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';

// Get stock levels with filters
$filters = array(
    'category' => $category,
    'status' => $status_filter,
    'sort_by' => $sort_by,
    'sort_order' => $sort_order
);

$stock_levels = $inventory_reports->get_stock_levels($filters);

// Filter by search if provided
if (!empty($search)) {
    $stock_levels = array_filter($stock_levels, function($product) use ($search) {
        return stripos($product['product_name'], $search) !== false ||
               stripos($product['sku'], $search) !== false;
    });
}

// Pagination
$per_page = 50;
$current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
$total_items = count($stock_levels);
$total_pages = ceil($total_items / $per_page);
$offset = ($current_page - 1) * $per_page;
$items_on_page = array_slice($stock_levels, $offset, $per_page);

// Get categories for filter
$categories = get_terms(array(
    'taxonomy' => 'product_cat',
    'hide_empty' => true,
));

// Handle bulk actions
if (isset($_POST['bulk_action']) && !empty($_POST['product_ids'])) {
    $action = sanitize_text_field($_POST['bulk_action']);
    $product_ids = array_map('intval', $_POST['product_ids']);

    switch ($action) {
        case 'update_low_stock_threshold':
            if (isset($_POST['low_stock_threshold'])) {
                $threshold = intval($_POST['low_stock_threshold']);
                foreach ($product_ids as $product_id) {
                    update_post_meta($product_id, '_low_stock_amount', $threshold);
                }
                echo '<div class="notice notice-success"><p>' . esc_html__('Low stock threshold updated successfully.', 'wcar') . '</p></div>';
            }
            break;
    }
}
?>

<div class="wcar-stock-levels wrap">
    <h1>
        <?php esc_html_e('Stock Levels Report', 'wcar'); ?>
        <a href="<?php echo esc_url(add_query_arg('export', 'csv', $_SERVER['REQUEST_URI'])); ?>" class="page-title-action">
            <?php esc_html_e('Export CSV', 'wcar'); ?>
        </a>
    </h1>

    <!-- Filters -->
    <div class="wcar-filters">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-stock-levels" />

            <div class="filter-row">
                <div class="filter-item">
                    <label><?php esc_html_e('Category:', 'wcar'); ?></label>
                    <select name="category">
                        <option value=""><?php esc_html_e('All Categories', 'wcar'); ?></option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo esc_attr($cat->term_id); ?>" <?php selected($category, $cat->term_id); ?>>
                                <?php echo esc_html($cat->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Status:', 'wcar'); ?></label>
                    <select name="status">
                        <option value="all" <?php selected($status_filter, 'all'); ?>><?php esc_html_e('All', 'wcar'); ?></option>
                        <option value="in_stock" <?php selected($status_filter, 'in_stock'); ?>><?php esc_html_e('In Stock', 'wcar'); ?></option>
                        <option value="low_stock" <?php selected($status_filter, 'low_stock'); ?>><?php esc_html_e('Low Stock', 'wcar'); ?></option>
                        <option value="out_of_stock" <?php selected($status_filter, 'out_of_stock'); ?>><?php esc_html_e('Out of Stock', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Sort By:', 'wcar'); ?></label>
                    <select name="sort_by">
                        <option value="stock_quantity" <?php selected($sort_by, 'stock_quantity'); ?>><?php esc_html_e('Stock Quantity', 'wcar'); ?></option>
                        <option value="product_name" <?php selected($sort_by, 'product_name'); ?>><?php esc_html_e('Product Name', 'wcar'); ?></option>
                        <option value="sku" <?php selected($sort_by, 'sku'); ?>><?php esc_html_e('SKU', 'wcar'); ?></option>
                        <option value="days_remaining" <?php selected($sort_by, 'days_remaining'); ?>><?php esc_html_e('Days Remaining', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Order:', 'wcar'); ?></label>
                    <select name="sort_order">
                        <option value="ASC" <?php selected($sort_order, 'ASC'); ?>><?php esc_html_e('Ascending', 'wcar'); ?></option>
                        <option value="DESC" <?php selected($sort_order, 'DESC'); ?>><?php esc_html_e('Descending', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Search:', 'wcar'); ?></label>
                    <input type="text" name="search" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Product name or SKU', 'wcar'); ?>" />
                </div>

                <div class="filter-item">
                    <button type="submit" class="button"><?php esc_html_e('Apply Filters', 'wcar'); ?></button>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-stock-levels')); ?>" class="button">
                        <?php esc_html_e('Reset', 'wcar'); ?>
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Stock Levels Table -->
    <form method="post" action="">
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <select name="bulk_action">
                    <option value=""><?php esc_html_e('Bulk Actions', 'wcar'); ?></option>
                    <option value="update_low_stock_threshold"><?php esc_html_e('Update Low Stock Threshold', 'wcar'); ?></option>
                </select>
                <input type="number" name="low_stock_threshold" placeholder="<?php esc_attr_e('Threshold', 'wcar'); ?>" style="width: 80px; display: none;" />
                <input type="submit" class="button action" value="<?php esc_attr_e('Apply', 'wcar'); ?>" />
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="tablenav-pages">
                <span class="displaying-num">
                    <?php printf(
                        esc_html__('%d items', 'wcar'),
                        $total_items
                    ); ?>
                </span>
                <?php
                echo paginate_links(array(
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'prev_text' => __('&laquo;'),
                    'next_text' => __('&raquo;'),
                    'total' => $total_pages,
                    'current' => $current_page
                ));
                ?>
            </div>
            <?php endif; ?>
        </div>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <td class="check-column">
                        <input type="checkbox" id="cb-select-all" />
                    </td>
                    <th><?php esc_html_e('Product', 'wcar'); ?></th>
                    <th><?php esc_html_e('SKU', 'wcar'); ?></th>
                    <th><?php esc_html_e('Stock', 'wcar'); ?></th>
                    <th><?php esc_html_e('Status', 'wcar'); ?></th>
                    <th><?php esc_html_e('Value', 'wcar'); ?></th>
                    <th><?php esc_html_e('Days Remaining', 'wcar'); ?></th>
                    <th><?php esc_html_e('Low Stock Threshold', 'wcar'); ?></th>
                    <th><?php esc_html_e('Actions', 'wcar'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items_on_page)): ?>
                    <tr>
                        <td colspan="9" class="no-items">
                            <?php esc_html_e('No products found.', 'wcar'); ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items_on_page as $product): ?>
                        <tr class="stock-row status-<?php echo esc_attr($product['status']); ?>">
                            <th scope="row" class="check-column">
                                <input type="checkbox" name="product_ids[]" value="<?php echo esc_attr($product['product_id']); ?>" />
                            </th>
                            <td>
                                <strong>
                                    <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>">
                                        <?php echo esc_html($product['product_name']); ?>
                                    </a>
                                </strong>
                                <div class="row-actions">
                                    <span class="edit">
                                        <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>">
                                            <?php esc_html_e('Edit', 'wcar'); ?>
                                        </a> |
                                    </span>
                                    <span class="view">
                                        <a href="<?php echo esc_url(get_permalink($product['product_id'])); ?>">
                                            <?php esc_html_e('View', 'wcar'); ?>
                                        </a> |
                                    </span>
                                    <span class="history">
                                        <a href="#" onclick="viewStockHistory(<?php echo esc_attr($product['product_id']); ?>); return false;">
                                            <?php esc_html_e('History', 'wcar'); ?>
                                        </a>
                                    </span>
                                </div>
                            </td>
                            <td><?php echo esc_html($product['sku'] ?: '-'); ?></td>
                            <td class="stock-quantity">
                                <span class="stock-number"><?php echo esc_html($product['stock_quantity']); ?></span>
                                <?php if (!$product['manage_stock']): ?>
                                    <br><small><?php esc_html_e('(Not managed)', 'wcar'); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo esc_attr($product['status_color']); ?>">
                                    <?php echo esc_html($product['status_label']); ?>
                                </span>
                            </td>
                            <td><?php echo wc_price($product['stock_value']); ?></td>
                            <td>
                                <?php if ($product['days_remaining'] < 999): ?>
                                    <span class="days-remaining <?php echo $product['days_remaining'] < 7 ? 'critical' : ''; ?>">
                                        <?php echo esc_html($product['days_remaining']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="days-remaining">∞</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($product['low_stock_threshold']); ?></td>
                            <td>
                                <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>" class="button button-small">
                                    <?php esc_html_e('Edit Stock', 'wcar'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="tablenav bottom">
            <?php if ($total_pages > 1): ?>
            <div class="tablenav-pages">
                <?php
                echo paginate_links(array(
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'prev_text' => __('&laquo;'),
                    'next_text' => __('&raquo;'),
                    'total' => $total_pages,
                    'current' => $current_page
                ));
                ?>
            </div>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Stock History Modal -->
<div id="stock-history-modal" class="wcar-modal" style="display: none;">
    <div class="modal-content">
        <span class="close">&times;</span>
        <h2><?php esc_html_e('Stock Movement History', 'wcar'); ?></h2>
        <div id="stock-history-content">
            <!-- Content loaded via AJAX -->
        </div>
    </div>
</div>

<style>
.wcar-stock-levels {
    padding: 20px;
}

.wcar-filters {
    background: #fff;
    padding: 20px;
    margin-bottom: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.filter-row {
    display: flex;
    gap: 15px;
    align-items: end;
    flex-wrap: wrap;
}

.filter-item {
    display: flex;
    flex-direction: column;
}

.filter-item label {
    margin-bottom: 5px;
    font-weight: 600;
    font-size: 12px;
    text-transform: uppercase;
    color: #666;
}

.filter-item select,
.filter-item input[type="text"] {
    min-width: 150px;
}

.stock-row.status-out_of_stock {
    background-color: #ffebee !important;
}

.stock-row.status-low_stock {
    background-color: #fff3e0 !important;
}

.stock-quantity {
    font-weight: bold;
    font-size: 16px;
}

.status-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-badge.status-green {
    background: #4caf50;
    color: white;
}

.status-badge.status-yellow {
    background: #ff9800;
    color: white;
}

.status-badge.status-red {
    background: #f44336;
    color: white;
}

.days-remaining {
    font-weight: bold;
}

.days-remaining.critical {
    color: #d54e21;
}

.no-items {
    text-align: center;
    padding: 40px !important;
    color: #666;
}

/* Modal styles */
.wcar-modal {
    position: fixed;
    z-index: 99999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.4);
}

.modal-content {
    background-color: #fefefe;
    margin: 5% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 80%;
    max-width: 800px;
    border-radius: 4px;
}

.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.close:hover,
.close:focus {
    color: black;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Toggle bulk action input
    $('select[name="bulk_action"]').on('change', function() {
        if ($(this).val() === 'update_low_stock_threshold') {
            $('input[name="low_stock_threshold"]').show();
        } else {
            $('input[name="low_stock_threshold"]').hide();
        }
    });

    // Select all checkboxes
    $('#cb-select-all').on('click', function() {
        $('input[name="product_ids[]"]').prop('checked', this.checked);
    });

    // Modal close
    $('.close').on('click', function() {
        $('#stock-history-modal').hide();
    });

    $(window).on('click', function(event) {
        if (event.target.id === 'stock-history-modal') {
            $('#stock-history-modal').hide();
        }
    });
});

function viewStockHistory(productId) {
    // In a real implementation, this would load via AJAX
    jQuery('#stock-history-content').html('<p>Loading stock history for product ' + productId + '...</p>');
    jQuery('#stock-history-modal').show();

    // Simulate AJAX call
    setTimeout(function() {
        jQuery('#stock-history-content').html(
            '<table class="widefat">' +
            '<thead><tr><th>Date</th><th>Type</th><th>Quantity</th><th>Running Total</th></tr></thead>' +
            '<tbody>' +
            '<tr><td>2024-01-15</td><td>Sale</td><td>-5</td><td>45</td></tr>' +
            '<tr><td>2024-01-14</td><td>Sale</td><td>-3</td><td>50</td></tr>' +
            '<tr><td>2024-01-10</td><td>Restock</td><td>+50</td><td>53</td></tr>' +
            '</tbody></table>'
        );
    }, 500);
}
</script>

<?php
// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="stock-levels-' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Headers
    fputcsv($output, array(
        'Product ID',
        'Product Name',
        'SKU',
        'Stock Quantity',
        'Status',
        'Stock Value',
        'Days Remaining',
        'Low Stock Threshold'
    ));

    // Data
    foreach ($stock_levels as $product) {
        fputcsv($output, array(
            $product['product_id'],
            $product['product_name'],
            $product['sku'],
            $product['stock_quantity'],
            $product['status_label'],
            $product['stock_value'],
            $product['days_remaining'] < 999 ? $product['days_remaining'] : 'Infinite',
            $product['low_stock_threshold']
        ));
    }

    fclose($output);
    exit;
}
?>