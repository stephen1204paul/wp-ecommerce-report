<?php
/**
 * Customer Segments Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get RFM analysis instance
$rfm = new WCAR_RFM();
$segments = $rfm->get_all_segments();
$segment_trends = $rfm->get_segment_trends();

// Get selected segment from query parameter
$selected_segment = isset( $_GET['segment'] ) ? sanitize_text_field( $_GET['segment'] ) : '';
$selected_customers = array();
if ( $selected_segment && isset( $segments[ $selected_segment ] ) ) {
    $selected_customers = $segments[ $selected_segment ]['customers'];
}
?>

<div class="wcar-customer-segments wrap">
    <h1><?php esc_html_e( 'Customer Segmentation', 'wc-advanced-reports' ); ?>
        <span class="wcar-tooltip">
            <span class="dashicons dashicons-info"></span>
            <span class="wcar-tooltip-content">
                <?php esc_html_e( 'RFM-based customer segmentation helps you understand customer behavior and target marketing efforts effectively.', 'wc-advanced-reports' ); ?>
            </span>
        </span>
    </h1>

    <div class="wcar-rfm-explanation">
        <h3><?php esc_html_e( 'Understanding RFM Segmentation', 'wc-advanced-reports' ); ?></h3>
        <p><?php esc_html_e( 'RFM analysis segments customers based on three key factors:', 'wc-advanced-reports' ); ?></p>
        <ul>
            <li><strong>R (Recency):</strong> <?php esc_html_e( 'How recently did the customer make a purchase?', 'wc-advanced-reports' ); ?></li>
            <li><strong>F (Frequency):</strong> <?php esc_html_e( 'How often do they purchase?', 'wc-advanced-reports' ); ?></li>
            <li><strong>M (Monetary):</strong> <?php esc_html_e( 'How much do they spend?', 'wc-advanced-reports' ); ?></li>
        </ul>
        <p><?php esc_html_e( 'Each factor is scored from 1-5, creating segments like Champions (555) or At Risk (2XX).', 'wc-advanced-reports' ); ?></p>
    </div>

    <!-- Segment Cards Grid -->
    <div class="wcar-segments-grid">
        <?php foreach ( $segments as $segment_key => $segment ) : ?>
            <div class="wcar-segment-card" style="border-color: <?php echo esc_attr( $segment['color'] ); ?>;">
                <div class="wcar-segment-header" style="background-color: <?php echo esc_attr( $segment['color'] ); ?>;">
                    <h3><?php echo esc_html( $segment['name'] ); ?></h3>
                    <span class="wcar-segment-count"><?php echo number_format( $segment['count'] ); ?> customers</span>
                </div>

                <div class="wcar-segment-body">
                    <p class="wcar-segment-description"><?php echo esc_html( $segment['description'] ); ?></p>

                    <div class="wcar-segment-metrics">
                        <div class="wcar-segment-metric">
                            <span class="metric-label"><?php esc_html_e( 'Total Value:', 'wc-advanced-reports' ); ?></span>
                            <span class="metric-value"><?php echo wc_price( $segment['total_value'] ); ?></span>
                        </div>
                        <div class="wcar-segment-metric">
                            <span class="metric-label"><?php esc_html_e( 'Avg Value:', 'wc-advanced-reports' ); ?></span>
                            <span class="metric-value"><?php echo wc_price( $segment['avg_value'] ); ?></span>
                        </div>
                        <div class="wcar-segment-metric">
                            <span class="metric-label"><?php esc_html_e( '% of Total:', 'wc-advanced-reports' ); ?></span>
                            <span class="metric-value"><?php echo number_format( $segment_trends[ $segment_key ]['percentage'], 1 ); ?>%</span>
                        </div>
                    </div>

                    <div class="wcar-segment-action">
                        <h4><?php esc_html_e( 'Recommended Actions:', 'wc-advanced-reports' ); ?></h4>
                        <p><?php echo esc_html( $segment['action'] ); ?></p>
                    </div>

                    <div class="wcar-segment-buttons">
                        <a href="?page=wcar-customer-segments&segment=<?php echo esc_attr( $segment_key ); ?>"
                           class="button button-primary">
                            <?php esc_html_e( 'View Customers', 'wc-advanced-reports' ); ?>
                        </a>
                        <button class="button wcar-export-segment" data-segment="<?php echo esc_attr( $segment_key ); ?>">
                            <span class="dashicons dashicons-download"></span>
                            <?php esc_html_e( 'Export', 'wc-advanced-reports' ); ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ( $selected_segment && ! empty( $selected_customers ) ) : ?>
        <!-- Selected Segment Customer List -->
        <div class="wcar-segment-customers">
            <h2>
                <?php echo sprintf(
                    __( '%s Segment - Customer List', 'wc-advanced-reports' ),
                    esc_html( $segments[ $selected_segment ]['name'] )
                ); ?>
                <a href="?page=wcar-customer-segments" class="button button-secondary">
                    <?php esc_html_e( 'Back to All Segments', 'wc-advanced-reports' ); ?>
                </a>
            </h2>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Customer', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Email', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'RFM Score', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Last Order', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Orders', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Total Spent', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'wc-advanced-reports' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $selected_customers as $customer ) : ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( $customer['customer_name'] ); ?></strong>
                            </td>
                            <td><?php echo esc_html( $customer['customer_email'] ); ?></td>
                            <td>
                                <span class="wcar-rfm-score">
                                    <?php echo esc_html( $customer['rfm_score'] ); ?>
                                </span>
                                <span class="wcar-rfm-breakdown">
                                    (R:<?php echo $customer['r_score']; ?>
                                     F:<?php echo $customer['f_score']; ?>
                                     M:<?php echo $customer['m_score']; ?>)
                                </span>
                            </td>
                            <td><?php echo date_i18n( get_option( 'date_format' ), strtotime( $customer['last_order_date'] ) ); ?></td>
                            <td><?php echo number_format( $customer['order_count'] ); ?></td>
                            <td><?php echo wc_price( $customer['total_spent'] ); ?></td>
                            <td>
                                <a href="<?php echo admin_url( 'user-edit.php?user_id=' . $customer['customer_id'] ); ?>"
                                   class="button button-small">
                                    <?php esc_html_e( 'View', 'wc-advanced-reports' ); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="wcar-segment-export">
                <button class="button button-primary wcar-export-full-segment"
                        data-segment="<?php echo esc_attr( $selected_segment ); ?>">
                    <span class="dashicons dashicons-download"></span>
                    <?php esc_html_e( 'Export Full Customer List', 'wc-advanced-reports' ); ?>
                </button>

                <button class="button wcar-email-campaign"
                        data-segment="<?php echo esc_attr( $selected_segment ); ?>">
                    <span class="dashicons dashicons-email"></span>
                    <?php esc_html_e( 'Create Email Campaign', 'wc-advanced-reports' ); ?>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Segment Distribution Chart -->
    <div class="wcar-segment-visualization">
        <h2><?php esc_html_e( 'Segment Distribution', 'wc-advanced-reports' ); ?></h2>
        <div class="wcar-chart-container">
            <canvas id="segmentDistributionChart"></canvas>
        </div>
    </div>

    <!-- Action Recommendations -->
    <div class="wcar-recommendations">
        <h2><?php esc_html_e( 'Segment-Based Marketing Strategies', 'wc-advanced-reports' ); ?></h2>

        <div class="wcar-strategy-grid">
            <div class="wcar-strategy-card">
                <h3><?php esc_html_e( 'Champions & Loyal Customers', 'wc-advanced-reports' ); ?></h3>
                <ul>
                    <li><?php esc_html_e( 'Offer early access to new products', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Create VIP programs with exclusive benefits', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Request reviews and testimonials', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Implement referral programs', 'wc-advanced-reports' ); ?></li>
                </ul>
            </div>

            <div class="wcar-strategy-card">
                <h3><?php esc_html_e( 'At Risk & About to Sleep', 'wc-advanced-reports' ); ?></h3>
                <ul>
                    <li><?php esc_html_e( 'Send win-back campaigns with special offers', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Remind them of abandoned carts', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Share product updates and new arrivals', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Offer personalized recommendations', 'wc-advanced-reports' ); ?></li>
                </ul>
            </div>

            <div class="wcar-strategy-card">
                <h3><?php esc_html_e( 'New & Potential Loyalists', 'wc-advanced-reports' ); ?></h3>
                <ul>
                    <li><?php esc_html_e( 'Welcome series with onboarding content', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'First-time buyer discounts', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Educational content about products', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Encourage account creation', 'wc-advanced-reports' ); ?></li>
                </ul>
            </div>

            <div class="wcar-strategy-card">
                <h3><?php esc_html_e( 'Lost & Hibernating', 'wc-advanced-reports' ); ?></h3>
                <ul>
                    <li><?php esc_html_e( 'Survey to understand why they left', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Significant comeback offers', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Highlight improvements and changes', 'wc-advanced-reports' ); ?></li>
                    <li><?php esc_html_e( 'Consider removing from active campaigns', 'wc-advanced-reports' ); ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-customer-segments {
    padding: 20px;
}

.wcar-rfm-explanation {
    background: #f0f8ff;
    padding: 20px;
    border-radius: 4px;
    margin-bottom: 30px;
    border-left: 4px solid #3b82f6;
}

.wcar-rfm-explanation h3 {
    margin-top: 0;
    color: #1e40af;
}

.wcar-segments-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-segment-card {
    background: #fff;
    border: 2px solid #ddd;
    border-radius: 8px;
    overflow: hidden;
    transition: transform 0.2s, box-shadow 0.2s;
}

.wcar-segment-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.wcar-segment-header {
    padding: 15px 20px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.wcar-segment-header h3 {
    margin: 0;
    color: #fff;
    font-size: 18px;
}

.wcar-segment-count {
    background: rgba(255,255,255,0.2);
    padding: 5px 10px;
    border-radius: 15px;
    font-size: 13px;
}

.wcar-segment-body {
    padding: 20px;
}

.wcar-segment-description {
    margin: 0 0 15px 0;
    color: #666;
    font-size: 14px;
    line-height: 1.5;
}

.wcar-segment-metrics {
    display: grid;
    gap: 10px;
    margin-bottom: 15px;
    padding: 15px;
    background: #f9fafb;
    border-radius: 4px;
}

.wcar-segment-metric {
    display: flex;
    justify-content: space-between;
    font-size: 14px;
}

.metric-label {
    color: #666;
}

.metric-value {
    font-weight: bold;
    color: #333;
}

.wcar-segment-action {
    margin-bottom: 15px;
}

.wcar-segment-action h4 {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #333;
}

.wcar-segment-action p {
    margin: 0;
    font-size: 13px;
    color: #666;
    line-height: 1.5;
}

.wcar-segment-buttons {
    display: flex;
    gap: 10px;
}

.wcar-segment-customers {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.wcar-segment-customers h2 {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.wcar-rfm-score {
    font-weight: bold;
    font-size: 16px;
}

.wcar-rfm-breakdown {
    color: #999;
    font-size: 12px;
}

.wcar-segment-export {
    margin-top: 20px;
    display: flex;
    gap: 10px;
}

.wcar-segment-visualization {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.wcar-chart-container {
    height: 400px;
}

.wcar-recommendations {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.wcar-strategy-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-strategy-card {
    background: #f9fafb;
    padding: 20px;
    border-radius: 4px;
    border-left: 3px solid #3b82f6;
}

.wcar-strategy-card h3 {
    margin: 0 0 15px 0;
    font-size: 16px;
    color: #333;
}

.wcar-strategy-card ul {
    margin: 0;
    padding-left: 20px;
}

.wcar-strategy-card li {
    margin-bottom: 8px;
    font-size: 14px;
    color: #666;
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
    width: 300px;
    background-color: #333;
    color: #fff;
    text-align: left;
    border-radius: 4px;
    padding: 10px;
    position: absolute;
    z-index: 1;
    bottom: 125%;
    left: 50%;
    margin-left: -150px;
    opacity: 0;
    transition: opacity 0.3s;
    font-size: 12px;
}

.wcar-tooltip:hover .wcar-tooltip-content {
    visibility: visible;
    opacity: 1;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Export segment
    $('.wcar-export-segment, .wcar-export-full-segment').on('click', function() {
        var segment = $(this).data('segment');
        var url = ajaxurl + '?action=wcar_export_segment&segment=' + segment;
        window.location.href = url;
    });

    // Email campaign
    $('.wcar-email-campaign').on('click', function() {
        var segment = $(this).data('segment');
        alert('Email campaign functionality would integrate with your email marketing platform for segment: ' + segment);
    });

    // Segment distribution chart
    var segmentData = <?php echo json_encode( array_map( function( $s ) {
        return array(
            'name' => $s['name'],
            'value' => $s['count'],
            'color' => $s['color']
        );
    }, $segments ) ); ?>;

    if (document.getElementById('segmentDistributionChart')) {
        var ctx = document.getElementById('segmentDistributionChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: segmentData.map(function(item) { return item.name; }),
                datasets: [{
                    label: 'Number of Customers',
                    data: segmentData.map(function(item) { return item.value; }),
                    backgroundColor: segmentData.map(function(item) { return item.color; })
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    title: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Customers'
                        }
                    }
                }
            }
        });
    }
});
</script>