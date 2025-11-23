<?php
/**
 * Financial Summary Template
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

// Get financial data
$revenue_breakdown = $financial_reports->get_revenue_breakdown($dates);
$refund_analysis = $financial_reports->get_refund_analysis($dates);
$gateway_fees = $financial_reports->get_gateway_fees($dates);
$tax_collected = $financial_reports->get_tax_collected($dates);
$net_revenue = $financial_reports->get_net_revenue($dates);
$payment_status = $financial_reports->get_payment_status_summary($dates);
$cash_flow = $financial_reports->get_cash_flow($dates);
?>

<div class="wcar-financial-summary">
    <!-- Header -->
    <div class="wcar-report-header">
        <h2><?php _e('Financial Summary', 'wc-advanced-reporting'); ?></h2>

        <!-- Date Range Selector -->
        <div class="wcar-date-selector">
            <form method="get" action="">
                <input type="hidden" name="page" value="wc-advanced-reports">
                <input type="hidden" name="tab" value="financial">
                <input type="hidden" name="report" value="summary">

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

    <!-- Revenue Overview -->
    <div class="wcar-revenue-overview">
        <h3><?php _e('Revenue Overview', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-metrics-grid">
            <div class="wcar-metric-card">
                <h4><?php _e('Gross Revenue', 'wc-advanced-reporting'); ?></h4>
                <div class="wcar-metric-value"><?php echo wc_price($net_revenue['gross_revenue']); ?></div>
            </div>
            <div class="wcar-metric-card">
                <h4><?php _e('Refunds', 'wc-advanced-reporting'); ?></h4>
                <div class="wcar-metric-value negative"><?php echo wc_price($net_revenue['refunds']); ?></div>
            </div>
            <div class="wcar-metric-card">
                <h4><?php _e('Net Revenue', 'wc-advanced-reporting'); ?></h4>
                <div class="wcar-metric-value primary"><?php echo wc_price($net_revenue['net_revenue']); ?></div>
                <div class="wcar-metric-subtitle">
                    <?php echo sprintf(__('Net Margin: %s%%', 'wc-advanced-reporting'), $net_revenue['net_margin']); ?>
                </div>
            </div>
            <div class="wcar-metric-card">
                <h4><?php _e('Gateway Fees', 'wc-advanced-reporting'); ?></h4>
                <div class="wcar-metric-value"><?php echo wc_price($net_revenue['gateway_fees']); ?></div>
            </div>
        </div>
    </div>

    <!-- Revenue Breakdown -->
    <div class="wcar-section-row">
        <div class="wcar-section-half">
            <h3><?php _e('Revenue Breakdown', 'wc-advanced-reporting'); ?></h3>
            <div class="wcar-chart-container">
                <canvas id="wcar-revenue-breakdown-chart"></canvas>
            </div>
            <div class="wcar-breakdown-table">
                <table>
                    <tr>
                        <td><?php _e('Product Revenue', 'wc-advanced-reporting'); ?></td>
                        <td><?php echo wc_price($revenue_breakdown['product_revenue']); ?></td>
                        <td><?php echo $revenue_breakdown['breakdown_percentage']['products']; ?>%</td>
                    </tr>
                    <tr>
                        <td><?php _e('Shipping Revenue', 'wc-advanced-reporting'); ?></td>
                        <td><?php echo wc_price($revenue_breakdown['shipping_revenue']); ?></td>
                        <td><?php echo $revenue_breakdown['breakdown_percentage']['shipping']; ?>%</td>
                    </tr>
                    <tr>
                        <td><?php _e('Tax Revenue', 'wc-advanced-reporting'); ?></td>
                        <td><?php echo wc_price($revenue_breakdown['tax_revenue']); ?></td>
                        <td><?php echo $revenue_breakdown['breakdown_percentage']['taxes']; ?>%</td>
                    </tr>
                    <tr>
                        <td><?php _e('Fees Revenue', 'wc-advanced-reporting'); ?></td>
                        <td><?php echo wc_price($revenue_breakdown['fees_revenue']); ?></td>
                        <td><?php echo $revenue_breakdown['breakdown_percentage']['fees']; ?>%</td>
                    </tr>
                    <tr>
                        <td><?php _e('Discounts', 'wc-advanced-reporting'); ?></td>
                        <td class="negative"><?php echo wc_price($revenue_breakdown['discounts']); ?></td>
                        <td>-</td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="wcar-section-half">
            <h3><?php _e('Payment Status', 'wc-advanced-reporting'); ?></h3>
            <div class="wcar-chart-container">
                <canvas id="wcar-payment-status-chart"></canvas>
            </div>
            <div class="wcar-payment-summary">
                <div class="wcar-payment-stat">
                    <span class="status-indicator paid"></span>
                    <div>
                        <strong><?php _e('Paid', 'wc-advanced-reporting'); ?></strong>
                        <p><?php echo $payment_status['summary']['paid']['count']; ?> orders - <?php echo wc_price($payment_status['summary']['paid']['amount']); ?></p>
                    </div>
                </div>
                <div class="wcar-payment-stat">
                    <span class="status-indicator pending"></span>
                    <div>
                        <strong><?php _e('Pending', 'wc-advanced-reporting'); ?></strong>
                        <p><?php echo $payment_status['summary']['pending']['count']; ?> orders - <?php echo wc_price($payment_status['summary']['pending']['amount']); ?></p>
                    </div>
                </div>
                <div class="wcar-payment-stat">
                    <span class="status-indicator failed"></span>
                    <div>
                        <strong><?php _e('Failed', 'wc-advanced-reporting'); ?></strong>
                        <p><?php echo $payment_status['summary']['failed']['count']; ?> orders - <?php echo wc_price($payment_status['summary']['failed']['amount']); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Refunds and Returns -->
    <div class="wcar-refunds-section">
        <h3><?php _e('Refunds and Returns', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-refund-metrics">
            <div class="wcar-refund-stat">
                <label><?php _e('Total Refunds', 'wc-advanced-reporting'); ?></label>
                <span><?php echo $refund_analysis['total_refunds']; ?></span>
            </div>
            <div class="wcar-refund-stat">
                <label><?php _e('Refund Amount', 'wc-advanced-reporting'); ?></label>
                <span><?php echo wc_price($refund_analysis['refund_amount']); ?></span>
            </div>
            <div class="wcar-refund-stat">
                <label><?php _e('Refund Rate', 'wc-advanced-reporting'); ?></label>
                <span><?php echo $refund_analysis['refund_rate']; ?>%</span>
            </div>
            <div class="wcar-refund-stat">
                <label><?php _e('Avg Refund', 'wc-advanced-reporting'); ?></label>
                <span><?php echo wc_price($refund_analysis['average_refund']); ?></span>
            </div>
        </div>

        <?php if (!empty($refund_analysis['refunds_by_product'])): ?>
        <h4><?php _e('Top Refunded Products', 'wc-advanced-reporting'); ?></h4>
        <table class="wcar-data-table">
            <thead>
                <tr>
                    <th><?php _e('Product', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Refund Count', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Amount', 'wc-advanced-reporting'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($refund_analysis['refunds_by_product'], 0, 5) as $product): ?>
                <tr>
                    <td><?php echo esc_html($product['product_name']); ?></td>
                    <td><?php echo $product['refund_count']; ?></td>
                    <td><?php echo wc_price($product['refund_amount']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Tax Collection -->
    <div class="wcar-tax-section">
        <h3><?php _e('Tax Collection Summary', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-tax-overview">
            <div class="wcar-tax-total">
                <h4><?php _e('Total Tax Collected', 'wc-advanced-reporting'); ?></h4>
                <div class="wcar-big-value"><?php echo wc_price($tax_collected['total_tax']); ?></div>
                <div class="wcar-tax-breakdown">
                    <span><?php echo sprintf(__('Product Tax: %s', 'wc-advanced-reporting'), wc_price($tax_collected['product_tax'])); ?></span>
                    <span><?php echo sprintf(__('Shipping Tax: %s', 'wc-advanced-reporting'), wc_price($tax_collected['shipping_tax'])); ?></span>
                </div>
            </div>
            <div class="wcar-tax-by-jurisdiction">
                <h4><?php _e('Tax by Jurisdiction', 'wc-advanced-reporting'); ?></h4>
                <table class="wcar-data-table">
                    <thead>
                        <tr>
                            <th><?php _e('Tax Rate', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Orders', 'wc-advanced-reporting'); ?></th>
                            <th><?php _e('Amount', 'wc-advanced-reporting'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($tax_collected['tax_by_rate'], 0, 5) as $tax): ?>
                        <tr>
                            <td><?php echo esc_html($tax['tax_label']); ?></td>
                            <td><?php echo $tax['order_count']; ?></td>
                            <td><?php echo wc_price($tax['total_tax']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Gateway Fees -->
    <div class="wcar-gateway-section">
        <h3><?php _e('Payment Gateway Fees', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-gateway-summary">
            <div class="wcar-gateway-total">
                <label><?php _e('Total Fees:', 'wc-advanced-reporting'); ?></label>
                <span><?php echo wc_price($gateway_fees['total_fees']); ?></span>
            </div>
            <div class="wcar-gateway-rate">
                <label><?php _e('Average Rate:', 'wc-advanced-reporting'); ?></label>
                <span><?php echo $gateway_fees['average_rate']; ?>%</span>
            </div>
        </div>
        <table class="wcar-data-table">
            <thead>
                <tr>
                    <th><?php _e('Payment Method', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Orders', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Volume', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Fees', 'wc-advanced-reporting'); ?></th>
                    <th><?php _e('Effective Rate', 'wc-advanced-reporting'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($gateway_fees['gateway_fees'] as $gateway): ?>
                <tr>
                    <td><?php echo esc_html($gateway['payment_method_title']); ?></td>
                    <td><?php echo $gateway['order_count']; ?></td>
                    <td><?php echo wc_price($gateway['total_amount']); ?></td>
                    <td><?php echo wc_price($gateway['total_fees']); ?></td>
                    <td><?php echo $gateway['effective_rate']; ?>%</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Cash Flow Chart -->
    <div class="wcar-cashflow-section">
        <h3><?php _e('Cash Flow', 'wc-advanced-reporting'); ?></h3>
        <div class="wcar-cashflow-summary">
            <div class="wcar-cashflow-stat">
                <label><?php _e('Total Inflow:', 'wc-advanced-reporting'); ?></label>
                <span class="positive"><?php echo wc_price($cash_flow['summary']['total_inflow']); ?></span>
            </div>
            <div class="wcar-cashflow-stat">
                <label><?php _e('Total Outflow:', 'wc-advanced-reporting'); ?></label>
                <span class="negative"><?php echo wc_price($cash_flow['summary']['total_outflow']); ?></span>
            </div>
            <div class="wcar-cashflow-stat">
                <label><?php _e('Net Cash Flow:', 'wc-advanced-reporting'); ?></label>
                <span class="<?php echo $cash_flow['summary']['net_cash_flow'] >= 0 ? 'positive' : 'negative'; ?>">
                    <?php echo wc_price($cash_flow['summary']['net_cash_flow']); ?>
                </span>
            </div>
        </div>
        <div class="wcar-chart-container">
            <canvas id="wcar-cashflow-chart"></canvas>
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

    // Revenue Breakdown Chart
    var revenueCtx = document.getElementById('wcar-revenue-breakdown-chart').getContext('2d');
    var revenueChart = new Chart(revenueCtx, {
        type: 'pie',
        data: {
            labels: ['Products', 'Shipping', 'Taxes', 'Fees'],
            datasets: [{
                data: [
                    <?php echo $revenue_breakdown['product_revenue']; ?>,
                    <?php echo $revenue_breakdown['shipping_revenue']; ?>,
                    <?php echo $revenue_breakdown['tax_revenue']; ?>,
                    <?php echo $revenue_breakdown['fees_revenue']; ?>
                ],
                backgroundColor: ['#4BC0C0', '#FF6384', '#FFCE56', '#9966FF']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            var value = context.parsed;
                            var total = context.dataset.data.reduce((a, b) => a + b, 0);
                            var percentage = ((value / total) * 100).toFixed(1);
                            return context.label + ': <?php echo html_entity_decode($revenue_breakdown['currency_symbol']); ?>' +
                                   value.toLocaleString() + ' (' + percentage + '%)';
                        }
                    }
                }
            }
        }
    });

    // Payment Status Chart
    var statusCtx = document.getElementById('wcar-payment-status-chart').getContext('2d');
    var statusChart = new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Paid', 'Pending', 'Failed'],
            datasets: [{
                data: [
                    <?php echo $payment_status['summary']['paid']['count']; ?>,
                    <?php echo $payment_status['summary']['pending']['count']; ?>,
                    <?php echo $payment_status['summary']['failed']['count']; ?>
                ],
                backgroundColor: ['#46b450', '#f0ad4e', '#dc3232']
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

    // Cash Flow Chart
    var cashflowCtx = document.getElementById('wcar-cashflow-chart').getContext('2d');
    var cashflowChart = new Chart(cashflowCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($cash_flow['cash_flow'], 'period_label')); ?>,
            datasets: [{
                label: '<?php _e('Inflow', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode(array_column($cash_flow['cash_flow'], 'inflow')); ?>,
                backgroundColor: 'rgba(70, 180, 80, 0.5)',
                borderColor: 'rgba(70, 180, 80, 1)',
                borderWidth: 1
            }, {
                label: '<?php _e('Outflow', 'wc-advanced-reporting'); ?>',
                data: <?php echo json_encode(array_map(function($v) { return -$v; }, array_column($cash_flow['cash_flow'], 'outflow'))); ?>,
                backgroundColor: 'rgba(220, 50, 50, 0.5)',
                borderColor: 'rgba(220, 50, 50, 1)',
                borderWidth: 1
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
                            return '<?php echo html_entity_decode($revenue_breakdown['currency_symbol']); ?>' + Math.abs(value).toLocaleString();
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            var value = Math.abs(context.parsed.y);
                            return context.dataset.label + ': <?php echo html_entity_decode($revenue_breakdown['currency_symbol']); ?>' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });

    // Export functionality
    $('.wcar-export-btn').on('click', function() {
        window.location.href = '<?php echo admin_url('admin-ajax.php'); ?>?action=wcar_export_financial_summary&date_range=<?php echo $date_range; ?>&start_date=<?php echo $dates['start']; ?>&end_date=<?php echo $dates['end']; ?>&nonce=<?php echo wp_create_nonce('wcar_export'); ?>';
    });
});
</script>

<style>
.wcar-financial-summary {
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

.wcar-revenue-overview {
    background: white;
    padding: 20px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-revenue-overview h3 {
    margin-top: 0;
    margin-bottom: 20px;
}

.wcar-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.wcar-metric-card {
    padding: 15px;
    background: #f8f8f8;
    border-radius: 3px;
    border-left: 3px solid #0073aa;
}

.wcar-metric-card h4 {
    margin: 0 0 10px 0;
    font-size: 13px;
    color: #666;
    font-weight: normal;
}

.wcar-metric-value {
    font-size: 24px;
    font-weight: bold;
    color: #333;
}

.wcar-metric-value.negative {
    color: #dc3232;
}

.wcar-metric-value.primary {
    color: #0073aa;
}

.wcar-metric-subtitle {
    font-size: 11px;
    color: #999;
    margin-top: 5px;
}

.wcar-section-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}

.wcar-section-half {
    background: white;
    padding: 20px;
    border-radius: 5px;
}

.wcar-section-half h3 {
    margin-top: 0;
    margin-bottom: 15px;
}

.wcar-chart-container {
    height: 250px;
    margin-bottom: 20px;
}

.wcar-breakdown-table table {
    width: 100%;
    border-collapse: collapse;
}

.wcar-breakdown-table td {
    padding: 8px;
    border-bottom: 1px solid #eee;
}

.wcar-breakdown-table td:last-child {
    text-align: right;
    font-weight: bold;
}

.wcar-breakdown-table .negative {
    color: #dc3232;
}

.wcar-payment-summary {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.wcar-payment-stat {
    display: flex;
    gap: 15px;
    align-items: center;
}

.status-indicator {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.status-indicator.paid {
    background: #46b450;
}

.status-indicator.pending {
    background: #f0ad4e;
}

.status-indicator.failed {
    background: #dc3232;
}

.wcar-refunds-section,
.wcar-tax-section,
.wcar-gateway-section,
.wcar-cashflow-section {
    background: white;
    padding: 20px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-refund-metrics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-refund-stat {
    text-align: center;
}

.wcar-refund-stat label {
    display: block;
    font-size: 12px;
    color: #666;
    margin-bottom: 5px;
}

.wcar-refund-stat span {
    font-size: 20px;
    font-weight: bold;
    color: #333;
}

.wcar-data-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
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

.wcar-tax-overview {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 30px;
}

.wcar-tax-total {
    text-align: center;
}

.wcar-big-value {
    font-size: 32px;
    font-weight: bold;
    color: #0073aa;
    margin: 20px 0;
}

.wcar-tax-breakdown {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 12px;
    color: #666;
}

.wcar-gateway-summary {
    display: flex;
    gap: 30px;
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f8f8;
    border-radius: 3px;
}

.wcar-gateway-total,
.wcar-gateway-rate {
    display: flex;
    align-items: center;
    gap: 10px;
}

.wcar-gateway-total label,
.wcar-gateway-rate label {
    font-weight: 500;
}

.wcar-gateway-total span,
.wcar-gateway-rate span {
    font-size: 18px;
    font-weight: bold;
    color: #333;
}

.wcar-cashflow-summary {
    display: flex;
    gap: 30px;
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f8f8;
    border-radius: 3px;
}

.wcar-cashflow-stat {
    flex: 1;
}

.wcar-cashflow-stat label {
    display: block;
    font-size: 12px;
    color: #666;
    margin-bottom: 5px;
}

.wcar-cashflow-stat span {
    font-size: 18px;
    font-weight: bold;
}

.wcar-cashflow-stat span.positive {
    color: #46b450;
}

.wcar-cashflow-stat span.negative {
    color: #dc3232;
}

@media (max-width: 768px) {
    .wcar-report-header {
        flex-direction: column;
        gap: 15px;
    }

    .wcar-date-selector form {
        flex-wrap: wrap;
    }

    .wcar-section-row {
        grid-template-columns: 1fr;
    }

    .wcar-tax-overview {
        grid-template-columns: 1fr;
    }
}
</style>