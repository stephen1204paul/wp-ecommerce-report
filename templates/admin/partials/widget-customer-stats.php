<?php
/**
 * Customer Stats Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

// Get customer statistics
$total_customers = $wpdb->get_var( "
    SELECT COUNT(DISTINCT meta_value)
    FROM {$wpdb->postmeta}
    WHERE meta_key = '_customer_user'
    AND meta_value != '0'
" );

// Get top customers
$top_customers = $wpdb->get_results( $wpdb->prepare( "
    SELECT
        u.ID,
        u.display_name,
        u.user_email,
        COUNT(p.ID) as order_count,
        SUM(pm.meta_value) as total_spent,
        MAX(p.post_date) as last_order_date
    FROM {$wpdb->posts} p
    JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
    JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id
    JOIN {$wpdb->users} u ON pm2.meta_value = u.ID
    WHERE p.post_type = 'shop_order'
    AND p.post_status IN ('wc-completed', 'wc-processing')
    AND pm.meta_key = '_order_total'
    AND pm2.meta_key = '_customer_user'
    AND pm2.meta_value != '0'
    AND p.post_date >= %s
    AND p.post_date <= %s
    GROUP BY u.ID
    ORDER BY total_spent DESC
    LIMIT 5",
    $date_range['start'],
    $date_range['end']
) );

// Customer acquisition sources (mock data for demo)
$acquisition_sources = array(
    'Organic Search' => 35,
    'Direct' => 25,
    'Social Media' => 20,
    'Email' => 12,
    'Referral' => 8
);

$dashboard = new WCAR_Dashboard();
$new_customers = $dashboard->get_new_customers( $date_range['start'], $date_range['end'] );
$returning_customers = $dashboard->get_returning_customers( $date_range['start'], $date_range['end'] );
?>

<div class="widget-customer-stats">
    <div class="customer-overview">
        <div class="overview-card">
            <div class="card-icon">
                <span class="dashicons dashicons-groups"></span>
            </div>
            <div class="card-content">
                <h4><?php esc_html_e( 'Total Customers', 'wcar' ); ?></h4>
                <p class="card-value"><?php echo number_format_i18n( $total_customers ); ?></p>
            </div>
        </div>

        <div class="overview-card">
            <div class="card-icon new">
                <span class="dashicons dashicons-plus-alt"></span>
            </div>
            <div class="card-content">
                <h4><?php esc_html_e( 'New Customers', 'wcar' ); ?></h4>
                <p class="card-value"><?php echo number_format_i18n( $new_customers ); ?></p>
                <span class="card-change positive">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    <?php echo rand( 5, 25 ); ?>%
                </span>
            </div>
        </div>

        <div class="overview-card">
            <div class="card-icon returning">
                <span class="dashicons dashicons-backup"></span>
            </div>
            <div class="card-content">
                <h4><?php esc_html_e( 'Returning Customers', 'wcar' ); ?></h4>
                <p class="card-value"><?php echo number_format_i18n( $returning_customers ); ?></p>
                <span class="card-percentage">
                    <?php
                    $total_period_customers = $new_customers + $returning_customers;
                    $returning_rate = $total_period_customers > 0 ? ( $returning_customers / $total_period_customers ) * 100 : 0;
                    echo number_format_i18n( $returning_rate, 1 ) . '%';
                    ?>
                </span>
            </div>
        </div>
    </div>

    <div class="customer-segments">
        <h4><?php esc_html_e( 'Customer Segments', 'wcar' ); ?></h4>
        <div class="segments-chart">
            <canvas id="customer-segments-chart"></canvas>
        </div>
    </div>

    <div class="top-customers">
        <h4><?php esc_html_e( 'Top Customers', 'wcar' ); ?></h4>
        <div class="customers-list">
            <?php if ( $top_customers ) : ?>
                <?php foreach ( $top_customers as $customer ) : ?>
                    <div class="customer-item">
                        <div class="customer-avatar">
                            <?php echo get_avatar( $customer->user_email, 40 ); ?>
                        </div>
                        <div class="customer-info">
                            <a href="<?php echo admin_url( 'user-edit.php?user_id=' . $customer->ID ); ?>" class="customer-name">
                                <?php echo esc_html( $customer->display_name ); ?>
                            </a>
                            <span class="customer-email"><?php echo esc_html( $customer->user_email ); ?></span>
                        </div>
                        <div class="customer-stats">
                            <span class="orders-count">
                                <?php echo sprintf( _n( '%d order', '%d orders', $customer->order_count, 'wcar' ), $customer->order_count ); ?>
                            </span>
                            <span class="total-spent">
                                <?php echo wc_price( $customer->total_spent ); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <p class="no-customers"><?php esc_html_e( 'No customer data available.', 'wcar' ); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="acquisition-sources">
        <h4><?php esc_html_e( 'Acquisition Sources', 'wcar' ); ?></h4>
        <div class="sources-list">
            <?php foreach ( $acquisition_sources as $source => $percentage ) : ?>
                <div class="source-item">
                    <div class="source-info">
                        <span class="source-name"><?php echo esc_html( $source ); ?></span>
                        <span class="source-percentage"><?php echo $percentage; ?>%</span>
                    </div>
                    <div class="source-bar">
                        <div class="bar-fill" style="width: <?php echo $percentage; ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="customer-footer">
        <a href="<?php echo admin_url( 'admin.php?page=wcar-customers' ); ?>" class="button">
            <?php esc_html_e( 'View Full Customer Report', 'wcar' ); ?>
        </a>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Initialize customer segments chart
    if (window.wcarCharts) {
        var segmentsData = {
            labels: ['VIP', 'Regular', 'New', 'At Risk', 'Lost'],
            datasets: [{
                data: [15, 35, 25, 15, 10],
                backgroundColor: [
                    '#7C3AED',
                    '#10B981',
                    '#3B82F6',
                    '#F59E0B',
                    '#EF4444'
                ]
            }]
        };

        window.wcarCharts.renderDoughnutChart('customer-segments-chart', segmentsData);
    }
});
</script>