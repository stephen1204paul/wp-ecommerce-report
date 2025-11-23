<?php
/**
 * Coupon Performance Report Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get coupon data
$coupon_reports = new WCAR_Coupon_Reports();
$marketing_reports = new WCAR_Marketing_Reports();

$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-d', strtotime( '-30 days' ) ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

$coupon_performance = $marketing_reports->get_coupon_performance( $date_range );
$usage_over_time = $coupon_reports->get_coupon_usage_over_time( $date_range );
$discount_given = $coupon_reports->get_discount_given( $date_range );
$revenue_with_coupons = $coupon_reports->get_revenue_with_coupons( $date_range );
$most_used = $coupon_reports->get_most_used_coupons( 10 );
$customer_overlap = $coupon_reports->get_coupon_customer_overlap();

// Handle export request
if ( isset( $_GET['export'] ) && $_GET['export'] === 'csv' ) {
    wcar_export_coupon_data( $coupon_performance['coupons'], $date_range );
    exit;
}

?>
<div class="wcar-coupon-performance-report">
    <div class="wcar-report-header">
        <h2><?php esc_html_e( 'Coupon Performance Analysis', 'wc-advanced-reporting' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Track coupon usage, discount impact, and ROI to optimize your promotions', 'wc-advanced-reporting' ); ?>
        </p>
    </div>

    <!-- Date Range and Export -->
    <div class="wcar-report-controls">
        <form method="get" action="" class="wcar-date-filter">
            <input type="hidden" name="page" value="wc-advanced-reporting" />
            <input type="hidden" name="tab" value="coupon-performance" />

            <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />

            <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />

            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Update Report', 'wc-advanced-reporting' ); ?>
            </button>

            <a href="<?php echo esc_url( add_query_arg( 'export', 'csv' ) ); ?>" class="button button-secondary">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e( 'Export CSV', 'wc-advanced-reporting' ); ?>
            </a>
        </form>
    </div>

    <!-- Summary Metrics -->
    <div class="wcar-coupon-summary">
        <div class="wcar-metric-grid">
            <div class="wcar-metric-card">
                <div class="wcar-metric-icon">
                    <span class="dashicons dashicons-tickets-alt"></span>
                </div>
                <div class="wcar-metric-content">
                    <h4><?php esc_html_e( 'Total Coupons Used', 'wc-advanced-reporting' ); ?></h4>
                    <div class="wcar-metric-value">
                        <?php echo esc_html( $coupon_performance['summary']['total_coupons_used'] ); ?>
                    </div>
                    <div class="wcar-metric-detail">
                        <?php echo esc_html( sprintf(
                            __( '%s total uses', 'wc-advanced-reporting' ),
                            number_format( $coupon_performance['summary']['total_usage_count'] )
                        ) ); ?>
                    </div>
                </div>
            </div>

            <div class="wcar-metric-card">
                <div class="wcar-metric-icon">
                    <span class="dashicons dashicons-tag"></span>
                </div>
                <div class="wcar-metric-content">
                    <h4><?php esc_html_e( 'Total Discount Given', 'wc-advanced-reporting' ); ?></h4>
                    <div class="wcar-metric-value">
                        <?php echo wc_price( $coupon_performance['summary']['total_discount_given'] ); ?>
                    </div>
                    <div class="wcar-metric-detail">
                        <?php echo wc_price( $coupon_performance['summary']['avg_discount_per_order'] ); ?>
                        <?php esc_html_e( 'avg per order', 'wc-advanced-reporting' ); ?>
                    </div>
                </div>
            </div>

            <div class="wcar-metric-card">
                <div class="wcar-metric-icon">
                    <span class="dashicons dashicons-chart-area"></span>
                </div>
                <div class="wcar-metric-content">
                    <h4><?php esc_html_e( 'Revenue with Coupons', 'wc-advanced-reporting' ); ?></h4>
                    <div class="wcar-metric-value">
                        <?php echo wc_price( $coupon_performance['summary']['total_revenue'] ); ?>
                    </div>
                    <div class="wcar-metric-detail">
                        <?php
                        $discount_rate = $coupon_performance['summary']['total_revenue'] > 0 ?
                            round( ( $coupon_performance['summary']['total_discount_given'] /
                                    $coupon_performance['summary']['total_revenue'] ) * 100, 2 ) : 0;
                        echo esc_html( $discount_rate . '% discount rate' );
                        ?>
                    </div>
                </div>
            </div>

            <div class="wcar-metric-card">
                <div class="wcar-metric-icon">
                    <span class="dashicons dashicons-groups"></span>
                </div>
                <div class="wcar-metric-content">
                    <h4><?php esc_html_e( 'Customer Usage', 'wc-advanced-reporting' ); ?></h4>
                    <div class="wcar-metric-value">
                        <?php echo esc_html( $customer_overlap['summary']['coupon_usage_rate'] ); ?>%
                    </div>
                    <div class="wcar-metric-detail">
                        <?php echo esc_html( sprintf(
                            __( '%s of %s customers', 'wc-advanced-reporting' ),
                            number_format( $customer_overlap['summary']['customers_using_coupons'] ),
                            number_format( $customer_overlap['summary']['total_customers'] )
                        ) ); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Usage Trend Chart -->
    <div class="wcar-usage-trend">
        <h3><?php esc_html_e( 'Coupon Usage Trend', 'wc-advanced-reporting' ); ?></h3>
        <canvas id="couponUsageTrendChart" height="100"></canvas>
    </div>

    <!-- Revenue Comparison -->
    <div class="wcar-revenue-comparison">
        <h3><?php esc_html_e( 'Revenue Impact Analysis', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-comparison-grid">
            <div class="wcar-comparison-card">
                <h4><?php esc_html_e( 'Orders with Coupons', 'wc-advanced-reporting' ); ?></h4>
                <div class="wcar-comparison-metrics">
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'Orders:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo esc_html( number_format( $revenue_with_coupons['with_coupons']['order_count'] ) ); ?></span>
                    </div>
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'Revenue:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo wc_price( $revenue_with_coupons['with_coupons']['total_revenue'] ); ?></span>
                    </div>
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'AOV:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo wc_price( $revenue_with_coupons['with_coupons']['avg_order_value'] ); ?></span>
                    </div>
                    <div class="wcar-comparison-item highlight">
                        <span class="label"><?php esc_html_e( 'Net Revenue:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo wc_price( $revenue_with_coupons['with_coupons']['net_revenue'] ); ?></span>
                    </div>
                </div>
            </div>

            <div class="wcar-comparison-card">
                <h4><?php esc_html_e( 'Orders without Coupons', 'wc-advanced-reporting' ); ?></h4>
                <div class="wcar-comparison-metrics">
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'Orders:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo esc_html( number_format( $revenue_with_coupons['without_coupons']['order_count'] ) ); ?></span>
                    </div>
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'Revenue:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo wc_price( $revenue_with_coupons['without_coupons']['total_revenue'] ); ?></span>
                    </div>
                    <div class="wcar-comparison-item">
                        <span class="label"><?php esc_html_e( 'AOV:', 'wc-advanced-reporting' ); ?></span>
                        <span class="value"><?php echo wc_price( $revenue_with_coupons['without_coupons']['avg_order_value'] ); ?></span>
                    </div>
                </div>
            </div>

            <div class="wcar-comparison-insights">
                <h4><?php esc_html_e( 'Key Insights', 'wc-advanced-reporting' ); ?></h4>
                <ul>
                    <li>
                        <?php
                        $aov_diff = $revenue_with_coupons['comparison']['aov_difference'];
                        if ( $aov_diff > 0 ) {
                            echo esc_html( sprintf(
                                __( 'Customers using coupons spend %s more per order', 'wc-advanced-reporting' ),
                                wc_price( abs( $aov_diff ) )
                            ) );
                        } else {
                            echo esc_html( sprintf(
                                __( 'Customers using coupons spend %s less per order', 'wc-advanced-reporting' ),
                                wc_price( abs( $aov_diff ) )
                            ) );
                        }
                        ?>
                    </li>
                    <li>
                        <?php echo esc_html( sprintf(
                            __( '%s%% of orders use coupons', 'wc-advanced-reporting' ),
                            $revenue_with_coupons['comparison']['coupon_orders_percentage']
                        ) ); ?>
                    </li>
                    <li>
                        <?php echo esc_html( sprintf(
                            __( 'Coupons drive %s%% of total revenue', 'wc-advanced-reporting' ),
                            $revenue_with_coupons['comparison']['coupon_revenue_percentage']
                        ) ); ?>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Top Performing Coupons -->
    <div class="wcar-top-coupons">
        <h3><?php esc_html_e( 'Top Performing Coupons', 'wc-advanced-reporting' ); ?></h3>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Coupon Code', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Type', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Usage', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Discount Given', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Revenue Generated', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'wc-advanced-reporting' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $most_used as $coupon ) : ?>
                    <tr>
                        <td>
                            <strong>
                                <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $coupon['coupon_id'] . '&action=edit' ) ); ?>">
                                    <?php echo esc_html( $coupon['coupon_code'] ); ?>
                                </a>
                            </strong>
                        </td>
                        <td>
                            <span class="wcar-coupon-type">
                                <?php echo esc_html( $coupon['discount_type'] ); ?>
                            </span>
                        </td>
                        <td>
                            <div class="wcar-usage-info">
                                <strong><?php echo esc_html( $coupon['usage_count'] ); ?></strong>
                                <?php esc_html_e( 'uses', 'wc-advanced-reporting' ); ?>
                                <br>
                                <small>
                                    <?php echo esc_html( $coupon['unique_customers'] ); ?>
                                    <?php esc_html_e( 'customers', 'wc-advanced-reporting' ); ?>
                                </small>
                            </div>
                        </td>
                        <td><?php echo wc_price( $coupon['total_discount'] ); ?></td>
                        <td>
                            <strong><?php echo wc_price( $coupon['total_revenue'] ); ?></strong>
                        </td>
                        <td>
                            <?php if ( $coupon['status'] === 'expired' ) : ?>
                                <span class="wcar-status expired"><?php esc_html_e( 'Expired', 'wc-advanced-reporting' ); ?></span>
                            <?php else : ?>
                                <span class="wcar-status active"><?php esc_html_e( 'Active', 'wc-advanced-reporting' ); ?></span>
                                <?php if ( $coupon['usage_remaining'] !== 'unlimited' ) : ?>
                                    <br>
                                    <small>
                                        <?php echo esc_html( $coupon['usage_remaining'] ); ?>
                                        <?php esc_html_e( 'uses left', 'wc-advanced-reporting' ); ?>
                                    </small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="button button-small view-coupon-details"
                                    data-coupon-id="<?php echo esc_attr( $coupon['coupon_id'] ); ?>">
                                <?php esc_html_e( 'View Details', 'wc-advanced-reporting' ); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Discount Distribution -->
    <div class="wcar-discount-distribution">
        <h3><?php esc_html_e( 'Discount Distribution by Type', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-discount-types">
            <?php foreach ( $discount_given['by_type'] as $type ) : ?>
                <div class="wcar-discount-type-card">
                    <h4><?php echo esc_html( $type['type'] ); ?></h4>
                    <div class="wcar-discount-stats">
                        <div class="stat-item">
                            <span class="stat-value"><?php echo esc_html( number_format( $type['order_count'] ) ); ?></span>
                            <span class="stat-label"><?php esc_html_e( 'Orders', 'wc-advanced-reporting' ); ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value"><?php echo wc_price( $type['total_discount'] ); ?></span>
                            <span class="stat-label"><?php esc_html_e( 'Total Discount', 'wc-advanced-reporting' ); ?></span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-value"><?php echo wc_price( $type['avg_discount'] ); ?></span>
                            <span class="stat-label"><?php esc_html_e( 'Avg Discount', 'wc-advanced-reporting' ); ?></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Customer Overlap Analysis -->
    <div class="wcar-customer-overlap">
        <h3><?php esc_html_e( 'Customer Coupon Behavior', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-overlap-summary">
            <p>
                <?php echo esc_html( sprintf(
                    __( '%s%% of customers who use coupons have used multiple different coupons', 'wc-advanced-reporting' ),
                    $customer_overlap['summary']['multi_coupon_rate']
                ) ); ?>
            </p>
        </div>

        <?php if ( ! empty( $customer_overlap['top_multi_users'] ) ) : ?>
            <h4><?php esc_html_e( 'Top Coupon Users', 'wc-advanced-reporting' ); ?></h4>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Customer', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Coupons Used', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Total Orders', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Total Discount', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Total Spent', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Discount Rate', 'wc-advanced-reporting' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $customer_overlap['top_multi_users'] as $user ) : ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user['customer_id'] ) ); ?>">
                                    <?php echo esc_html( $user['customer_email'] ); ?>
                                </a>
                            </td>
                            <td><?php echo esc_html( $user['coupons_used'] ); ?></td>
                            <td><?php echo esc_html( $user['total_orders'] ); ?></td>
                            <td><?php echo wc_price( $user['total_discount'] ); ?></td>
                            <td><?php echo wc_price( $user['total_spent'] ); ?></td>
                            <td>
                                <span class="wcar-discount-rate">
                                    <?php echo esc_html( $user['avg_discount_rate'] ); ?>%
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Coupon Details Modal -->
<div id="coupon-details-modal" class="wcar-modal" style="display: none;">
    <div class="wcar-modal-content">
        <span class="wcar-modal-close">&times;</span>
        <div id="coupon-details-content">
            <!-- Content loaded via AJAX -->
        </div>
    </div>
</div>

<style>
.wcar-coupon-performance-report {
    padding: 20px;
    background: #fff;
}

.wcar-report-controls {
    margin-bottom: 30px;
}

.wcar-date-filter {
    display: flex;
    gap: 15px;
    align-items: center;
    padding: 15px;
    background: #f5f5f5;
    border-radius: 5px;
}

.wcar-metric-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-metric-card {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 20px;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.wcar-metric-icon {
    flex-shrink: 0;
    width: 50px;
    height: 50px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 10px;
    color: white;
}

.wcar-metric-icon .dashicons {
    font-size: 24px;
    width: 24px;
    height: 24px;
}

.wcar-metric-content h4 {
    margin: 0 0 5px 0;
    color: #666;
    font-size: 14px;
    font-weight: normal;
}

.wcar-metric-value {
    font-size: 28px;
    font-weight: bold;
    color: #333;
}

.wcar-metric-detail {
    font-size: 12px;
    color: #999;
    margin-top: 5px;
}

.wcar-usage-trend {
    margin: 30px 0;
    padding: 20px;
    background: #fafafa;
    border-radius: 8px;
}

.wcar-revenue-comparison {
    margin: 30px 0;
}

.wcar-comparison-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 20px;
    margin-top: 20px;
}

.wcar-comparison-card {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    border: 1px solid #e0e0e0;
}

.wcar-comparison-card h4 {
    margin-top: 0;
    color: #333;
}

.wcar-comparison-metrics {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.wcar-comparison-item {
    display: flex;
    justify-content: space-between;
    padding: 5px 0;
    border-bottom: 1px solid #e0e0e0;
}

.wcar-comparison-item.highlight {
    background: #fff3cd;
    padding: 8px;
    margin: 5px -8px 0;
    border: none;
    font-weight: bold;
}

.wcar-comparison-insights {
    background: #e7f5ff;
    padding: 20px;
    border-radius: 8px;
}

.wcar-comparison-insights ul {
    margin: 10px 0 0 20px;
}

.wcar-top-coupons {
    margin: 30px 0;
}

.wcar-usage-info {
    line-height: 1.4;
}

.wcar-coupon-type {
    display: inline-block;
    padding: 3px 8px;
    background: #e0e0e0;
    border-radius: 3px;
    font-size: 12px;
}

.wcar-status {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 3px;
    font-size: 12px;
    font-weight: bold;
}

.wcar-status.active {
    background: #d4edda;
    color: #155724;
}

.wcar-status.expired {
    background: #f8d7da;
    color: #721c24;
}

.wcar-discount-distribution {
    margin: 30px 0;
}

.wcar-discount-types {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-discount-type-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
}

.wcar-discount-type-card h4 {
    margin-top: 0;
    color: #0073aa;
}

.wcar-discount-stats {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.stat-item {
    display: flex;
    justify-content: space-between;
}

.stat-value {
    font-weight: bold;
    color: #333;
}

.stat-label {
    color: #666;
    font-size: 12px;
}

.wcar-customer-overlap {
    margin: 30px 0;
    padding: 20px;
    background: #f0f8ff;
    border-radius: 8px;
}

.wcar-overlap-summary {
    padding: 15px;
    background: #fff;
    border-radius: 5px;
    margin-bottom: 20px;
}

.wcar-discount-rate {
    display: inline-block;
    padding: 3px 8px;
    background: #fff3cd;
    border-radius: 3px;
    font-weight: bold;
    color: #856404;
}

/* Modal Styles */
.wcar-modal {
    position: fixed;
    z-index: 999999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.4);
}

