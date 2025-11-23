<?php
/**
 * Profit Overview Template
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Templates/Admin
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get date range
$date_range = isset($_GET['date_range']) ? sanitize_text_field($_GET['date_range']) : '30days';
$custom_start = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : '';
$custom_end = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : '';

// Process date range
$dates = wcar_get_date_range($date_range, $custom_start, $custom_end);

// Initialize reports
$profit_reports = new WCAR_Profit_Reports();

// Get data
$profit_summary = $profit_reports->get_profit_summary($dates);
$profit_trends = $profit_reports->get_profit_trends($dates, 'daily');
$top_products = $profit_reports->get_most_profitable_products(5);
$low_performers = $profit_reports->get_least_profitable_products(5);
$break_even = $profit_reports->get_break_even_analysis($dates);

// Calculate period comparison
$previous_dates = wcar_get_previous_period($dates);
$previous_summary = $profit_reports->get_profit_summary($previous_dates);

$revenue_change = wcar_calculate_percentage_change($previous_summary['revenue'], $profit_summary['revenue']);
$profit_change = wcar_calculate_percentage_change($previous_summary['net_profit'], $profit_summary['net_profit']);
?>

<div class="wcar-profit-overview">
    <!-- Header -->
    <div class="wcar-report-header">
        <h2><?php _e('Profit Overview', 'wc-advanced-reporting'); ?></h2>

        <!-- Date Range Selector -->
        <div class="wcar-date-selector">
            <form method="get" action="">
                <input type="hidden" name="page" value="wc-advanced-reports">
                <input type="hidden" name="tab" value="profit">
                <input type="hidden" name="report" value="overview">

                <select name="date_range" id="wcar-date-range">
                    <option value="7days" <?php selected($date_range, '7days'); ?>><?php _e('Last 7 Days', 'wc-advanced-reporting'); ?></option>
                    <option value="30days" <?php selected($date_range, '30days'); ?>><?php _e('Last 30 Days', 'wc-advanced-reporting'); ?></option>
                    <option value="3months" <?php selected($date_range, '3months'); ?>><?php _e('Last 3 Months', 'wc-advanced-reporting'); ?></option>
                    <option value="6months" <?php selected($date_range, '6months'); ?>><?php _e('Last 6 Months', 'wc-advanced-reporting'); ?></option>
                    <option value="1year" <?php selected($date_range, '1year'); ?>><?php _e('Last Year', 'wc-advanced-reporting'); ?></option>
                    <option value="custom" <?php selected($date_range, 'custom'); ?>><?php _e('Custom Range', 'wc-advanced-reporting'); ?></option>
                </select>

                <div id="wcar-custom-dates" style="<?php echo $date_range !== 'custom' ? 'display:none;' : ''; ?>">
                    <input type="date" name="start_date" value="<?php echo esc_attr($custom_start); ?>" placeholder="<?php _e('Start Date', 'wc-advanced-reporting'); ?>">
                    <input type="date" name="end_date" value="<?php echo esc_attr($custom_end); ?>" placeholder="<?php _e('End Date', 'wc-advanced-reporting'); ?>">
                </div>

                <button type="submit" class="button button-primary"><?php _e('Update', 'wc-advanced-reporting'); ?></button>
                <button type="button" class="button wcar-export-btn" data-export="profit-overview">
                    <span class="dashicons dashicons-download"></span> <?php _e('Export', 'wc-advanced-reporting'); ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Key Metrics -->
    <div class="wcar-metrics-grid">
        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Gross Profit', 'wc-advanced-reporting'); ?></h3>
                <span class="wcar-metric-change <?php echo $profit_change > 0 ? 'positive' : 'negative'; ?>">
                    <?php echo $profit_change > 0 ? '↑' : '↓'; ?> <?php echo abs($profit_change); ?>%
                </span>
            </div>
            <div class="wcar-metric-value">
                <?php echo wc_price($profit_summary['gross_profit']); ?>
            </div>
            <div class="wcar-metric-subtitle">
                <?php echo sprintf(__('Margin: %s%%', 'wc-advanced-reporting'), $profit_summary['gross_margin']); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Net Profit', 'wc-advanced-reporting'); ?></h3>
            </div>
            <div class="wcar-metric-value">
                <?php echo wc_price($profit_summary['net_profit']); ?>
            </div>
            <div class="wcar-metric-subtitle">
                <?php echo sprintf(__('Margin: %s%%', 'wc-advanced-reporting'), $profit_summary['net_margin']); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Revenue', 'wc-advanced-reporting'); ?></h3>
                <span class="wcar-metric-change <?php echo $revenue_change > 0 ? 'positive' : 'negative'; ?>">
                    <?php echo $revenue_change > 0 ? '↑' : '↓'; ?> <?php echo abs($revenue_change); ?>%
                </span>
            </div>
            <div class="wcar-metric-value">
                <?php echo wc_price($profit_summary['revenue']); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Total Costs', 'wc-advanced-reporting'); ?></h3>
            </div>
            <div class="wcar-metric-value">
                <?php echo wc_price($profit_summary['cogs'] + $profit_summary['shipping_costs'] + $profit_summary['gateway_fees'] + $profit_summary['taxes']); ?>
            </div>
            <div class="wcar-metric-subtitle">
                <?php _e('COGS + Shipping + Fees + Tax', 'wc-advanced-reporting'); ?>
            </div>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="wcar-charts-row">
        <!-- Profit Trend Chart -->
        <div class="wcar-chart-container wcar-chart-large">
            <h3><?php _e('Profit Trend', 'wc-advanced-reporting'); ?></h3>
            <canvas id="wcar-profit-trend-chart"></canvas>
        </div>

        <!-- Revenue vs Cost Breakdown -->
        <div class="wcar-chart-container wcar-chart-small">
            <h3><?php _e('Cost Breakdown', 'wc-advanced-reporting'); ?></h3>
            <canvas id="wcar-cost-breakdown-chart"></canvas>
            <div class="wcar-chart-legend">
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #4BC0C0;"></span>
                    <span><?php echo sprintf(__('COGS: %s', 'wc-advanced-reporting'), wc_price($profit_summary['cogs'])); ?></span>
                </div>
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #FF6384;"></span>
                    <span><?php echo sprintf(__('Shipping: %s', 'wc-advanced-reporting'), wc_price($profit_summary['shipping_costs'])); ?></span>
                </div>
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #FFCE56;"></span>
                    <span><?php echo sprintf(__('Gateway Fees: %s', 'wc-advanced-reporting'), wc_price($profit_summary['gateway_fees'])); ?></span>
                </div>
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #9966FF;"></span>
                    <span><?php echo sprintf(__('Taxes: %s', 'wc-advanced-reporting'), wc_price($profit_summary['taxes'])); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Break-even Analysis -->
    <div class="wcar-break-even-section">
        <h3><?php _e('Break-even Analysis', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-break-even-grid">
            <div class="wcar-break-even-item">
                <label><?php _e('Break-even Revenue:', 'wc-advanced-reporting'); ?></label>
                <span><?php echo wc_price($break_even['break_even_revenue']); ?></span>
            </div>
            <div class="wcar-break-even-item">
                <label><?php _e('Current Revenue:', 'wc-advanced-reporting'); ?></label>
                <span><?php echo wc_price($break_even['current_revenue']); ?></span>
            </div>
            <div class="wcar-break-even-item">
                <label><?php _e('Margin of Safety:', 'wc-advanced-reporting'); ?></label>
                <span class="<?php echo $break_even['margin_of_safety'] > 0 ? 'positive' : 'negative'; ?>">
                    <?php echo wc_price($break_even['margin_of_safety']); ?> (<?php echo $break_even['margin_of_safety_percent']; ?>%)
                </span>
            </div>
            <div class="wcar-break-even-item">
                <label><?php _e('Status:', 'wc-advanced-reporting'); ?></label>
                <span class="wcar-status <?php echo $break_even['is_profitable'] ? 'profitable' : 'loss'; ?>">
                    <?php echo $break_even['is_profitable'] ? __('Profitable', 'wc-advanced-reporting') : __('Below Break-even', 'wc-advanced-reporting'); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Top Products Tables -->
    <div class="wcar-tables-row">
        <!-- Top Profitable Products -->
        <div class="wcar-table-container">
            <h3><?php _e('Top Profitable Products', 'wc-advanced-reporting'); ?></h3>
            <table class="wcar-data-table">
                <thead>
                    <tr>
                        <th><?php _e('Product', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Net Profit', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Margin %', 'wc-advanced-reporting'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($top_products as $product): ?>
                    <tr>
                        <td>
                            <a href="<?php echo admin_url('post.php?post=' . $product['product_id'] . '&action=edit'); ?>">
                                <?php echo esc_html($product['product_name']); ?>
                            </a>
                        </td>
                        <td><?php echo wc_price($product['net_profit']); ?></td>
                        <td>
                            <span class="wcar-margin <?php echo $product['margin_percent'] >= 30 ? 'good' : ($product['margin_percent'] >= 15 ? 'average' : 'low'); ?>">
                                <?php echo $product['margin_percent']; ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Low Performing Products -->
        <div class="wcar-table-container">
            <h3><?php _e('Low Margin Products', 'wc-advanced-reporting'); ?></h3>
            <table class="wcar-data-table">
                <thead>
                    <tr>
                        <th><?php _e('Product', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Net Profit', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Margin %', 'wc-advanced-reporting'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($low_performers as $product): ?>
                    <tr>
                        <td>
                            <a href="<?php echo admin_url('post.php?post=' . $product['product_id'] . '&action=edit'); ?>">
                                <?php echo esc_html($product['product_name']); ?>
                            </a>
                        </td>
                        <td class="<?php echo $product['net_profit'] < 0 ? 'negative' : ''; ?>">
                            <?php echo wc_price($product['net_profit']); ?>
                        </td>
                        <td>
                            <span class="wcar-margin <?php echo $product['margin_percent'] < 0 ? 'negative' : 'low'; ?>">
                                <?php echo $product['margin_percent']; ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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

    // Profit Trend Chart
    var trendCtx = document.getElementById('wcar-profit-trend-chart').getContext('2d');
    var trendChart = new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_column($profit_trends, 'period_label')); ?>,
            datasets: [{
                label: '<?php _e('Revenue', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode(array_column($profit_trends, 'revenue')); ?>,
                borderColor: 'rgb(75, 192, 192)',
                backgroundColor: 'rgba(75, 192, 192, 0.1)',
                tension: 0.1
            }, {
                label: '<?php _e('Gross Profit', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode(array_column($profit_trends, 'gross_profit')); ?>,
                borderColor: 'rgb(255, 159, 64)',
                backgroundColor: 'rgba(255, 159, 64, 0.1)',
                tension: 0.1
            }, {
                label: '<?php _e('COGS', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode(array_column($profit_trends, 'cogs')); ?>,
                borderColor: 'rgb(255, 99, 132)',
                backgroundColor: 'rgba(255, 99, 132, 0.1)',
                tension: 0.1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '<?php echo html_entity_decode($profit_summary['currency_symbol']); ?>' + value.toLocaleString();
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': <?php echo html_entity_decode($profit_summary['currency_symbol']); ?>' + context.parsed.y.toLocaleString();
                        }
                    }
                }
            }
        }
    });

    // Cost Breakdown Pie Chart
    var pieCtx = document.getElementById('wcar-cost-breakdown-chart').getContext('2d');
    var pieChart = new Chart(pieCtx, {
        type: 'doughnut',
        data: {
            labels: ['COGS', 'Shipping', 'Gateway Fees', 'Taxes'],
            datasets: [{
                data: [
                    <?php echo $profit_summary['cogs']; ?>,
                    <?php echo $profit_summary['shipping_costs']; ?>,
                    <?php echo $profit_summary['gateway_fees']; ?>,
                    <?php echo $profit_summary['taxes']; ?>
                ],
                backgroundColor: [
                    '#4BC0C0',
                    '#FF6384',
                    '#FFCE56',
                    '#9966FF'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            var total = context.dataset.data.reduce((a, b) => a + b, 0);
                            var percentage = ((context.parsed / total) * 100).toFixed(1);
                            return context.label + ': <?php echo html_entity_decode($profit_summary['currency_symbol']); ?>' +
                                   context.parsed.toLocaleString() + ' (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });

    // Export functionality
    $('.wcar-export-btn').on('click', function() {
        var exportType = $(this).data('export');
        window.location.href = '<?php echo admin_url('admin-ajax.php'); ?>?action=wcar_export_report&type=' + exportType +
                               '&date_range=<?php echo $date_range; ?>&start_date=<?php echo $dates['start']; ?>&end_date=<?php echo $dates['end']; ?>&nonce=<?php echo wp_create_nonce('wcar_export'); ?>';
    });
});
</script>

<style>
.wcar-profit-overview {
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

.wcar-date-selector form {
    display: flex;
    gap: 10px;
    align-items: center;
}

.wcar-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-metric-card {
    background: white;
    padding: 20px;
    border-radius: 5px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.wcar-metric-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.wcar-metric-header h3 {
    margin: 0;
    font-size: 14px;
    color: #666;
    font-weight: normal;
}

.wcar-metric-value {
    font-size: 28px;
    font-weight: bold;
    color: #333;
    margin-bottom: 5px;
}

.wcar-metric-subtitle {
    font-size: 12px;
    color: #999;
}

.wcar-metric-change {
    font-size: 12px;
    padding: 2px 6px;
    border-radius: 3px;
}

.wcar-metric-change.positive {
    color: #46b450;
    background: rgba(70, 180, 80, 0.1);
}

.wcar-metric-change.negative {
    color: #dc3232;
    background: rgba(220, 50, 50, 0.1);
}

.wcar-charts-row {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-chart-container {
    background: white;
    padding: 20px;
    border-radius: 5px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.wcar-chart-container h3 {
    margin-top: 0;
    margin-bottom: 15px;
    font-size: 16px;
}

.wcar-chart-large canvas {
    height: 300px !important;
}

.wcar-chart-small canvas {
    height: 200px !important;
}

.wcar-chart-legend {
    margin-top: 15px;
}

.wcar-legend-item {
    display: flex;
    align-items: center;
    margin-bottom: 8px;
    font-size: 12px;
}

.wcar-legend-color {
    width: 12px;
    height: 12px;
    border-radius: 2px;
    margin-right: 8px;
}

.wcar-break-even-section {
    background: white;
    padding: 20px;
    border-radius: 5px;
    margin-bottom: 30px;
}

.wcar-break-even-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
}

.wcar-break-even-item {
    display: flex;
    justify-content: space-between;
    padding: 10px;
    background: #f8f8f8;
    border-radius: 3px;
}

.wcar-break-even-item label {
    font-weight: 500;
    color: #666;
}

.wcar-status.profitable {
    color: #46b450;
    font-weight: bold;
}

.wcar-status.loss {
    color: #dc3232;
    font-weight: bold;
}

.wcar-tables-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.wcar-table-container {
    background: white;
    padding: 20px;
    border-radius: 5px;
}

.wcar-table-container h3 {
    margin-top: 0;
    margin-bottom: 15px;
    font-size: 16px;
}

.wcar-data-table {
    width: 100%;
    border-collapse: collapse;
}

.wcar-data-table th {
    background: #f8f8f8;
    padding: 10px;
    text-align: left;
    font-weight: 500;
    border-bottom: 1px solid #ddd;
}

.wcar-data-table td {
    padding: 10px;
    border-bottom: 1px solid #eee;
}

.wcar-margin.good {
    color: #46b450;
    font-weight: 500;
}

.wcar-margin.average {
    color: #ff9800;
    font-weight: 500;
}

.wcar-margin.low {
    color: #dc3232;
    font-weight: 500;
}

.wcar-margin.negative {
    color: #dc3232;
    font-weight: bold;
}

td.negative {
    color: #dc3232;
}

@media (max-width: 768px) {
    .wcar-charts-row,
    .wcar-tables-row {
        grid-template-columns: 1fr;
    }

    .wcar-report-header {
        flex-direction: column;
        gap: 15px;
    }

    .wcar-date-selector form {
        flex-wrap: wrap;
    }
}
</style>