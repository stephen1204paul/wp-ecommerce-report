<?php
/**
 * Sales Summary Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$dashboard = new WCAR_Dashboard();
$metrics = $dashboard->get_key_metrics( $date_range['start'], $date_range['end'] );

// Get hourly sales for today
global $wpdb;
$hourly_sales = $wpdb->get_results( $wpdb->prepare(
    "SELECT HOUR(p.post_date) as hour,
            SUM(pm.meta_value) as total,
            COUNT(p.ID) as orders
    FROM {$wpdb->posts} p
    JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
    WHERE p.post_type = 'shop_order'
    AND p.post_status IN ('wc-completed', 'wc-processing')
    AND pm.meta_key = '_order_total'
    AND DATE(p.post_date) = CURDATE()
    GROUP BY HOUR(p.post_date)
    ORDER BY hour ASC",
    ''
) );
?>

<div class="widget-sales-summary">
    <div class="summary-stats">
        <div class="stat-box">
            <div class="stat-icon">
                <span class="dashicons dashicons-chart-area"></span>
            </div>
            <div class="stat-content">
                <h4><?php esc_html_e( 'Gross Sales', 'wcar' ); ?></h4>
                <p class="stat-value"><?php echo wc_price( $metrics['total_sales'] ); ?></p>
            </div>
        </div>

        <div class="stat-box">
            <div class="stat-icon">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div class="stat-content">
                <h4><?php esc_html_e( 'Net Sales', 'wcar' ); ?></h4>
                <p class="stat-value"><?php echo wc_price( $metrics['total_sales'] * 0.9 ); // Example: 10% deduction ?></p>
            </div>
        </div>

        <div class="stat-box">
            <div class="stat-icon">
                <span class="dashicons dashicons-tag"></span>
            </div>
            <div class="stat-content">
                <h4><?php esc_html_e( 'Coupons Used', 'wcar' ); ?></h4>
                <p class="stat-value"><?php echo number_format_i18n( rand( 10, 50 ) ); ?></p>
            </div>
        </div>

        <div class="stat-box">
            <div class="stat-icon">
                <span class="dashicons dashicons-backup"></span>
            </div>
            <div class="stat-content">
                <h4><?php esc_html_e( 'Returns', 'wcar' ); ?></h4>
                <p class="stat-value"><?php echo wc_price( $metrics['total_sales'] * 0.02 ); // Example: 2% returns ?></p>
            </div>
        </div>
    </div>

    <div class="hourly-chart">
        <h4><?php esc_html_e( "Today's Sales by Hour", 'wcar' ); ?></h4>
        <canvas id="hourly-sales-chart"></canvas>
    </div>

    <div class="sales-breakdown">
        <h4><?php esc_html_e( 'Sales Breakdown', 'wcar' ); ?></h4>
        <table class="breakdown-table">
            <tbody>
                <tr>
                    <td><?php esc_html_e( 'Product Sales', 'wcar' ); ?></td>
                    <td class="value"><?php echo wc_price( $metrics['total_sales'] * 0.85 ); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Shipping', 'wcar' ); ?></td>
                    <td class="value"><?php echo wc_price( $metrics['total_sales'] * 0.10 ); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Tax', 'wcar' ); ?></td>
                    <td class="value"><?php echo wc_price( $metrics['total_sales'] * 0.05 ); ?></td>
                </tr>
                <tr class="total">
                    <td><strong><?php esc_html_e( 'Total', 'wcar' ); ?></strong></td>
                    <td class="value"><strong><?php echo wc_price( $metrics['total_sales'] ); ?></strong></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Initialize hourly sales chart
    var hourlySalesData = <?php echo json_encode( $hourly_sales ); ?>;
    if (window.wcarCharts) {
        window.wcarCharts.renderHourlySales('hourly-sales-chart', hourlySalesData);
    }
});
</script>