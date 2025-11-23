<?php
/**
 * ABC Analysis Report Template
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get ABC analysis instance
$abc_analysis = new WCAR_ABC_Analysis();

// Get analysis parameters
$date_range_type = isset($_GET['date_range']) ? sanitize_text_field($_GET['date_range']) : 'last_12_months';
$category_id = isset($_GET['category']) ? intval($_GET['category']) : null;
$include_variations = isset($_GET['include_variations']) ? $_GET['include_variations'] === '1' : true;

// Set date range based on selection
switch ($date_range_type) {
    case 'last_30_days':
        $start_date = date('Y-m-d', strtotime('-30 days'));
        break;
    case 'last_3_months':
        $start_date = date('Y-m-d', strtotime('-3 months'));
        break;
    case 'last_6_months':
        $start_date = date('Y-m-d', strtotime('-6 months'));
        break;
    case 'last_12_months':
    default:
        $start_date = date('Y-m-d', strtotime('-12 months'));
        break;
}

// Run analysis
$analysis = $abc_analysis->analyze(array(
    'date_range' => array(
        'start_date' => $start_date,
        'end_date' => date('Y-m-d')
    ),
    'include_variations' => $include_variations,
    'category_id' => $category_id
));

// Get categories for filter
$categories = get_terms(array(
    'taxonomy' => 'product_cat',
    'hide_empty' => true,
));

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="abc-analysis-' . date('Y-m-d') . '.csv"');
    echo $abc_analysis->export_to_csv($analysis);
    exit;
}
?>

<div class="wcar-abc-analysis wrap">
    <h1>
        <?php esc_html_e('ABC Analysis', 'wcar'); ?>
        <a href="<?php echo esc_url(add_query_arg('export', 'csv', $_SERVER['REQUEST_URI'])); ?>" class="page-title-action">
            <?php esc_html_e('Export CSV', 'wcar'); ?>
        </a>
    </h1>

    <!-- Filters -->
    <div class="wcar-filters">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-abc-analysis" />

            <div class="filter-row">
                <div class="filter-item">
                    <label><?php esc_html_e('Date Range:', 'wcar'); ?></label>
                    <select name="date_range">
                        <option value="last_30_days" <?php selected($date_range_type, 'last_30_days'); ?>><?php esc_html_e('Last 30 Days', 'wcar'); ?></option>
                        <option value="last_3_months" <?php selected($date_range_type, 'last_3_months'); ?>><?php esc_html_e('Last 3 Months', 'wcar'); ?></option>
                        <option value="last_6_months" <?php selected($date_range_type, 'last_6_months'); ?>><?php esc_html_e('Last 6 Months', 'wcar'); ?></option>
                        <option value="last_12_months" <?php selected($date_range_type, 'last_12_months'); ?>><?php esc_html_e('Last 12 Months', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Category:', 'wcar'); ?></label>
                    <select name="category">
                        <option value=""><?php esc_html_e('All Categories', 'wcar'); ?></option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo esc_attr($cat->term_id); ?>" <?php selected($category_id, $cat->term_id); ?>>
                                <?php echo esc_html($cat->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-item">
                    <label><?php esc_html_e('Include Variations:', 'wcar'); ?></label>
                    <select name="include_variations">
                        <option value="1" <?php selected($include_variations, true); ?>><?php esc_html_e('Yes', 'wcar'); ?></option>
                        <option value="0" <?php selected($include_variations, false); ?>><?php esc_html_e('No', 'wcar'); ?></option>
                    </select>
                </div>

                <div class="filter-item">
                    <button type="submit" class="button button-primary"><?php esc_html_e('Update Analysis', 'wcar'); ?></button>
                </div>
            </div>
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="abc-summary">
        <h2><?php esc_html_e('Classification Summary', 'wcar'); ?></h2>

        <div class="summary-cards">
            <?php foreach ($analysis['summaries'] as $class => $summary): ?>
            <div class="summary-card class-<?php echo strtolower($class); ?>">
                <div class="class-header">
                    <h3><?php printf(esc_html__('Class %s', 'wcar'), $class); ?></h3>
                    <span class="class-badge"><?php echo esc_html($summary['count']); ?> <?php esc_html_e('products', 'wcar'); ?></span>
                </div>

                <div class="class-metrics">
                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Revenue:', 'wcar'); ?></span>
                        <span class="metric-value"><?php echo wc_price($summary['revenue']); ?></span>
                        <span class="metric-percentage">(<?php echo number_format($summary['revenue_percentage'], 1); ?>%)</span>
                    </div>

                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Products:', 'wcar'); ?></span>
                        <span class="metric-value"><?php echo number_format($summary['product_percentage'], 1); ?>%</span>
                        <span class="metric-detail"><?php esc_html_e('of total', 'wcar'); ?></span>
                    </div>

                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Stock Value:', 'wcar'); ?></span>
                        <span class="metric-value"><?php echo wc_price($summary['stock_value']); ?></span>
                    </div>

                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Units in Stock:', 'wcar'); ?></span>
                        <span class="metric-value"><?php echo number_format($summary['current_stock']); ?></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Visual Chart -->
    <div class="abc-chart-container">
        <h2><?php esc_html_e('Revenue Distribution', 'wcar'); ?></h2>
        <canvas id="abc-chart" width="400" height="200"></canvas>
    </div>

    <!-- Recommendations -->
    <div class="abc-recommendations">
        <h2><?php esc_html_e('Management Recommendations', 'wcar'); ?></h2>

        <div class="recommendation-cards">
            <?php foreach ($analysis['recommendations'] as $class => $recommendation): ?>
            <div class="recommendation-card class-<?php echo strtolower($class); ?>">
                <h3><?php printf(esc_html__('Class %s Strategy', 'wcar'), $class); ?></h3>

                <div class="strategy-item">
                    <strong><?php esc_html_e('Inventory Strategy:', 'wcar'); ?></strong>
                    <p><?php echo esc_html($recommendation['inventory_strategy']); ?></p>
                </div>

                <div class="strategy-item">
                    <strong><?php esc_html_e('Stock Policy:', 'wcar'); ?></strong>
                    <p><?php echo esc_html($recommendation['stock_policy']); ?></p>
                </div>

                <div class="strategy-item">
                    <strong><?php esc_html_e('Monitoring:', 'wcar'); ?></strong>
                    <p><?php echo esc_html($recommendation['monitoring']); ?></p>
                </div>

                <div class="strategy-item">
                    <strong><?php esc_html_e('Ordering:', 'wcar'); ?></strong>
                    <p><?php echo esc_html($recommendation['ordering']); ?></p>
                </div>

                <?php if (!empty($recommendation['actions'])): ?>
                <div class="action-items">
                    <strong><?php esc_html_e('Action Items:', 'wcar'); ?></strong>
                    <?php foreach ($recommendation['actions'] as $action): ?>
                    <div class="action-alert action-<?php echo esc_attr($action['type']); ?>">
                        <p><?php echo esc_html($action['message']); ?></p>
                        <?php if (!empty($action['products'])): ?>
                        <ul class="product-list">
                            <?php foreach ($action['products'] as $product): ?>
                            <li>
                                <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>">
                                    <?php echo esc_html($product['product_name']); ?>
                                </a>
                                - <?php echo esc_html($product['current_stock']); ?> units
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Product Lists -->
    <div class="abc-product-lists">
        <h2><?php esc_html_e('Product Classification', 'wcar'); ?></h2>

        <div class="tabs">
            <ul class="tab-links">
                <li class="active"><a href="#tab-a"><?php esc_html_e('Class A', 'wcar'); ?></a></li>
                <li><a href="#tab-b"><?php esc_html_e('Class B', 'wcar'); ?></a></li>
                <li><a href="#tab-c"><?php esc_html_e('Class C', 'wcar'); ?></a></li>
            </ul>

            <div class="tab-content">
                <?php foreach (array('A', 'B', 'C') as $class): ?>
                <div id="tab-<?php echo strtolower($class); ?>" class="tab-panel <?php echo $class === 'A' ? 'active' : ''; ?>">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Rank', 'wcar'); ?></th>
                                <th><?php esc_html_e('Product', 'wcar'); ?></th>
                                <th><?php esc_html_e('SKU', 'wcar'); ?></th>
                                <th><?php esc_html_e('Revenue', 'wcar'); ?></th>
                                <th><?php esc_html_e('Revenue %', 'wcar'); ?></th>
                                <th><?php esc_html_e('Quantity Sold', 'wcar'); ?></th>
                                <th><?php esc_html_e('Current Stock', 'wcar'); ?></th>
                                <th><?php esc_html_e('Coverage Days', 'wcar'); ?></th>
                                <th><?php esc_html_e('Actions', 'wcar'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $class_products = array_filter($analysis['products'], function($p) use ($class) {
                                return $p['class'] === $class;
                            });

                            if (empty($class_products)):
                            ?>
                                <tr>
                                    <td colspan="9" class="no-items"><?php esc_html_e('No products in this class.', 'wcar'); ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($class_products as $product): ?>
                                <tr>
                                    <td><?php echo esc_html($product['rank']); ?></td>
                                    <td>
                                        <strong>
                                            <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>">
                                                <?php echo esc_html($product['product_name']); ?>
                                            </a>
                                        </strong>
                                    </td>
                                    <td><?php echo esc_html($product['sku'] ?: '-'); ?></td>
                                    <td><?php echo wc_price($product['total_revenue']); ?></td>
                                    <td><?php echo number_format($product['revenue_percentage'], 2); ?>%</td>
                                    <td><?php echo number_format($product['total_quantity']); ?></td>
                                    <td class="<?php echo $product['current_stock'] <= 0 ? 'out-of-stock' : ''; ?>">
                                        <?php echo number_format($product['current_stock']); ?>
                                    </td>
                                    <td>
                                        <?php if ($product['stock_coverage_days'] < 999): ?>
                                            <?php echo esc_html($product['stock_coverage_days']); ?> days
                                        <?php else: ?>
                                            ∞
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url(get_edit_post_link($product['product_id'])); ?>" class="button button-small">
                                            <?php esc_html_e('Edit', 'wcar'); ?>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-abc-analysis {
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

.abc-summary {
    margin-bottom: 30px;
}

.summary-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-top: 20px;
}

.summary-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.summary-card.class-a {
    border-top: 4px solid #4caf50;
}

.summary-card.class-b {
    border-top: 4px solid #ff9800;
}

.summary-card.class-c {
    border-top: 4px solid #f44336;
}

.class-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.class-header h3 {
    margin: 0;
    font-size: 18px;
}

.class-badge {
    background: #f0f0f0;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
}

.class-metrics .metric {
    margin-bottom: 10px;
    display: flex;
    align-items: baseline;
    gap: 5px;
}

.metric-label {
    font-size: 12px;
    color: #666;
    min-width: 80px;
}

.metric-value {
    font-weight: bold;
    font-size: 14px;
}

.metric-percentage {
    font-size: 12px;
    color: #999;
}

.metric-detail {
    font-size: 11px;
    color: #999;
}

.abc-chart-container {
    background: #fff;
    padding: 20px;
    margin-bottom: 30px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.recommendation-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.recommendation-card {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 20px;
}

.recommendation-card.class-a {
    border-left: 4px solid #4caf50;
}

.recommendation-card.class-b {
    border-left: 4px solid #ff9800;
}

.recommendation-card.class-c {
    border-left: 4px solid #f44336;
}

.strategy-item {
    margin-bottom: 15px;
}

.strategy-item strong {
    display: block;
    margin-bottom: 5px;
    color: #333;
}

.strategy-item p {
    margin: 0;
    color: #666;
    font-size: 14px;
}

.action-items {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #eee;
}

.action-alert {
    background: #f9f9f9;
    padding: 10px;
    border-radius: 4px;
    margin-top: 10px;
}

.action-alert.action-critical {
    background: #ffebee;
    border-left: 3px solid #f44336;
}

.action-alert.action-urgent {
    background: #fff3e0;
    border-left: 3px solid #ff9800;
}

.action-alert.action-optimization {
    background: #e3f2fd;
    border-left: 3px solid #2196f3;
}

.action-alert.action-cost_reduction,
.action-alert.action-markdown {
    background: #fafafa;
    border-left: 3px solid #9e9e9e;
}

.product-list {
    margin: 10px 0 0 20px;
    font-size: 13px;
}

.tabs {
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 8px;
    margin-top: 20px;
}

.tab-links {
    display: flex;
    list-style: none;
    margin: 0;
    padding: 0;
    border-bottom: 1px solid #ddd;
}

.tab-links li {
    margin: 0;
}

.tab-links a {
    display: block;
    padding: 15px 25px;
    text-decoration: none;
    color: #666;
    transition: all 0.2s ease;
}

.tab-links li.active a,
.tab-links a:hover {
    color: #333;
    background: #f5f5f5;
}

.tab-panel {
    display: none;
    padding: 20px;
}

.tab-panel.active {
    display: block;
}

.out-of-stock {
    color: #d54e21;
    font-weight: bold;
}

.no-items {
    text-align: center;
    padding: 40px !important;
    color: #666;
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
jQuery(document).ready(function($) {
    // Tab switching
    $('.tab-links a').on('click', function(e) {
        e.preventDefault();

        var target = $(this).attr('href');

        $('.tab-links li').removeClass('active');
        $(this).parent().addClass('active');

        $('.tab-panel').removeClass('active');
        $(target).addClass('active');
    });

    // Create pie chart
    var ctx = document.getElementById('abc-chart').getContext('2d');
    var chart = new Chart(ctx, {
        type: 'pie',
        data: {
            labels: ['Class A', 'Class B', 'Class C'],
            datasets: [{
                data: [
                    <?php echo $analysis['summaries']['A']['revenue']; ?>,
                    <?php echo $analysis['summaries']['B']['revenue']; ?>,
                    <?php echo $analysis['summaries']['C']['revenue']; ?>
                ],
                backgroundColor: [
                    '#4caf50',
                    '#ff9800',
                    '#f44336'
                ],
                borderWidth: 2,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            var label = context.label || '';
                            var value = context.parsed;
                            var total = context.dataset.data.reduce((a, b) => a + b, 0);
                            var percentage = ((value / total) * 100).toFixed(1);

                            return label + ': ' + new Intl.NumberFormat('en-US', {
                                style: 'currency',
                                currency: 'USD'
                            }).format(value) + ' (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });
});
</script>