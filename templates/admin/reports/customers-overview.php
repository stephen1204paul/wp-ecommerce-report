<?php
/**
 * Customer Reports Overview Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get customer reports instance
$customer_reports = new WCAR_Customer_Reports();

// Get date range from filter
$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-01' ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

// Get comparison date range
$comparison_enabled = isset( $_GET['compare'] ) && $_GET['compare'] === '1';
$comparison_range = null;
if ( $comparison_enabled ) {
    $period_length = strtotime( $date_range['end'] ) - strtotime( $date_range['start'] );
    $comparison_range = array(
        'start' => date( 'Y-m-d', strtotime( $date_range['start'] ) - $period_length - DAY_IN_SECONDS ),
        'end' => date( 'Y-m-d', strtotime( $date_range['start'] ) - DAY_IN_SECONDS )
    );
}

// Get key metrics
$total_customers = $customer_reports->get_first_vs_returning( $date_range );
$avg_clv = $customer_reports->get_average_clv();
$retention_rate = $customer_reports->get_retention_rate( $date_range );
$avg_orders = $customer_reports->get_average_orders_per_customer( $date_range );
$churn_rate = $customer_reports->get_churn_rate( $date_range );
$acquisition = $customer_reports->get_customer_acquisition_over_time( $date_range );
$top_customers = $customer_reports->get_top_customers( 10, $date_range );
$segments = $customer_reports->get_customer_segments();

// Calculate segment distribution
$segment_distribution = array();
$total_segmented = 0;
foreach ( $segments as $segment_name => $segment_data ) {
    if ( ! empty( $segment_data ) && is_array( $segment_data ) ) {
        $count = is_array( $segment_data ) && isset( $segment_data['count'] )
            ? $segment_data['count']
            : count( $segment_data );
        $segment_distribution[] = array(
            'name' => ucwords( str_replace( '_', ' ', $segment_name ) ),
            'value' => $count
        );
        $total_segmented += $count;
    }
}
?>

<div class="wcar-customers-overview wrap">
    <h1><?php esc_html_e( 'Customer Analytics', 'wc-advanced-reports' ); ?>
        <span class="wcar-tooltip">
            <span class="dashicons dashicons-info"></span>
            <span class="wcar-tooltip-content">
                <?php esc_html_e( 'Comprehensive customer behavior analysis including CLV, retention, and segmentation.', 'wc-advanced-reports' ); ?>
            </span>
        </span>
    </h1>

    <!-- Date Filter -->
    <div class="wcar-date-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-customers" />
            <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reports' ); ?></label>
            <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />

            <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reports' ); ?></label>
            <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />

            <label>
                <input type="checkbox" name="compare" value="1" <?php checked( $comparison_enabled ); ?> />
                <?php esc_html_e( 'Compare to Previous Period', 'wc-advanced-reports' ); ?>
            </label>

            <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Filter', 'wc-advanced-reports' ); ?></button>

            <div class="wcar-quick-filters">
                <button type="button" class="button wcar-quick-filter" data-range="today"><?php esc_html_e( 'Today', 'wc-advanced-reports' ); ?></button>
                <button type="button" class="button wcar-quick-filter" data-range="7days"><?php esc_html_e( 'Last 7 Days', 'wc-advanced-reports' ); ?></button>
                <button type="button" class="button wcar-quick-filter" data-range="30days"><?php esc_html_e( 'Last 30 Days', 'wc-advanced-reports' ); ?></button>
                <button type="button" class="button wcar-quick-filter" data-range="month"><?php esc_html_e( 'This Month', 'wc-advanced-reports' ); ?></button>
                <button type="button" class="button wcar-quick-filter" data-range="quarter"><?php esc_html_e( 'This Quarter', 'wc-advanced-reports' ); ?></button>
                <button type="button" class="button wcar-quick-filter" data-range="year"><?php esc_html_e( 'This Year', 'wc-advanced-reports' ); ?></button>
            </div>
        </form>
    </div>

    <!-- Key Metrics Cards -->
    <div class="wcar-metrics-grid">
        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Total Customers', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-metric-value"><?php echo number_format( $total_customers['total'] ); ?></div>
            <div class="wcar-metric-breakdown">
                <span class="wcar-metric-new">
                    <span class="dashicons dashicons-plus-alt"></span>
                    <?php echo sprintf( __( '%s New (%s%%)', 'wc-advanced-reports' ),
                        number_format( $total_customers['first_time'] ),
                        $total_customers['first_time_percentage']
                    ); ?>
                </span>
                <span class="wcar-metric-returning">
                    <span class="dashicons dashicons-backup"></span>
                    <?php echo sprintf( __( '%s Returning (%s%%)', 'wc-advanced-reports' ),
                        number_format( $total_customers['returning'] ),
                        $total_customers['returning_percentage']
                    ); ?>
                </span>
            </div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Average CLV', 'wc-advanced-reports' ); ?>
                <span class="wcar-tooltip">
                    <span class="dashicons dashicons-info"></span>
                    <span class="wcar-tooltip-content">
                        <?php esc_html_e( 'Customer Lifetime Value - the average total revenue generated by a customer throughout their relationship with your store.', 'wc-advanced-reports' ); ?>
                    </span>
                </span>
            </h3>
            <div class="wcar-metric-value"><?php echo wc_price( $avg_clv ); ?></div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Retention Rate', 'wc-advanced-reports' ); ?>
                <span class="wcar-tooltip">
                    <span class="dashicons dashicons-info"></span>
                    <span class="wcar-tooltip-content">
                        <?php esc_html_e( 'Percentage of customers who made repeat purchases in this period.', 'wc-advanced-reports' ); ?>
                    </span>
                </span>
            </h3>
            <div class="wcar-metric-value"><?php echo number_format( $retention_rate, 1 ); ?>%</div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Avg Orders/Customer', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-metric-value"><?php echo number_format( $avg_orders, 2 ); ?></div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Churn Rate', 'wc-advanced-reports' ); ?>
                <span class="wcar-tooltip">
                    <span class="dashicons dashicons-info"></span>
                    <span class="wcar-tooltip-content">
                        <?php esc_html_e( 'Percentage of customers who haven\'t made a purchase in the last 90 days.', 'wc-advanced-reports' ); ?>
                    </span>
                </span>
            </h3>
            <div class="wcar-metric-value wcar-negative"><?php echo number_format( $churn_rate, 1 ); ?>%</div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="wcar-charts-row">
        <!-- Customer Growth Chart -->
        <div class="wcar-chart-container wcar-chart-large">
            <h2><?php esc_html_e( 'Customer Acquisition Over Time', 'wc-advanced-reports' ); ?></h2>
            <canvas id="customerGrowthChart"></canvas>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var ctx = document.getElementById('customerGrowthChart').getContext('2d');
                    var acquisitionData = <?php echo json_encode( $acquisition ); ?>;

                    new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: acquisitionData.map(function(item) { return item.month; }),
                            datasets: [{
                                label: 'New Customers',
                                data: acquisitionData.map(function(item) { return item.new_customers; }),
                                borderColor: 'rgb(34, 197, 94)',
                                backgroundColor: 'rgba(34, 197, 94, 0.1)',
                                tension: 0.1
                            }, {
                                label: 'Cumulative Total',
                                data: acquisitionData.map(function(item) { return item.cumulative_total; }),
                                borderColor: 'rgb(59, 130, 246)',
                                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                                tension: 0.1,
                                yAxisID: 'y1'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'top',
                                },
                                title: {
                                    display: false
                                }
                            },
                            scales: {
                                y: {
                                    type: 'linear',
                                    display: true,
                                    position: 'left',
                                    title: {
                                        display: true,
                                        text: 'New Customers'
                                    }
                                },
                                y1: {
                                    type: 'linear',
                                    display: true,
                                    position: 'right',
                                    title: {
                                        display: true,
                                        text: 'Cumulative Total'
                                    },
                                    grid: {
                                        drawOnChartArea: false,
                                    }
                                }
                            }
                        }
                    });
                });
            </script>
        </div>

        <!-- Segment Distribution Chart -->
        <div class="wcar-chart-container wcar-chart-small">
            <h2><?php esc_html_e( 'Customer Segments', 'wc-advanced-reports' ); ?></h2>
            <canvas id="segmentChart"></canvas>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var ctx = document.getElementById('segmentChart').getContext('2d');
                    var segmentData = <?php echo json_encode( $segment_distribution ); ?>;

                    new Chart(ctx, {
                        type: 'doughnut',
                        data: {
                            labels: segmentData.map(function(item) { return item.name; }),
                            datasets: [{
                                data: segmentData.map(function(item) { return item.value; }),
                                backgroundColor: [
                                    '#22c55e', '#10b981', '#06b6d4', '#0ea5e9',
                                    '#3b82f6', '#8b5cf6', '#a855f7', '#f59e0b',
                                    '#ef4444', '#dc2626', '#991b1b'
                                ]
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
                                            var total = context.dataset.data.reduce(function(a, b) { return a + b; }, 0);
                                            var percentage = ((value / total) * 100).toFixed(1);
                                            return label + ': ' + value + ' (' + percentage + '%)';
                                        }
                                    }
                                }
                            }
                        }
                    });
                });
            </script>
        </div>
    </div>

    <!-- Top Customers Table -->
    <div class="wcar-table-section">
        <h2><?php esc_html_e( 'Top Customers', 'wc-advanced-reports' ); ?>
            <button class="button button-secondary wcar-export-btn" data-export="top-customers">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e( 'Export CSV', 'wc-advanced-reports' ); ?>
            </button>
        </h2>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Customer', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Email', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Total Spent', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Orders', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Avg Order Value', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Last Order', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'wc-advanced-reports' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $top_customers as $customer ) : ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html( $customer['customer_name'] ); ?></strong>
                        </td>
                        <td><?php echo esc_html( $customer['customer_email'] ); ?></td>
                        <td><?php echo wc_price( $customer['total_spent'] ); ?></td>
                        <td><?php echo number_format( $customer['order_count'] ); ?></td>
                        <td><?php echo wc_price( $customer['total_spent'] / $customer['order_count'] ); ?></td>
                        <td><?php echo date_i18n( get_option( 'date_format' ), strtotime( $customer['last_order_date'] ) ); ?></td>
                        <td>
                            <a href="<?php echo admin_url( 'user-edit.php?user_id=' . $customer['customer_id'] ); ?>" class="button button-small">
                                <?php esc_html_e( 'View Profile', 'wc-advanced-reports' ); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Action Buttons -->
    <div class="wcar-actions">
        <a href="?page=wcar-customer-segments" class="button button-primary">
            <?php esc_html_e( 'View Detailed Segments', 'wc-advanced-reports' ); ?>
        </a>
        <a href="?page=wcar-cohort-analysis" class="button">
            <?php esc_html_e( 'Cohort Analysis', 'wc-advanced-reports' ); ?>
        </a>
        <a href="?page=wcar-customer-map" class="button">
            <?php esc_html_e( 'Geographic Distribution', 'wc-advanced-reports' ); ?>
        </a>
    </div>
</div>

<style>
.wcar-customers-overview {
    padding: 20px;
}

.wcar-date-filter {
    background: #fff;
    padding: 20px;
    margin-bottom: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.wcar-date-filter form {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.wcar-quick-filters {
    margin-top: 10px;
    display: flex;
    gap: 5px;
}

.wcar-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-metric-card {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.wcar-metric-card h3 {
    margin: 0 0 10px 0;
    color: #666;
    font-size: 14px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 5px;
}

.wcar-metric-value {
    font-size: 32px;
    font-weight: bold;
    color: #333;
}

.wcar-metric-value.wcar-negative {
    color: #dc2626;
}

.wcar-metric-breakdown {
    margin-top: 10px;
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 13px;
    color: #666;
}

.wcar-metric-new {
    color: #22c55e;
}

.wcar-metric-returning {
    color: #3b82f6;
}

.wcar-charts-row {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-chart-container {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.wcar-chart-container h2 {
    margin: 0 0 20px 0;
    font-size: 18px;
    color: #333;
}

.wcar-chart-container canvas {
    max-height: 300px;
}

.wcar-table-section {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 20px;
}

.wcar-table-section h2 {
    margin: 0 0 20px 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.wcar-export-btn {
    font-size: 13px;
}

.wcar-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}

.wcar-tooltip {
    position: relative;
    display: inline-block;
    cursor: help;
}

.wcar-tooltip .dashicons {
    font-size: 16px;
    color: #999;
}

.wcar-tooltip-content {
    visibility: hidden;
    width: 250px;
    background-color: #333;
    color: #fff;
    text-align: left;
    border-radius: 4px;
    padding: 10px;
    position: absolute;
    z-index: 1;
    bottom: 125%;
    left: 50%;
    margin-left: -125px;
    opacity: 0;
    transition: opacity 0.3s;
    font-size: 12px;
    font-weight: normal;
}

.wcar-tooltip:hover .wcar-tooltip-content {
    visibility: visible;
    opacity: 1;
}

.wcar-tooltip-content::after {
    content: "";
    position: absolute;
    top: 100%;
    left: 50%;
    margin-left: -5px;
    border-width: 5px;
    border-style: solid;
    border-color: #333 transparent transparent transparent;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Quick filter buttons
    $('.wcar-quick-filter').on('click', function() {
        var range = $(this).data('range');
        var today = new Date();
        var startDate, endDate = today.toISOString().split('T')[0];

        switch(range) {
            case 'today':
                startDate = endDate;
                break;
            case '7days':
                startDate = new Date(today.setDate(today.getDate() - 7)).toISOString().split('T')[0];
                break;
            case '30days':
                startDate = new Date(today.setDate(today.getDate() - 30)).toISOString().split('T')[0];
                break;
            case 'month':
                startDate = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
                break;
            case 'quarter':
                var quarter = Math.floor(today.getMonth() / 3);
                startDate = new Date(today.getFullYear(), quarter * 3, 1).toISOString().split('T')[0];
                break;
            case 'year':
                startDate = new Date(today.getFullYear(), 0, 1).toISOString().split('T')[0];
                break;
        }

        $('#start_date').val(startDate);
        $('#end_date').val(endDate);
        $(this).closest('form').submit();
    });

    // Export functionality
    $('.wcar-export-btn').on('click', function() {
        var exportType = $(this).data('export');
        var url = ajaxurl + '?action=wcar_export_data&type=' + exportType;
        url += '&start_date=' + $('#start_date').val();
        url += '&end_date=' + $('#end_date').val();
        window.location.href = url;
    });
});
</script>