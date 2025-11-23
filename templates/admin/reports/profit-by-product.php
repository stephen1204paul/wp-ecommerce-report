<?php
/**
 * Profit by Product Template
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Templates/Admin
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get parameters
$date_range = isset($_GET['date_range']) ? sanitize_text_field($_GET['date_range']) : '30days';
$custom_start = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : '';
$custom_end = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : '';
$category_id = isset($_GET['category']) ? intval($_GET['category']) : 0;
$sort_by = isset($_GET['sort']) ? sanitize_text_field($_GET['sort']) : 'net_profit';
$order = isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'desc';

// Process date range
$dates = wcar_get_date_range($date_range, $custom_start, $custom_end);

// Initialize reports
$profit_reports = new WCAR_Profit_Reports();

// Get filters
$filters = array();
if ($category_id) {
    $filters['category_id'] = $category_id;
}

// Get product profit data
$products_profit = $profit_reports->get_profit_by_product($dates, $filters);

// Sort products
usort($products_profit, function($a, $b) use ($sort_by, $order) {
    $result = 0;
    switch ($sort_by) {
        case 'product_name':
            $result = strcmp($a['product_name'], $b['product_name']);
            break;
        case 'revenue':
            $result = $a['revenue'] <=> $b['revenue'];
            break;
        case 'cogs':
            $result = $a['cogs'] <=> $b['cogs'];
            break;
        case 'gross_profit':
            $result = $a['gross_profit'] <=> $b['gross_profit'];
            break;
        case 'margin_percent':
            $result = $a['margin_percent'] <=> $b['margin_percent'];
            break;
        case 'net_profit':
        default:
            $result = $a['net_profit'] <=> $b['net_profit'];
            break;
    }
    return $order === 'desc' ? -$result : $result;
});

// Calculate totals
$totals = array(
    'revenue' => array_sum(array_column($products_profit, 'revenue')),
    'cogs' => array_sum(array_column($products_profit, 'cogs')),
    'gross_profit' => array_sum(array_column($products_profit, 'gross_profit')),
    'net_profit' => array_sum(array_column($products_profit, 'net_profit')),
    'refunds' => array_sum(array_column($products_profit, 'refunds'))
);
$totals['margin'] = $totals['revenue'] > 0 ? ($totals['gross_profit'] / $totals['revenue']) * 100 : 0;

// Get categories for filter
$categories = get_terms(array(
    'taxonomy' => 'product_cat',
    'hide_empty' => true
));
?>

<div class="wcar-profit-by-product">
    <!-- Header -->
    <div class="wcar-report-header">
        <h2><?php _e('Profit by Product', 'wc-advanced-reporting'); ?></h2>

        <!-- Filters -->
        <div class="wcar-filters">
            <form method="get" action="">
                <input type="hidden" name="page" value="wc-advanced-reports">
                <input type="hidden" name="tab" value="profit">
                <input type="hidden" name="report" value="by-product">

                <!-- Date Range -->
                <select name="date_range" id="wcar-date-range">
                    <option value="7days" <?php selected($date_range, '7days'); ?>><?php _e('Last 7 Days', 'wc-advanced-reporting'); ?></option>
                    <option value="30days" <?php selected($date_range, '30days'); ?>><?php _e('Last 30 Days', 'wc-advanced-reporting'); ?></option>
                    <option value="3months" <?php selected($date_range, '3months'); ?>><?php _e('Last 3 Months', 'wc-advanced-reporting'); ?></option>
                    <option value="6months" <?php selected($date_range, '6months'); ?>><?php _e('Last 6 Months', 'wc-advanced-reporting'); ?></option>
                    <option value="1year" <?php selected($date_range, '1year'); ?>><?php _e('Last Year', 'wc-advanced-reporting'); ?></option>
                    <option value="custom" <?php selected($date_range, 'custom'); ?>><?php _e('Custom Range', 'wc-advanced-reporting'); ?></option>
                </select>

                <div id="wcar-custom-dates" style="<?php echo $date_range !== 'custom' ? 'display:none;' : ''; ?>">
                    <input type="date" name="start_date" value="<?php echo esc_attr($custom_start); ?>">
                    <input type="date" name="end_date" value="<?php echo esc_attr($custom_end); ?>">
                </div>

                <!-- Category Filter -->
                <select name="category">
                    <option value=""><?php _e('All Categories', 'wc-advanced-reporting'); ?></option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category->term_id; ?>" <?php selected($category_id, $category->term_id); ?>>
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="button button-primary"><?php _e('Filter', 'wc-advanced-reporting'); ?></button>
                <button type="button" class="button wcar-export-btn">
                    <span class="dashicons dashicons-download"></span> <?php _e('Export CSV', 'wc-advanced-reporting'); ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Summary Stats -->
    <div class="wcar-summary-stats">
        <div class="wcar-stat">
            <label><?php _e('Total Revenue:', 'wc-advanced-reporting'); ?></label>
            <span><?php echo wc_price($totals['revenue']); ?></span>
        </div>
        <div class="wcar-stat">
            <label><?php _e('Total COGS:', 'wc-advanced-reporting'); ?></label>
            <span><?php echo wc_price($totals['cogs']); ?></span>
        </div>
        <div class="wcar-stat">
            <label><?php _e('Gross Profit:', 'wc-advanced-reporting'); ?></label>
            <span><?php echo wc_price($totals['gross_profit']); ?></span>
        </div>
        <div class="wcar-stat">
            <label><?php _e('Net Profit:', 'wc-advanced-reporting'); ?></label>
            <span><?php echo wc_price($totals['net_profit']); ?></span>
        </div>
        <div class="wcar-stat">
            <label><?php _e('Avg Margin:', 'wc-advanced-reporting'); ?></label>
            <span><?php echo round($totals['margin'], 2); ?>%</span>
        </div>
    </div>

    <!-- Products Table -->
    <div class="wcar-table-container">
        <table class="wcar-data-table wcar-sortable" id="wcar-products-profit-table">
            <thead>
                <tr>
                    <th class="sortable" data-sort="product_name">
                        <?php _e('Product', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('product_name', $sort_by, $order); ?>
                    </th>
                    <th class="sortable" data-sort="quantity">
                        <?php _e('Qty Sold', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('quantity', $sort_by, $order); ?>
                    </th>
                    <th class="sortable" data-sort="revenue">
                        <?php _e('Revenue', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('revenue', $sort_by, $order); ?>
                    </th>
                    <th class="sortable" data-sort="cogs">
                        <?php _e('COGS', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('cogs', $sort_by, $order); ?>
                    </th>
                    <th class="sortable" data-sort="gross_profit">
                        <?php _e('Gross Profit', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('gross_profit', $sort_by, $order); ?>
                    </th>
                    <th class="sortable" data-sort="margin_percent">
                        <?php _e('Margin %', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('margin_percent', $sort_by, $order); ?>
                    </th>
                    <th><?php _e('Refunds', 'wc-advanced-reporting'); ?></th>
                    <th class="sortable" data-sort="net_profit">
                        <?php _e('Net Profit', 'wc-advanced-reporting'); ?>
                        <?php echo wcar_get_sort_icon('net_profit', $sort_by, $order); ?>
                    </th>
                    <th><?php _e('Actions', 'wc-advanced-reporting'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products_profit)): ?>
                    <tr>
                        <td colspan="9" class="text-center">
                            <?php _e('No products found for the selected criteria.', 'wc-advanced-reporting'); ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products_profit as $product): ?>
                        <tr class="<?php echo $product['margin_percent'] < 0 ? 'negative-margin' : ''; ?>">
                            <td>
                                <a href="<?php echo admin_url('post.php?post=' . $product['product_id'] . '&action=edit'); ?>" target="_blank">
                                    <?php echo esc_html($product['product_name']); ?>
                                </a>
                            </td>
                            <td><?php echo number_format($product['quantity']); ?></td>
                            <td><?php echo wc_price($product['revenue']); ?></td>
                            <td><?php echo wc_price($product['cogs']); ?></td>
                            <td class="<?php echo $product['gross_profit'] < 0 ? 'negative' : ''; ?>">
                                <?php echo wc_price($product['gross_profit']); ?>
                            </td>
                            <td>
                                <span class="wcar-margin-badge <?php echo wcar_get_margin_class($product['margin_percent']); ?>">
                                    <?php echo $product['margin_percent']; ?>%
                                </span>
                            </td>
                            <td><?php echo $product['refunds'] > 0 ? wc_price($product['refunds']) : '-'; ?></td>
                            <td class="<?php echo $product['net_profit'] < 0 ? 'negative' : ''; ?>">
                                <strong><?php echo wc_price($product['net_profit']); ?></strong>
                            </td>
                            <td>
                                <button class="button button-small wcar-view-details" data-product-id="<?php echo $product['product_id']; ?>">
                                    <?php _e('Details', 'wc-advanced-reporting'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="totals-row">
                    <th><?php _e('Totals', 'wc-advanced-reporting'); ?></th>
                    <th>-</th>
                    <th><?php echo wc_price($totals['revenue']); ?></th>
                    <th><?php echo wc_price($totals['cogs']); ?></th>
                    <th><?php echo wc_price($totals['gross_profit']); ?></th>
                    <th><?php echo round($totals['margin'], 2); ?>%</th>
                    <th><?php echo wc_price($totals['refunds']); ?></th>
                    <th><strong><?php echo wc_price($totals['net_profit']); ?></strong></th>
                    <th>-</th>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- Product Details Modal -->
    <div id="wcar-product-details-modal" class="wcar-modal" style="display:none;">
        <div class="wcar-modal-content">
            <span class="wcar-modal-close">&times;</span>
            <h3><?php _e('Product Profit Details', 'wc-advanced-reporting'); ?></h3>
            <div id="wcar-product-details-content">
                <!-- Content loaded via AJAX -->
            </div>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    // Date range selector
    $('#wcar-date-range').on('change', function() {
        if ($(this).val() === 'custom') {
            $('#wcar-custom-dates').show();
        } else {
            $('#wcar-custom-dates').hide();
        }
    });

    // Sortable columns
    $('.sortable').on('click', function() {
        var sort = $(this).data('sort');
        var currentSort = '<?php echo $sort_by; ?>';
        var currentOrder = '<?php echo $order; ?>';
        var newOrder = (sort === currentSort && currentOrder === 'desc') ? 'asc' : 'desc';

        var url = new URL(window.location);
        url.searchParams.set('sort', sort);
        url.searchParams.set('order', newOrder);
        window.location = url.toString();
    });

    // View details
    $('.wcar-view-details').on('click', function() {
        var productId = $(this).data('product-id');
        var modal = $('#wcar-product-details-modal');

        // Load details via AJAX
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'wcar_get_product_profit_details',
                product_id: productId,
                start_date: '<?php echo $dates['start']; ?>',
                end_date: '<?php echo $dates['end']; ?>',
                nonce: '<?php echo wp_create_nonce('wcar_admin_nonce'); ?>'
            },
            beforeSend: function() {
                $('#wcar-product-details-content').html('<p><?php _e('Loading...', 'wc-advanced-reporting'); ?></p>');
                modal.show();
            },
            success: function(response) {
                if (response.success) {
                    $('#wcar-product-details-content').html(response.data.html);
                } else {
                    $('#wcar-product-details-content').html('<p><?php _e('Error loading details', 'wc-advanced-reporting'); ?></p>');
                }
            }
        });
    });

    // Close modal
    $('.wcar-modal-close').on('click', function() {
        $('.wcar-modal').hide();
    });

    $(window).on('click', function(e) {
        if ($(e.target).hasClass('wcar-modal')) {
            $('.wcar-modal').hide();
        }
    });

    // Export CSV
    $('.wcar-export-btn').on('click', function() {
        var params = new URLSearchParams({
            action: 'wcar_export_profit_products',
            date_range: '<?php echo $date_range; ?>',
            start_date: '<?php echo $dates['start']; ?>',
            end_date: '<?php echo $dates['end']; ?>',
            category: '<?php echo $category_id; ?>',
            nonce: '<?php echo wp_create_nonce('wcar_export'); ?>'
        });

        window.location.href = '<?php echo admin_url('admin-ajax.php'); ?>?' + params.toString();
    });
});
</script>

<style>
.wcar-profit-by-product {
    padding: 20px;
    background: #f1f1f1;
}

.wcar-report-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    background: white;
    padding: 15px 20px;
    border-radius: 5px;
}

.wcar-filters form {
    display: flex;
    gap: 10px;
    align-items: center;
}

.wcar-summary-stats {
    display: flex;
    gap: 30px;
    background: white;
    padding: 15px 20px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-stat {
    display: flex;
    flex-direction: column;
}

.wcar-stat label {
    font-size: 12px;
    color: #666;
    margin-bottom: 5px;
}

.wcar-stat span {
    font-size: 18px;
    font-weight: bold;
    color: #333;
}

.wcar-table-container {
    background: white;
    padding: 20px;
    border-radius: 5px;
    overflow-x: auto;
}

.wcar-data-table {
    width: 100%;
    border-collapse: collapse;
}

.wcar-data-table th {
    background: #f8f8f8;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    border-bottom: 2px solid #ddd;
    white-space: nowrap;
}

.wcar-data-table th.sortable {
    cursor: pointer;
    user-select: none;
}

.wcar-data-table th.sortable:hover {
    background: #f0f0f0;
}

.wcar-data-table td {
    padding: 12px;
    border-bottom: 1px solid #eee;
}

.wcar-data-table tbody tr:hover {
    background: #f9f9f9;
}

.wcar-data-table .negative-margin {
    background: #fff5f5;
}

.wcar-data-table .negative {
    color: #dc3232;
}

.wcar-data-table .totals-row {
    background: #f0f0f0;
    font-weight: bold;
}

.wcar-margin-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 500;
}

.wcar-margin-badge.excellent {
    background: #d4f4dd;
    color: #1e7e34;
}

.wcar-margin-badge.good {
    background: #d1ecf1;
    color: #0c5460;
}

.wcar-margin-badge.average {
    background: #fff3cd;
    color: #856404;
}

.wcar-margin-badge.low {
    background: #f8d7da;
    color: #721c24;
}

.wcar-margin-badge.negative {
    background: #dc3232;
    color: white;
}

.wcar-modal {
    position: fixed;
    z-index: 999999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
}

.wcar-modal-content {
    background: white;
    margin: 5% auto;
    padding: 20px;
    width: 80%;
    max-width: 600px;
    border-radius: 5px;
    position: relative;
}

.wcar-modal-close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.wcar-modal-close:hover {
    color: #000;
}

.text-center {
    text-align: center;
}

.button-small {
    padding: 3px 8px !important;
    font-size: 12px !important;
}

@media (max-width: 768px) {
    .wcar-report-header {
        flex-direction: column;
        gap: 15px;
    }

    .wcar-filters form {
        flex-wrap: wrap;
    }

    .wcar-summary-stats {
        flex-wrap: wrap;
    }

    .wcar-table-container {
        overflow-x: scroll;
    }
}
</style>

<?php
/**
 * Helper function to get margin class
 */
function wcar_get_margin_class($margin) {
    if ($margin < 0) return 'negative';
    if ($margin >= 40) return 'excellent';
    if ($margin >= 25) return 'good';
    if ($margin >= 15) return 'average';
    return 'low';
}

/**
 * Helper function to get sort icon
 */
function wcar_get_sort_icon($column, $current_sort, $current_order) {
    if ($column === $current_sort) {
        return $current_order === 'asc' ? ' ↑' : ' ↓';
    }
    return '';
}
?>