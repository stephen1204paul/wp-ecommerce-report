<?php
/**
 * Inventory Overview Template
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get inventory reports instance
$inventory_reports = new WCAR_Inventory_Reports();

// Get overview data
$stock_value = $inventory_reports->get_stock_value();
$stock_levels = $inventory_reports->get_stock_levels();
$inventory_turnover = $inventory_reports->get_inventory_turnover();
$sell_through_rate = $inventory_reports->get_sell_through_rate();
$reorder_recommendations = $inventory_reports->get_reorder_recommendations();
$slow_movers = $inventory_reports->get_slow_moving_inventory(90);

// Calculate stock status counts
$in_stock_count = count(array_filter($stock_levels, function($p) { return $p['status'] === 'in_stock'; }));
$low_stock_count = count(array_filter($stock_levels, function($p) { return $p['status'] === 'low_stock'; }));
$out_of_stock_count = count(array_filter($stock_levels, function($p) { return $p['status'] === 'out_of_stock'; }));

// Calculate lost sales
$lost_sales = $inventory_reports->get_lost_sales_estimate();
?>

<div class="wcar-inventory-overview wrap">
    <h1><?php esc_html_e('Inventory Overview', 'wcar'); ?></h1>

    <!-- Key Metrics Cards -->
    <div class="wcar-metrics-row">
        <div class="wcar-metric-card">
            <div class="metric-icon">
                <span class="dashicons dashicons-chart-pie"></span>
            </div>
            <div class="metric-content">
                <h3><?php esc_html_e('Total Stock Value', 'wcar'); ?></h3>
                <div class="metric-value">
                    <?php echo wc_price($stock_value['total_value']); ?>
                </div>
                <div class="metric-detail">
                    <?php printf(
                        esc_html__('%d products, %d units', 'wcar'),
                        $stock_value['total_products'],
                        $stock_value['total_units']
                    ); ?>
                </div>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="metric-icon">
                <span class="dashicons dashicons-update"></span>
            </div>
            <div class="metric-content">
                <h3><?php esc_html_e('Inventory Turnover', 'wcar'); ?></h3>
                <div class="metric-value">
                    <?php echo number_format($inventory_turnover, 1); ?>x
                </div>
                <div class="metric-detail">
                    <?php
                    if ($inventory_turnover > 0) {
                        $days_in_inventory = 365 / $inventory_turnover;
                        printf(
                            esc_html__('Avg %d days in inventory', 'wcar'),
                            round($days_in_inventory)
                        );
                    }
                    ?>
                </div>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="metric-icon">
                <span class="dashicons dashicons-performance"></span>
            </div>
            <div class="metric-content">
                <h3><?php esc_html_e('Sell-Through Rate', 'wcar'); ?></h3>
                <div class="metric-value">
                    <?php echo number_format($sell_through_rate, 1); ?>%
                </div>
                <div class="metric-detail">
                    <?php esc_html_e('Last 30 days', 'wcar'); ?>
                </div>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="metric-icon warning">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <div class="metric-content">
                <h3><?php esc_html_e('Est. Lost Sales', 'wcar'); ?></h3>
                <div class="metric-value text-warning">
                    <?php echo wc_price($lost_sales); ?>
                </div>
                <div class="metric-detail">
                    <?php esc_html_e('Due to stockouts', 'wcar'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Stock Status Summary -->
    <div class="wcar-stock-status-summary">
        <h2><?php esc_html_e('Stock Status Summary', 'wcar'); ?></h2>

        <div class="status-cards">
            <div class="status-card in-stock">
                <div class="status-count"><?php echo esc_html($in_stock_count); ?></div>
                <div class="status-label"><?php esc_html_e('In Stock', 'wcar'); ?></div>
                <div class="status-bar">
                    <div class="status-fill" style="width: <?php echo esc_attr(($in_stock_count / count($stock_levels)) * 100); ?>%"></div>
                </div>
            </div>

            <div class="status-card low-stock">
                <div class="status-count"><?php echo esc_html($low_stock_count); ?></div>
                <div class="status-label"><?php esc_html_e('Low Stock', 'wcar'); ?></div>
                <div class="status-bar">
                    <div class="status-fill" style="width: <?php echo esc_attr(($low_stock_count / count($stock_levels)) * 100); ?>%"></div>
                </div>
            </div>

            <div class="status-card out-of-stock">
                <div class="status-count"><?php echo esc_html($out_of_stock_count); ?></div>
                <div class="status-label"><?php esc_html_e('Out of Stock', 'wcar'); ?></div>
                <div class="status-bar">
                    <div class="status-fill" style="width: <?php echo esc_attr(($out_of_stock_count / count($stock_levels)) * 100); ?>%"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="wcar-quick-actions">
        <h2><?php esc_html_e('Quick Actions', 'wcar'); ?></h2>

        <div class="action-cards">
            <!-- Urgent Reorders -->
            <?php if (!empty($reorder_recommendations)): ?>
                <?php $urgent_reorders = array_filter($reorder_recommendations, function($r) { return $r['urgency'] === 'high'; }); ?>
                <?php if (!empty($urgent_reorders)): ?>
                <div class="action-card urgent">
                    <div class="action-header">
                        <span class="dashicons dashicons-cart"></span>
                        <h3><?php esc_html_e('Urgent Reorders Required', 'wcar'); ?></h3>
                        <span class="badge"><?php echo count($urgent_reorders); ?></span>
                    </div>
                    <div class="action-content">
                        <p><?php esc_html_e('Products requiring immediate reorder:', 'wcar'); ?></p>
                        <ul class="product-list">
                            <?php foreach (array_slice($urgent_reorders, 0, 5) as $product): ?>
                                <li>
                                    <span class="product-name"><?php echo esc_html($product['product_name']); ?></span>
                                    <span class="stock-info">
                                        <?php printf(
                                            esc_html__('%d units left, %d days remaining', 'wcar'),
                                            $product['current_stock'],
                                            $product['days_until_stockout']
                                        ); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-reorder-report')); ?>" class="button button-primary">
                            <?php esc_html_e('View All Reorder Recommendations', 'wcar'); ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Slow Moving Inventory -->
            <?php if (!empty($slow_movers)): ?>
            <div class="action-card warning">
                <div class="action-header">
                    <span class="dashicons dashicons-clock"></span>
                    <h3><?php esc_html_e('Slow-Moving Inventory', 'wcar'); ?></h3>
                    <span class="badge"><?php echo count($slow_movers); ?></span>
                </div>
                <div class="action-content">
                    <p><?php esc_html_e('Products not selling well:', 'wcar'); ?></p>
                    <ul class="product-list">
                        <?php
                        $total_tied_value = array_sum(array_column($slow_movers, 'stock_value'));
                        foreach (array_slice($slow_movers, 0, 5) as $product):
                        ?>
                            <li>
                                <span class="product-name"><?php echo esc_html($product['product_name']); ?></span>
                                <span class="stock-info">
                                    <?php printf(
                                        esc_html__('%d days since last sale', 'wcar'),
                                        $product['days_since_sale']
                                    ); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="tied-value">
                        <?php printf(
                            esc_html__('Total value tied up: %s', 'wcar'),
                            wc_price($total_tied_value)
                        ); ?>
                    </p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-slow-movers')); ?>" class="button">
                        <?php esc_html_e('Review Slow Movers', 'wcar'); ?>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <!-- ABC Analysis -->
            <div class="action-card info">
                <div class="action-header">
                    <span class="dashicons dashicons-chart-bar"></span>
                    <h3><?php esc_html_e('ABC Analysis', 'wcar'); ?></h3>
                </div>
                <div class="action-content">
                    <p><?php esc_html_e('Optimize inventory by product importance', 'wcar'); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-abc-analysis')); ?>" class="button">
                        <?php esc_html_e('View ABC Analysis', 'wcar'); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Report Links -->
    <div class="wcar-report-links">
        <h2><?php esc_html_e('Detailed Reports', 'wcar'); ?></h2>

        <div class="report-grid">
            <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-stock-levels')); ?>" class="report-link">
                <span class="dashicons dashicons-list-view"></span>
                <span><?php esc_html_e('Stock Levels', 'wcar'); ?></span>
            </a>

            <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-abc-analysis')); ?>" class="report-link">
                <span class="dashicons dashicons-chart-bar"></span>
                <span><?php esc_html_e('ABC Analysis', 'wcar'); ?></span>
            </a>

            <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-reorder-report')); ?>" class="report-link">
                <span class="dashicons dashicons-cart"></span>
                <span><?php esc_html_e('Reorder Report', 'wcar'); ?></span>
            </a>

            <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-slow-movers')); ?>" class="report-link">
                <span class="dashicons dashicons-clock"></span>
                <span><?php esc_html_e('Slow Movers', 'wcar'); ?></span>
            </a>
        </div>
    </div>
</div>

<style>
.wcar-inventory-overview {
    padding: 20px;
    max-width: 1400px;
}

.wcar-metrics-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-metric-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    align-items: center;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.metric-icon {
    font-size: 40px;
    margin-right: 15px;
    color: #0073aa;
}

.metric-icon.warning {
    color: #d54e21;
}

.metric-content h3 {
    margin: 0 0 10px 0;
    font-size: 14px;
    color: #666;
    font-weight: normal;
}

.metric-value {
    font-size: 28px;
    font-weight: bold;
    color: #333;
    margin-bottom: 5px;
}

.metric-value.text-warning {
    color: #d54e21;
}

.metric-detail {
    font-size: 12px;
    color: #999;
}

.wcar-stock-status-summary {
    background: #fff;
    padding: 25px;
    border-radius: 8px;
    margin-bottom: 30px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.status-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-top: 20px;
}

.status-card {
    text-align: center;
    padding: 20px;
    border-radius: 8px;
    background: #f9f9f9;
}

.status-card.in-stock {
    background: #e8f5e9;
}

.status-card.low-stock {
    background: #fff3e0;
}

.status-card.out-of-stock {
    background: #ffebee;
}

.status-count {
    font-size: 36px;
    font-weight: bold;
    margin-bottom: 10px;
}

.status-label {
    font-size: 14px;
    color: #666;
    margin-bottom: 10px;
}

.status-bar {
    height: 6px;
    background: rgba(0,0,0,0.1);
    border-radius: 3px;
    overflow: hidden;
}

.status-fill {
    height: 100%;
    background: #4caf50;
    transition: width 0.3s ease;
}

.low-stock .status-fill {
    background: #ff9800;
}

.out-of-stock .status-fill {
    background: #f44336;
}

.wcar-quick-actions {
    margin-bottom: 30px;
}

.action-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.action-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.action-card.urgent {
    border-left: 4px solid #d54e21;
}

.action-card.warning {
    border-left: 4px solid #ff9800;
}

.action-card.info {
    border-left: 4px solid #0073aa;
}

.action-header {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
}

.action-header .dashicons {
    font-size: 24px;
    margin-right: 10px;
}

.action-header h3 {
    margin: 0;
    flex: 1;
}

.badge {
    background: #d54e21;
    color: #fff;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 12px;
}

.product-list {
    list-style: none;
    padding: 0;
    margin: 15px 0;
}

.product-list li {
    padding: 8px 0;
    border-bottom: 1px solid #eee;
    display: flex;
    justify-content: space-between;
}

.product-name {
    font-weight: 500;
}

.stock-info {
    font-size: 12px;
    color: #666;
}

.tied-value {
    font-weight: bold;
    margin: 15px 0;
}

.report-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.report-link {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    text-align: center;
    text-decoration: none;
    color: #333;
    transition: all 0.2s ease;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.report-link:hover {
    background: #f5f5f5;
    border-color: #0073aa;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.report-link .dashicons {
    font-size: 36px;
    margin-bottom: 10px;
    color: #0073aa;
}
</style>