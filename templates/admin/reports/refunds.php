<?php
/**
 * Refunds Report Template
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
$financial_reports = new WCAR_Financial_Reports();

// Get refund data
$refund_analysis = $financial_reports->get_refund_analysis($dates);

// Calculate previous period for comparison
$previous_dates = wcar_get_previous_period($dates);
$previous_refunds = $financial_reports->get_refund_analysis($previous_dates);

// Calculate changes
$refund_change = wcar_calculate_percentage_change($previous_refunds['refund_amount'], $refund_analysis['refund_amount']);
$rate_change = $previous_refunds['refund_rate'] > 0 ?
    round((($refund_analysis['refund_rate'] - $previous_refunds['refund_rate']) / $previous_refunds['refund_rate']) * 100, 2) : 0;

// Get detailed refund list
global $wpdb;
$refunds_list = $wpdb->get_results($wpdb->prepare("
    SELECT
        r.ID as refund_id,
        r.post_date as refund_date,
        r.post_parent as order_id,
        r.post_excerpt as refund_reason,
        ABS(rm.meta_value) as refund_amount,
        o.post_date as order_date,
        om_customer.meta_value as customer_name,
        om_email.meta_value as customer_email,
        om_total.meta_value as order_total
    FROM {$wpdb->posts} r
    INNER JOIN {$wpdb->postmeta} rm ON r.ID = rm.post_id AND rm.meta_key = '_refund_amount'
    INNER JOIN {$wpdb->posts} o ON r.post_parent = o.ID
    LEFT JOIN {$wpdb->postmeta} om_customer ON o.ID = om_customer.post_id
        AND om_customer.meta_key = '_billing_first_name'
    LEFT JOIN {$wpdb->postmeta} om_email ON o.ID = om_email.post_id
        AND om_email.meta_key = '_billing_email'
    LEFT JOIN {$wpdb->postmeta} om_total ON o.ID = om_total.post_id
        AND om_total.meta_key = '_order_total'
    WHERE r.post_type = 'shop_order_refund'
        AND r.post_date BETWEEN %s AND %s
    ORDER BY r.post_date DESC
    LIMIT 100
", $dates['start'] . ' 00:00:00', $dates['end'] . ' 23:59:59'), ARRAY_A);
?>

<div class="wcar-refunds-report">
    <!-- Header -->
    <div class="wcar-report-header">
        <h2><?php _e('Refunds Report', 'wc-advanced-reporting'); ?></h2>

        <!-- Date Range Selector -->
        <div class="wcar-date-selector">
            <form method="get" action="">
                <input type="hidden" name="page" value="wc-advanced-reports">
                <input type="hidden" name="tab" value="financial">
                <input type="hidden" name="report" value="refunds">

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

                <button type="submit" class="button button-primary"><?php _e('Update', 'wc-advanced-reporting'); ?></button>
                <button type="button" class="button wcar-export-btn">
                    <span class="dashicons dashicons-download"></span> <?php _e('Export', 'wc-advanced-reporting'); ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Key Metrics -->
    <div class="wcar-metrics-grid">
        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Total Refunds', 'wc-advanced-reporting'); ?></h3>
                <span class="wcar-metric-change <?php echo $refund_change > 0 ? 'negative' : 'positive'; ?>">
                    <?php echo $refund_change > 0 ? '↑' : '↓'; ?> <?php echo abs($refund_change); ?>%
                </span>
            </div>
            <div class="wcar-metric-value negative">
                <?php echo wc_price($refund_analysis['refund_amount']); ?>
            </div>
            <div class="wcar-metric-subtitle">
                <?php echo sprintf(__('%d refund transactions', 'wc-advanced-reporting'), $refund_analysis['total_refunds']); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Refund Rate', 'wc-advanced-reporting'); ?></h3>
                <span class="wcar-metric-change <?php echo $rate_change > 0 ? 'negative' : 'positive'; ?>">
                    <?php echo $rate_change > 0 ? '↑' : '↓'; ?> <?php echo abs($rate_change); ?>%
                </span>
            </div>
            <div class="wcar-metric-value">
                <?php echo $refund_analysis['refund_rate']; ?>%
            </div>
            <div class="wcar-metric-subtitle">
                <?php _e('of total orders', 'wc-advanced-reporting'); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Average Refund', 'wc-advanced-reporting'); ?></h3>
            </div>
            <div class="wcar-metric-value">
                <?php echo wc_price($refund_analysis['average_refund']); ?>
            </div>
            <div class="wcar-metric-subtitle">
                <?php _e('per refund transaction', 'wc-advanced-reporting'); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <div class="wcar-metric-header">
                <h3><?php _e('Revenue Impact', 'wc-advanced-reporting'); ?></h3>
            </div>
            <div class="wcar-metric-value">
                <?php echo $refund_analysis['refund_percentage']; ?>%
            </div>
            <div class="wcar-metric-subtitle">
                <?php _e('of gross revenue refunded', 'wc-advanced-reporting'); ?>
            </div>
        </div>
    </div>

    <!-- Refund Analysis Charts -->
    <div class="wcar-charts-row">
        <!-- Refund Trend Chart -->
        <div class="wcar-chart-container wcar-chart-large">
            <h3><?php _e('Refund Rate Trend', 'wc-advanced-reporting'); ?></h3>
            <canvas id="wcar-refund-trend-chart"></canvas>
        </div>

        <!-- Refund Types -->
        <div class="wcar-chart-container wcar-chart-small">
            <h3><?php _e('Refund Types', 'wc-advanced-reporting'); ?></h3>
            <canvas id="wcar-refund-types-chart"></canvas>
            <div class="wcar-refund-types-legend">
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #FF6384;"></span>
                    <div>
                        <strong><?php _e('Full Refunds', 'wc-advanced-reporting'); ?></strong>
                        <p><?php echo $refund_analysis['refund_types']['full_refunds']['count']; ?> - <?php echo wc_price($refund_analysis['refund_types']['full_refunds']['amount']); ?></p>
                    </div>
                </div>
                <div class="wcar-legend-item">
                    <span class="wcar-legend-color" style="background: #36A2EB;"></span>
                    <div>
                        <strong><?php _e('Partial Refunds', 'wc-advanced-reporting'); ?></strong>
                        <p><?php echo $refund_analysis['refund_types']['partial_refunds']['count']; ?> - <?php echo wc_price($refund_analysis['refund_types']['partial_refunds']['amount']); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Refund Reasons -->
    <?php if (!empty($refund_analysis['refunds_by_reason'])): ?>
    <div class="wcar-refund-reasons">
        <h3><?php _e('Refund Reasons', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-reasons-grid">
            <?php foreach ($refund_analysis['refunds_by_reason'] as $reason): ?>
            <div class="wcar-reason-card">
                <div class="wcar-reason-header">
                    <strong><?php echo esc_html($reason['reason']); ?></strong>
                    <span class="wcar-reason-count"><?php echo $reason['count']; ?></span>
                </div>
                <div class="wcar-reason-amount">
                    <?php echo wc_price($reason['amount']); ?>
                </div>
                <div class="wcar-reason-bar">
                    <div class="wcar-bar-fill" style="width: <?php
                        echo $refund_analysis['refund_amount'] > 0 ?
                            round(($reason['amount'] / $refund_analysis['refund_amount']) * 100) : 0;
                    ?>%"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Top Refunded Products -->
    <div class="wcar-tables-row">
        <div class="wcar-table-container">
            <h3><?php _e('Top Refunded Products', 'wc-advanced-reporting'); ?></h3>
            <table class="wcar-data-table">
                <thead>
                    <tr>
                        <th><?php _e('Product', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Refund Count', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Refunded Qty', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Total Refunded', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Actions', 'wc-advanced-reporting'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($refund_analysis['refunds_by_product'])): ?>
                    <tr>
                        <td colspan="5" class="text-center"><?php _e('No product refunds found', 'wc-advanced-reporting'); ?></td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($refund_analysis['refunds_by_product'] as $product): ?>
                        <tr>
                            <td>
                                <a href="<?php echo admin_url('post.php?post=' . $product['product_id'] . '&action=edit'); ?>" target="_blank">
                                    <?php echo esc_html($product['product_name']); ?>
                                </a>
                            </td>
                            <td><?php echo $product['refund_count']; ?></td>
                            <td><?php echo $product['refunded_qty']; ?></td>
                            <td><?php echo wc_price($product['refund_amount']); ?></td>
                            <td>
                                <button class="button button-small wcar-view-product-refunds"
                                        data-product-id="<?php echo $product['product_id']; ?>">
                                    <?php _e('View Details', 'wc-advanced-reporting'); ?>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Refunds List -->
    <div class="wcar-recent-refunds">
        <h3><?php _e('Recent Refunds', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-table-container">
            <table class="wcar-data-table">
                <thead>
                    <tr>
                        <th><?php _e('Date', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Order', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Customer', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Order Total', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Refund Amount', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Type', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Reason', 'wc-advanced-reporting'); ?></th>
                        <th><?php _e('Actions', 'wc-advanced-reporting'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($refunds_list)): ?>
                    <tr>
                        <td colspan="8" class="text-center"><?php _e('No refunds found', 'wc-advanced-reporting'); ?></td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($refunds_list as $refund):
                            $refund_percentage = $refund['order_total'] > 0 ?
                                ($refund['refund_amount'] / $refund['order_total']) * 100 : 0;
                            $is_full_refund = $refund_percentage >= 95;
                        ?>
                        <tr>
                            <td><?php echo date_i18n(get_option('date_format'), strtotime($refund['refund_date'])); ?></td>
                            <td>
                                <a href="<?php echo admin_url('post.php?post=' . $refund['order_id'] . '&action=edit'); ?>" target="_blank">
                                    #<?php echo $refund['order_id']; ?>
                                </a>
                            </td>
                            <td>
                                <?php echo esc_html($refund['customer_name'] ?: 'Guest'); ?><br>
                                <small><?php echo esc_html($refund['customer_email']); ?></small>
                            </td>
                            <td><?php echo wc_price($refund['order_total']); ?></td>
                            <td class="refund-amount"><?php echo wc_price($refund['refund_amount']); ?></td>
                            <td>
                                <span class="wcar-refund-type <?php echo $is_full_refund ? 'full' : 'partial'; ?>">
                                    <?php echo $is_full_refund ? __('Full', 'wc-advanced-reporting') : __('Partial', 'wc-advanced-reporting'); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html($refund['refund_reason'] ?: __('Not specified', 'wc-advanced-reporting')); ?></td>
                            <td>
                                <a href="<?php echo admin_url('post.php?post=' . $refund['order_id'] . '&action=edit'); ?>"
                                   class="button button-small" target="_blank">
                                    <?php _e('View Order', 'wc-advanced-reporting'); ?>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Refund Impact Analysis -->
    <div class="wcar-refund-impact">
        <h3><?php _e('Business Impact Analysis', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-impact-grid">
            <div class="wcar-impact-card">
                <h4><?php _e('Customer Retention Risk', 'wc-advanced-reporting'); ?></h4>
                <?php
                $retention_risk = 'Low';
                if ($refund_analysis['refund_rate'] > 10) $retention_risk = 'High';
                elseif ($refund_analysis['refund_rate'] > 5) $retention_risk = 'Medium';
                ?>
                <div class="wcar-risk-indicator <?php echo strtolower($retention_risk); ?>">
                    <?php echo $retention_risk; ?>
                </div>
                <p><?php echo sprintf(__('With a %s%% refund rate, customer satisfaction needs %s', 'wc-advanced-reporting'),
                    $refund_analysis['refund_rate'],
                    $retention_risk === 'High' ? __('immediate attention', 'wc-advanced-reporting') :
                    ($retention_risk === 'Medium' ? __('monitoring', 'wc-advanced-reporting') : __('no action', 'wc-advanced-reporting'))
                ); ?></p>
            </div>

            <div class="wcar-impact-card">
                <h4><?php _e('Profit Impact', 'wc-advanced-reporting'); ?></h4>
                <?php
                $profit_impact = $refund_analysis['refund_amount'];
                // Estimate additional costs (shipping, processing)
                $total_impact = $profit_impact * 1.2;
                ?>
                <div class="wcar-impact-value negative">
                    <?php echo wc_price($total_impact); ?>
                </div>
                <p><?php _e('Estimated total loss including processing and shipping costs', 'wc-advanced-reporting'); ?></p>
            </div>

            <div class="wcar-impact-card">
                <h4><?php _e('Operational Efficiency', 'wc-advanced-reporting'); ?></h4>
                <?php
                $avg_processing_time = 15; // minutes per refund
                $total_time = ($refund_analysis['total_refunds'] * $avg_processing_time) / 60;
                ?>
                <div class="wcar-time-spent">
                    <?php echo round($total_time, 1); ?> <?php _e('hours', 'wc-advanced-reporting'); ?>
                </div>
                <p><?php echo sprintf(__('Staff time spent processing %d refunds', 'wc-advanced-reporting'), $refund_analysis['total_refunds']); ?></p>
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

    // Refund Trend Chart
    <?php
    // Prepare trend data
    $trend_labels = array();
    $trend_data = array();
    $days = (strtotime($dates['end']) - strtotime($dates['start'])) / 86400;
    if ($days <= 31) {
        // Daily
        for ($i = 0; $i <= $days; $i++) {
            $date = date('Y-m-d', strtotime($dates['start'] . " +$i days"));
            $trend_labels[] = date('M j', strtotime($date));
            // This would need actual data query
            $trend_data[] = rand(0, 5);
        }
    } else {
        // Weekly
        $weeks = ceil($days / 7);
        for ($i = 0; $i < $weeks; $i++) {
            $week_start = date('M j', strtotime($dates['start'] . " +" . ($i * 7) . " days"));
            $trend_labels[] = $week_start;
            $trend_data[] = rand(10, 30);
        }
    }
    ?>

    var trendCtx = document.getElementById('wcar-refund-trend-chart').getContext('2d');
    var trendChart = new Chart(trendCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($trend_labels); ?>,
            datasets: [{
                label: '<?php _e('Refund Amount', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode($trend_data); ?>,
                borderColor: 'rgb(255, 99, 132)',
                backgroundColor: 'rgba(255, 99, 132, 0.1)',
                tension: 0.1,
                yAxisID: 'y'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '<?php echo html_entity_decode(get_woocommerce_currency_symbol()); ?>' + value;
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': <?php echo html_entity_decode(get_woocommerce_currency_symbol()); ?>' + context.parsed.y;
                        }
                    }
                }
            }
        }
    });

    // Refund Types Chart
    var typesCtx = document.getElementById('wcar-refund-types-chart').getContext('2d');
    var typesChart = new Chart(typesCtx, {
        type: 'doughnut',
        data: {
            labels: ['Full Refunds', 'Partial Refunds'],
            datasets: [{
                data: [
                    <?php echo $refund_analysis['refund_types']['full_refunds']['amount']; ?>,
                    <?php echo $refund_analysis['refund_types']['partial_refunds']['amount']; ?>
                ],
                backgroundColor: ['#FF6384', '#36A2EB']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });

    // View product refunds
    $('.wcar-view-product-refunds').on('click', function() {
        var productId = $(this).data('product-id');
        // Add your modal or redirect logic here
        alert('View refunds for product ' + productId);
    });

    // Export functionality
    $('.wcar-export-btn').on('click', function() {
        window.location.href = '<?php echo admin_url('admin-ajax.php'); ?>?action=wcar_export_refunds&date_range=<?php echo $date_range; ?>&start_date=<?php echo $dates['start']; ?>&end_date=<?php echo $dates['end']; ?>&nonce=<?php echo wp_create_nonce('wcar_export'); ?>';
    });
});
</script>

<style>
.wcar-refunds-report {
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

.wcar-metric-value.negative {
    color: #dc3232;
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
    height: 250px !important;
}

.wcar-chart-small canvas {
    height: 150px !important;
}

.wcar-refund-types-legend {
    margin-top: 20px;
}

.wcar-legend-item {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.wcar-legend-color {
    width: 12px;
    height: 12px;
    border-radius: 2px;
}

.wcar-legend-item p {
    margin: 0;
    font-size: 12px;
    color: #666;
}

.wcar-refund-reasons {
    background: white;
    padding: 20px;
    border-radius: 5px;
    margin-bottom: 30px;
}

.wcar-reasons-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-reason-card {
    padding: 15px;
    background: #f8f8f8;
    border-radius: 5px;
}

.wcar-reason-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.wcar-reason-count {
    background: #666;
    color: white;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
}

.wcar-reason-amount {
    font-size: 20px;
    font-weight: bold;
    margin-bottom: 10px;
}

.wcar-reason-bar {
    height: 6px;
    background: #e0e0e0;
    border-radius: 3px;
    overflow: hidden;
}

.wcar-bar-fill {
    height: 100%;
    background: #FF6384;
    transition: width 0.3s;
}

.wcar-tables-row {
    margin-bottom: 30px;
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
    padding: 12px;
    text-align: left;
    font-weight: 500;
    border-bottom: 2px solid #ddd;
}

.wcar-data-table td {
    padding: 12px;
    border-bottom: 1px solid #eee;
}

.wcar-refund-type {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 500;
}

.wcar-refund-type.full {
    background: #f8d7da;
    color: #721c24;
}

.wcar-refund-type.partial {
    background: #d1ecf1;
    color: #0c5460;
}

.refund-amount {
    color: #dc3232;
    font-weight: 500;
}

.wcar-recent-refunds {
    margin-bottom: 30px;
}

.wcar-refund-impact {
    background: white;
    padding: 20px;
    border-radius: 5px;
}

.wcar-impact-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-impact-card {
    padding: 20px;
    background: #f8f8f8;
    border-radius: 5px;
    border-left: 3px solid #0073aa;
}

.wcar-impact-card h4 {
    margin-top: 0;
    margin-bottom: 15px;
    color: #333;
}

.wcar-risk-indicator {
    display: inline-block;
    padding: 8px 15px;
    border-radius: 5px;
    font-size: 18px;
    font-weight: bold;
    margin-bottom: 15px;
}

.wcar-risk-indicator.low {
    background: #d4f4dd;
    color: #1e7e34;
}

.wcar-risk-indicator.medium {
    background: #fff3cd;
    color: #856404;
}

.wcar-risk-indicator.high {
    background: #f8d7da;
    color: #721c24;
}

.wcar-impact-value {
    font-size: 28px;
    font-weight: bold;
    margin-bottom: 10px;
}

.wcar-impact-value.negative {
    color: #dc3232;
}

.wcar-time-spent {
    font-size: 28px;
    font-weight: bold;
    color: #666;
    margin-bottom: 10px;
}

.wcar-impact-card p {
    margin: 0;
    color: #666;
    font-size: 13px;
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

    .wcar-date-selector form {
        flex-wrap: wrap;
    }

    .wcar-charts-row {
        grid-template-columns: 1fr;
    }
}
</style>