.wcar-modal-content {
    background-color: #fefefe;
    margin: 5% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 80%;
    max-width: 800px;
    border-radius: 8px;
    max-height: 80vh;
    overflow-y: auto;
}

.wcar-modal-close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.wcar-modal-close:hover,
.wcar-modal-close:focus {
    color: black;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Usage Trend Chart
    var ctx = document.getElementById('couponUsageTrendChart').getContext('2d');
    var chartData = {
        labels: [
            <?php foreach ( $usage_over_time as $data ) {
                echo "'" . esc_js( $data['date'] ) . "',";
            } ?>
        ],
        datasets: [{
            label: '<?php esc_html_e( 'Orders with Coupons', 'wc-advanced-reporting' ); ?>',
            data: [
                <?php foreach ( $usage_over_time as $data ) {
                    echo esc_js( $data['orders_with_coupon'] ) . ',';
                } ?>
            ],
            borderColor: '#667eea',
            backgroundColor: 'rgba(102, 126, 234, 0.1)',
            tension: 0.4
        }, {
            label: '<?php esc_html_e( 'Total Discount', 'wc-advanced-reporting' ); ?>',
            data: [
                <?php foreach ( $usage_over_time as $data ) {
                    echo esc_js( $data['total_discount'] ) . ',';
                } ?>
            ],
            borderColor: '#764ba2',
            backgroundColor: 'rgba(118, 75, 162, 0.1)',
            tension: 0.4,
            yAxisID: 'y1'
        }]
    };

    new Chart(ctx, {
        type: 'line',
        data: chartData,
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
                    position: 'left'
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    grid: {
                        drawOnChartArea: false
                    }
                }
            }
        }
    });

    // View Coupon Details
    $('.view-coupon-details').on('click', function() {
        var couponId = $(this).data('coupon-id');

        $.ajax({
            url: ajaxurl,
            data: {
                action: 'wcar_get_coupon_details',
                coupon_id: couponId,
                nonce: '<?php echo wp_create_nonce( 'wcar_ajax_nonce' ); ?>'
            },
            success: function(response) {
                $('#coupon-details-content').html(response);
                $('#coupon-details-modal').show();
            }
        });
    });

    // Close Modal
    $('.wcar-modal-close, .wcar-modal').on('click', function(e) {
        if (e.target === this) {
            $('.wcar-modal').hide();
        }
    });
});
</script>

<?php
/**
 * Export coupon data to CSV
 */
function wcar_export_coupon_data( $coupons, $date_range ) {
    header( 'Content-Type: text/csv' );
    header( 'Content-Disposition: attachment; filename="coupon-performance-' .
            $date_range['start'] . '-to-' . $date_range['end'] . '.csv"' );

    $output = fopen( 'php://output', 'w' );

    // Headers
    fputcsv( $output, array(
        'Coupon Code',
        'Type',
        'Usage Count',
        'Total Discount',
        'Total Revenue',
        'Average Order Value'
    ) );

    // Data
    foreach ( $coupons as $coupon ) {
        fputcsv( $output, array(
            $coupon['coupon_code'],
            $coupon['coupon_type'],
            $coupon['usage_count'],
            $coupon['total_discount'],
            $coupon['total_revenue'],
            $coupon['avg_order_value']
        ) );
    }

    fclose( $output );
}
?>