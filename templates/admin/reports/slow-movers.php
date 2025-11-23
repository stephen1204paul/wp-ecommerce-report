<?php
/**
 * Slow Moving Inventory Report Template
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get inventory reports instance
$inventory_reports = new WCAR_Inventory_Reports();

// Get parameters
$threshold_days = isset($_GET['threshold']) ? intval($_GET['threshold']) : 90;
$sort_by = isset($_GET['sort_by']) ? sanitize_text_field($_GET['sort_by']) : 'days_since_sale';
$category = isset($_GET['category']) ? intval($_GET['category']) : '';

// Get slow-moving inventory
$slow_movers = $inventory_reports->get_slow_moving_inventory($threshold_days);

// Apply category filter if needed
if (!empty($category)) {
    $slow_movers = array_filter($slow_movers, function($product) use ($category) {
        $terms = get_the_terms($product['product_id'], 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                if ($term->term_id == $category) {
                    return true;
                }
            }
        }
        return false;
    });
}

// Sort results
usort($slow_movers, function($a, $b) use ($sort_by) {
    switch ($sort_by) {
        case 'stock_value':
            return $b['stock_value'] - $a['stock_value'];
        case 'stock_quantity':
            return $b['stock_quantity'] - $a['stock_quantity'];
        case 'days_since_sale':
        default:
            return $b['days_since_sale'] - $a['days_since_sale'];
    }
});

// Calculate totals
$total_products = count($slow_movers);
$total_value = array_sum(array_column($slow_movers, 'stock_value'));
$total_units = array_sum(array_column($slow_movers, 'stock_quantity'));

// Group by recommendation
$clearance_items = array_filter($slow_movers, function($p) {
    return $p['days_since_sale'] > 180;
});
$promotion_items = array_filter($slow_movers, function($p) {
    return $p['days_since_sale'] > 90 && $p['days_since_sale'] <= 180;
});
$monitor_items = array_filter($slow_movers, function($p) {
    return $p['days_since_sale'] <= 90;
});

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
        case 'apply_discount':
            if (isset($_POST['discount_percentage'])) {
                $discount = floatval($_POST['discount_percentage']);
                foreach ($product_ids as $product_id) {
                    $regular_price = get_post_meta($product_id, '_regular_price', true);
                    $sale_price = $regular_price * (1 - $discount / 100);
                    update_post_meta($product_id, '_sale_price', $sale_price);
                }
                echo '<div class="notice notice-success"><p>' .
                     sprintf(esc_html__('%d%% discount applied to selected products.', 'wcar'), $discount) .
                     '</p></div>';
            }
            break;

        case 'mark_for_clearance':
            foreach ($product_ids as $product_id) {
                update_post_meta($product_id, '_clearance_item', 'yes');
                // Add a clearance tag
                wp_set_object_terms($product_id, 'clearance', 'product_tag', true);
            }
            echo '<div class="notice notice-success"><p>' .
                 esc_html__('Selected products marked for clearance.', 'wcar') .
                 '</p></div>';
            break;
    }
}
?>

<div class="wcar-slow-movers wrap">
    <h1>
        <?php esc_html_e('Slow-Moving Inventory Report', 'wcar'); ?>
        <a href="<?php echo esc_url(add_query_arg('export', 'csv', $_SERVER['REQUEST_URI'])); ?>" class="page-title-action">
            <?php esc_html_e('Export CSV', 'wcar'); ?>
        </a>
    </h1>

    <!-- Summary Cards -->
    <div class="summary-section">
        <div class="summary-card total">
            <div class="card-icon">
                <span class="dashicons dashicons-products"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Total Slow Movers', 'wcar'); ?></h3>
                <div class="card-value"><?php echo number_format($total_products); ?></div>
                <div class="card-detail">
                    <?php printf(esc_html__('%d total units', 'wcar'), $total_units); ?>
                </div>
            </div>
        </div>

        <div class="summary-card value">
            <div class="card-icon">
                <span class="dashicons dashicons-chart-pie"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Tied-Up Value', 'wcar'); ?></h3>
                <div class="card-value"><?php echo wc_price($total_value); ?></div>
                <div class="card-detail"><?php esc_html_e('In slow-moving inventory', 'wcar'); ?></div>
            </div>
        </div>

        <div class="summary-card clearance">
            <div class="card-icon">
                <span class="dashicons dashicons-tag"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Need Clearance', 'wcar'); ?></h3>
                <div class="card-value"><?php echo count($clearance_items); ?></div>
                <div class="card-detail">
                    <?php echo wc_price(array_sum(array_column($clearance_items, 'stock_value'))); ?>
                    <?php esc_html_e('value', 'wcar'); ?>
                </div>
            </div>
        </div>

        <div class="summary-card promotion">
            <div class="card-icon">
                <span class="dashicons dashicons-megaphone"></span>
            </div>
            <div class="card-content">
                <h3><?php esc_html_e('Need Promotion', 'wcar'); ?></h3>
                <div class="card-value"><?php echo count($promotion_items); ?></div>
                <div class="card-detail">
                    <?php echo wc_price(array_sum(array_column($promotion_items, 'stock_value'))); ?>
                    <?php esc_html_e('value', 'wcar'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="wcar-filters">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-slow-movers" />

            <div class="filter-row">
                <div class="filter-item">
                    <label><?php esc_html_e('Days Threshold:', 'wcar'); ?></label>
                    <select name="threshold">
                        <option value="30" <?php selected($threshold_days, 30); ?>><?php esc_html_e('30 Days', 'wcar'); ?></option>
                        <option value="60" <?php selected($threshold_days, 60); ?>><?php esc_html_e('60 Days', 'wcar'); ?></option>
                        <option value="90" <?php selected($threshold_days, 90); ?>><?php esc_html_e('90 Days', 'wcar'); ?></option>
                        <option value="180" <?php selected($threshold_days, 180); ?>><?php esc_html_e('180 Days', 'wcar'); ?></option>
                        <option value="365" <?php selected($threshold_days, 365); ?>><?php esc_html_e('1 Year', 'wcar'); ?></option>
                    </select>
                </div>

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
                    <label><?php esc_html_e('Sort By:', 'wcar'); ?></label>
                    <select name="sort_by">
                        <option value="days_since_sale" <?php selected($sort_by, 'days_since_sale'); ?>><?php esc_html_e('Days Since Sale', 'wcar'); ?></option>
                        <option value="stock_value" <?php selected($sort_by, 'stock_value'); ?>><?php esc_html_e('Stock Value', 'wcar'); ?></option>
                        <option value="stock_quantity" <?php selected($sort_by, 'stock_quantity'); ?>><?php esc_html_e('Stock Quantity', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <button type="submit" class="button"><?php esc_html_e('Apply Filters', 'wcar'); ?></button>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-slow-movers')); ?>" class="button">
                        <?php esc_html_e('Reset', 'wcar'); ?>
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Stock Age Analysis -->
    <div class="stock-age-analysis">
        <h2><?php esc_html_e('Stock Age Distribution', 'wcar'); ?></h2>
        <div class="age-chart">
            <?php
            $age_groups = array(
                '0-30' => 0,
                '31-60' => 0,
                '61-90' => 0,
                '91-180' => 0,
                '180+' => 0
            );

            foreach ($slow_movers as $product) {
                $days = $product['days_since_sale'];
                if ($days <= 30) $age_groups['0-30']++;
                elseif ($days <= 60) $age_groups['31-60']++;
                elseif ($days <= 90) $age_groups['61-90']++;
                elseif ($days <= 180) $age_groups['91-180']++;
                else $age_groups['180+']++;
            }

            $max_count = max(1, max($age_groups));
            ?>

            <div class="age-bars">
                <?php foreach ($age_groups as $range => $count): ?>
                <div class="age-bar">
                    <div class="bar-label"><?php echo esc_html($range); ?> <?php esc_html_e('days', 'wcar'); ?></div>
                    <div class="bar-container">
                        <div class="bar-fill" style="width: <?php echo ($count / $max_count) * 100; ?>%"></div>
                    </div>
                    <div class="bar-value"><?php echo esc_html($count); ?> <?php esc_html_e('products', 'wcar'); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Slow Movers Table -->
    <?php if (empty($slow_movers)): ?>
        <div class="no-slow-movers">
            <span class="dashicons dashicons-yes-alt"></span>
            <h2><?php esc_html_e('No Slow-Moving Inventory Found', 'wcar'); ?></h2>
            <p><?php printf(esc_html__('All products have been sold within the last %d days.', 'wcar'), $threshold_days); ?></p>
        </div>
    <?php else: ?>

    <form method="post" action="">
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <select name="bulk_action" id="bulk_action">
                    <option value=""><?php esc_html_e('Bulk Actions', 'wcar'); ?></option>
                    <option value="apply_discount"><?php esc_html_e('Apply Discount', 'wcar'); ?></option>
                    <option value="mark_for_clearance"><?php esc_html_e('Mark for Clearance', 'wcar'); ?></option>
                </select>
                <input type="number" name="discount_percentage" id="discount_percentage" placeholder="%" style="width: 60px; display: none;" min="5" max="90" />
                <input type="submit" class="button action" value="<?php esc_attr_e('Apply', 'wcar'); ?>" />
            </div>
        </div>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <td class="check-column">
                        <input type="checkbox" id="cb-select-all" />
                    </td>
                    <th><?php esc_html_e('Product', 'wcar'); ?></th>
                    <th><?php esc_html_e('Last Sale Date', 'wcar'); ?></th>
                    <th><?php esc_html_e('Days Since Sale', 'wcar'); ?></th>
                    <th><?php esc_html_e('Stock Quantity', 'wcar'); ?></th>
                    <th><?php esc_html_e('Stock Value', 'wcar'); ?></th>
                    <th><?php esc_html_e('Recommendation', 'wcar'); ?></th>
                    <th><?php esc_html_e('Actions', 'wcar'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($slow_movers as $product): ?>
                <tr class="slow-mover-row">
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
                            <span class="quick-discount">
                                <a href="#" onclick="applyQuickDiscount(<?php echo esc_attr($product['product_id']); ?>); return false;">
                                    <?php esc_html_e('Quick Discount', 'wcar'); ?>
                                </a>
                            </span>
                        </div>
                    </td>
                    <td>
                        <?php if ($product['last_sale_date']): ?>
                            <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($product['last_sale_date']))); ?>
                        <?php else: ?>
                            <span class="no-sales"><?php esc_html_e('Never', 'wcar'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="days-count <?php echo $product['days_since_sale'] > 180 ? 'critical' : ($product['days_since_sale'] > 90 ? 'warning' : ''); ?>">
                            <?php
                            if ($product['days_since_sale'] >= 999) {
                                esc_html_e('Never sold', 'wcar');
                            } else {
                                echo esc_html($product['days_since_sale']);
                            }
                            ?>
                        </span>
                    </td>
                    <td><?php echo esc_html($product['stock_quantity']); ?></td>
                    <td><?php echo wc_price($product['stock_value']); ?></td>
                    <td>
                        <div class="recommendation">
                            <?php echo esc_html($product['recommendation']); ?>
                            <?php if ($product['days_since_sale'] > 365): ?>
                                <span class="recommendation-badge discontinue"><?php esc_html_e('Discontinue', 'wcar'); ?></span>
                            <?php elseif ($product['days_since_sale'] > 180): ?>
                                <span class="recommendation-badge clearance"><?php esc_html_e('Clearance', 'wcar'); ?></span>
                            <?php elseif ($product['days_since_sale'] > 90): ?>
                                <span class="recommendation-badge discount"><?php esc_html_e('Discount', 'wcar'); ?></span>
                            <?php else: ?>
                                <span class="recommendation-badge monitor"><?php esc_html_e('Monitor', 'wcar'); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="button button-small" onclick="createPromotion(<?php echo esc_attr($product['product_id']); ?>)">
                            <?php esc_html_e('Create Promotion', 'wcar'); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </form>

    <?php endif; ?>

    <!-- Markdown Strategies -->
    <div class="markdown-strategies">
        <h2><?php esc_html_e('Markdown Strategy Guidelines', 'wcar'); ?></h2>

        <div class="strategy-cards">
            <div class="strategy-card">
                <h3><?php esc_html_e('30-90 Days Old', 'wcar'); ?></h3>
                <div class="strategy-content">
                    <p><?php esc_html_e('Light Promotion', 'wcar'); ?></p>
                    <ul>
                        <li><?php esc_html_e('10-15% discount', 'wcar'); ?></li>
                        <li><?php esc_html_e('Feature in newsletter', 'wcar'); ?></li>
                        <li><?php esc_html_e('Bundle with popular items', 'wcar'); ?></li>
                    </ul>
                </div>
            </div>

            <div class="strategy-card">
                <h3><?php esc_html_e('90-180 Days Old', 'wcar'); ?></h3>
                <div class="strategy-content">
                    <p><?php esc_html_e('Moderate Discount', 'wcar'); ?></p>
                    <ul>
                        <li><?php esc_html_e('20-30% discount', 'wcar'); ?></li>
                        <li><?php esc_html_e('Flash sale events', 'wcar'); ?></li>
                        <li><?php esc_html_e('Buy one get one offers', 'wcar'); ?></li>
                    </ul>
                </div>
            </div>

            <div class="strategy-card">
                <h3><?php esc_html_e('180+ Days Old', 'wcar'); ?></h3>
                <div class="strategy-content">
                    <p><?php esc_html_e('Aggressive Clearance', 'wcar'); ?></p>
                    <ul>
                        <li><?php esc_html_e('40-50% discount', 'wcar'); ?></li>
                        <li><?php esc_html_e('Clearance section', 'wcar'); ?></li>
                        <li><?php esc_html_e('Consider liquidation', 'wcar'); ?></li>
                    </ul>
                </div>
            </div>

            <div class="strategy-card">
                <h3><?php esc_html_e('365+ Days Old', 'wcar'); ?></h3>
                <div class="strategy-content">
                    <p><?php esc_html_e('Discontinue/Liquidate', 'wcar'); ?></p>
                    <ul>
                        <li><?php esc_html_e('60-70% discount', 'wcar'); ?></li>
                        <li><?php esc_html_e('Donate for tax benefits', 'wcar'); ?></li>
                        <li><?php esc_html_e('Remove from catalog', 'wcar'); ?></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-slow-movers {
    padding: 20px;
}

.summary-section {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.summary-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    align-items: center;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.card-icon {
    font-size: 36px;
    margin-right: 15px;
    color: #666;
}

.summary-card.clearance .card-icon {
    color: #d54e21;
}

.summary-card.promotion .card-icon {
    color: #ff9800;
}

.summary-card.value .card-icon {
    color: #4caf50;
}

.card-content h3 {
    margin: 0 0 10px 0;
    font-size: 14px;
    color: #666;
}

.card-value {
    font-size: 28px;
    font-weight: bold;
    color: #333;
}

.card-detail {
    font-size: 12px;
    color: #999;
    margin-top: 5px;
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

.stock-age-analysis {
    background: #fff;
    padding: 25px;
    margin-bottom: 30px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.age-bars {
    display: flex;
    gap: 20px;
    margin-top: 20px;
}

.age-bar {
    flex: 1;
    text-align: center;
}

.bar-label {
    font-size: 12px;
    color: #666;
    margin-bottom: 5px;
}

.bar-container {
    height: 100px;
    background: #f0f0f0;
    border-radius: 4px;
    position: relative;
    margin-bottom: 5px;
}

.bar-fill {
    background: linear-gradient(to top, #ff9800, #ffc107);
    border-radius: 4px;
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    transition: height 0.3s ease;
}

.bar-value {
    font-size: 14px;
    font-weight: bold;
}

.no-slow-movers {
    background: #fff;
    padding: 60px;
    text-align: center;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.no-slow-movers .dashicons {
    font-size: 64px;
    color: #4caf50;
}

.no-sales {
    color: #999;
    font-style: italic;
}

.days-count {
    font-weight: bold;
    font-size: 16px;
}

.days-count.warning {
    color: #ff9800;
}

.days-count.critical {
    color: #d54e21;
}

.recommendation {
    font-size: 13px;
}

.recommendation-badge {
    display: inline-block;
    padding: 3px 6px;
    border-radius: 3px;
    font-size: 10px;
    font-weight: 600;
    text-transform: uppercase;
    margin-left: 5px;
}

.recommendation-badge.discontinue {
    background: #d54e21;
    color: white;
}

.recommendation-badge.clearance {
    background: #ff5722;
    color: white;
}

.recommendation-badge.discount {
    background: #ff9800;
    color: white;
}

.recommendation-badge.monitor {
    background: #2196f3;
    color: white;
}

.markdown-strategies {
    margin-top: 40px;
    background: #fff;
    padding: 25px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.strategy-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.strategy-card {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 4px;
    border-left: 4px solid #0073aa;
}

.strategy-card h3 {
    margin-top: 0;
    color: #333;
}

.strategy-content p {
    font-weight: bold;
    color: #666;
    margin-bottom: 10px;
}

.strategy-content ul {
    margin: 0;
    padding-left: 20px;
}

.strategy-content li {
    margin-bottom: 5px;
    color: #666;
    font-size: 14px;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Select all checkboxes
    $('#cb-select-all').on('click', function() {
        $('input[name="product_ids[]"]').prop('checked', this.checked);
    });

    // Show/hide discount input
    $('#bulk_action').on('change', function() {
        if ($(this).val() === 'apply_discount') {
            $('#discount_percentage').show();
        } else {
            $('#discount_percentage').hide();
        }
    });
});

function applyQuickDiscount(productId) {
    var discount = prompt('Enter discount percentage (5-90):', '25');
    if (discount && !isNaN(discount) && discount >= 5 && discount <= 90) {
        // In a real implementation, this would be handled via AJAX
        alert('Applying ' + discount + '% discount to product ' + productId);
        // Would update via AJAX and refresh the page
    }
}

function createPromotion(productId) {
    // In a real implementation, this would open a modal or redirect to promotion creation
    if (confirm('Create a promotion campaign for this product?')) {
        window.location.href = '<?php echo admin_url('post-new.php?post_type=shop_coupon&product_id='); ?>' + productId;
    }
}
</script>

<?php
// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="slow-movers-' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Headers
    fputcsv($output, array(
        'Product ID',
        'Product Name',
        'Last Sale Date',
        'Days Since Sale',
        'Stock Quantity',
        'Stock Value',
        'Recommendation'
    ));

    // Data
    foreach ($slow_movers as $product) {
        fputcsv($output, array(
            $product['product_id'],
            $product['product_name'],
            $product['last_sale_date'] ?: 'Never',
            $product['days_since_sale'] >= 999 ? 'Never sold' : $product['days_since_sale'],
            $product['stock_quantity'],
            $product['stock_value'],
            strip_tags($product['recommendation'])
        ));
    }

    fclose($output);
    exit;
}
?>