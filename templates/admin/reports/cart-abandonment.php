<?php
/**
 * Cart Abandonment Report Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get abandonment data
$conversion_reports = new WCAR_Conversion_Reports();
$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-d', strtotime( '-30 days' ) ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

$cart_abandonment = $conversion_reports->get_cart_abandonment_rate( $date_range );
$checkout_abandonment = $conversion_reports->get_checkout_abandonment( $date_range );
$abandoned_details = $conversion_reports->get_abandoned_cart_details( $date_range );
$session_metrics = $conversion_reports->get_session_metrics( $date_range );

?>
<div class="wcar-cart-abandonment-report">
    <div class="wcar-report-header">
        <h2><?php esc_html_e( 'Cart Abandonment Analysis', 'wc-advanced-reporting' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Monitor cart and checkout abandonment patterns to identify recovery opportunities', 'wc-advanced-reporting' ); ?>
        </p>
    </div>

    <!-- Date Range Selector -->
    <div class="wcar-date-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wc-advanced-reporting" />
            <input type="hidden" name="tab" value="cart-abandonment" />

            <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />

            <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />

            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Update Report', 'wc-advanced-reporting' ); ?>
            </button>
        </form>
    </div>

    <!-- Key Metrics Dashboard -->
    <div class="wcar-metrics-grid">
        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Cart Abandonment Rate', 'wc-advanced-reporting' ); ?></h3>
            <div class="wcar-metric-value">
                <?php echo esc_html( $cart_abandonment['abandonment_rate'] ); ?>%
            </div>
            <div class="wcar-metric-detail">
                <?php echo esc_html( sprintf(
                    __( '%s abandoned out of %s carts', 'wc-advanced-reporting' ),
                    number_format( $cart_abandonment['abandoned_carts'] ),
                    number_format( $cart_abandonment['total_carts'] )
                ) ); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Checkout Abandonment Rate', 'wc-advanced-reporting' ); ?></h3>
            <div class="wcar-metric-value">
                <?php echo esc_html( $checkout_abandonment['abandonment_rate'] ); ?>%
            </div>
            <div class="wcar-metric-detail">
                <?php echo esc_html( sprintf(
                    __( '%s abandoned at checkout', 'wc-advanced-reporting' ),
                    number_format( $checkout_abandonment['abandoned_checkouts'] )
                ) ); ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Recovered Carts', 'wc-advanced-reporting' ); ?></h3>
            <div class="wcar-metric-value">
                <?php echo esc_html( number_format( $cart_abandonment['recovered_carts'] ) ); ?>
            </div>
            <div class="wcar-metric-detail">
                <?php
                $recovery_rate = $cart_abandonment['total_carts'] > 0 ?
                    round( ( $cart_abandonment['recovered_carts'] / $cart_abandonment['total_carts'] ) * 100, 2 ) : 0;
                echo esc_html( sprintf( __( '%s%% recovery rate', 'wc-advanced-reporting' ), $recovery_rate ) );
                ?>
            </div>
        </div>

        <div class="wcar-metric-card">
            <h3><?php esc_html_e( 'Average Session Duration', 'wc-advanced-reporting' ); ?></h3>
            <div class="wcar-metric-value">
                <?php echo esc_html( $session_metrics['avg_session_duration'] ); ?>
                <span class="wcar-metric-unit"><?php esc_html_e( 'minutes', 'wc-advanced-reporting' ); ?></span>
            </div>
            <div class="wcar-metric-detail">
                <?php echo esc_html( sprintf(
                    __( 'Bounce rate: %s%%', 'wc-advanced-reporting' ),
                    $session_metrics['bounce_rate']
                ) ); ?>
            </div>
        </div>
    </div>

    <!-- Abandoned Cart Value Analysis -->
    <div class="wcar-abandoned-value-section">
        <h3><?php esc_html_e( 'Abandoned Cart Value Analysis', 'wc-advanced-reporting' ); ?></h3>

        <?php
        $total_abandoned_value = 0;
        $abandoned_by_hour = array_fill( 0, 24, 0 );

        foreach ( $abandoned_details as $cart ) {
            $total_abandoned_value += $cart['cart_value'];
            $hour = date( 'G', strtotime( $cart['abandonment_time'] ) );
            $abandoned_by_hour[$hour]++;
        }
        ?>

        <div class="wcar-value-stats">
            <div class="wcar-stat-box">
                <h4><?php esc_html_e( 'Total Abandoned Value', 'wc-advanced-reporting' ); ?></h4>
                <div class="wcar-stat-value">
                    <?php echo wc_price( $total_abandoned_value ); ?>
                </div>
            </div>

            <div class="wcar-stat-box">
                <h4><?php esc_html_e( 'Average Cart Value', 'wc-advanced-reporting' ); ?></h4>
                <div class="wcar-stat-value">
                    <?php
                    $avg_value = count( $abandoned_details ) > 0 ?
                        $total_abandoned_value / count( $abandoned_details ) : 0;
                    echo wc_price( $avg_value );
                    ?>
                </div>
            </div>

            <div class="wcar-stat-box">
                <h4><?php esc_html_e( 'Potential Recovery Value', 'wc-advanced-reporting' ); ?></h4>
                <div class="wcar-stat-value">
                    <?php
                    // Assume 10-20% recovery rate
                    $potential_recovery = $total_abandoned_value * 0.15;
                    echo wc_price( $potential_recovery );
                    ?>
                </div>
                <small><?php esc_html_e( '(Based on 15% recovery rate)', 'wc-advanced-reporting' ); ?></small>
            </div>
        </div>
    </div>

    <!-- Abandonment Patterns -->
    <div class="wcar-abandonment-patterns">
        <h3><?php esc_html_e( 'Abandonment Time Patterns', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-time-chart">
            <canvas id="abandonmentTimeChart"></canvas>
        </div>

        <script>
        jQuery(document).ready(function($) {
            var ctx = document.getElementById('abandonmentTimeChart').getContext('2d');
            var chart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: [
                        <?php for ( $i = 0; $i < 24; $i++ ) {
                            echo "'" . sprintf( '%02d:00', $i ) . "',";
                        } ?>
                    ],
                    datasets: [{
                        label: '<?php esc_html_e( 'Abandoned Carts', 'wc-advanced-reporting' ); ?>',
                        data: [<?php echo implode( ',', $abandoned_by_hour ); ?>],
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
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        });
        </script>
    </div>

    <!-- Recent Abandoned Carts -->
    <div class="wcar-recent-abandoned">
        <h3><?php esc_html_e( 'Recent Abandoned Carts', 'wc-advanced-reporting' ); ?></h3>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Time', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Customer', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Cart Value', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Items', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Session ID', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Action', 'wc-advanced-reporting' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( ! empty( $abandoned_details ) ) :
                    $display_count = 0;
                    foreach ( $abandoned_details as $cart ) :
                        if ( $display_count >= 20 ) break; // Limit to 20 most recent
                        $display_count++;
                ?>
                    <tr>
                        <td>
                            <?php echo esc_html( human_time_diff( strtotime( $cart['abandonment_time'] ), current_time( 'timestamp' ) ) ); ?>
                            <?php esc_html_e( 'ago', 'wc-advanced-reporting' ); ?>
                        </td>
                        <td>
                            <?php if ( ! empty( $cart['user_info']['email'] ) ) : ?>
                                <a href="mailto:<?php echo esc_attr( $cart['user_info']['email'] ); ?>">
                                    <?php echo esc_html( $cart['user_info']['name'] ); ?>
                                </a>
                                <br>
                                <small><?php echo esc_html( $cart['user_info']['email'] ); ?></small>
                            <?php else : ?>
                                <em><?php esc_html_e( 'Guest User', 'wc-advanced-reporting' ); ?></em>
                            <?php endif; ?>
                        </td>
                        <td><strong><?php echo wc_price( $cart['cart_value'] ); ?></strong></td>
                        <td><?php echo esc_html( $cart['items_count'] ); ?> <?php esc_html_e( 'items', 'wc-advanced-reporting' ); ?></td>
                        <td><code><?php echo esc_html( substr( $cart['session_id'], 0, 12 ) . '...' ); ?></code></td>
                        <td>
                            <?php if ( ! empty( $cart['user_info']['email'] ) ) : ?>
                                <button class="button button-small send-recovery-email"
                                        data-email="<?php echo esc_attr( $cart['user_info']['email'] ); ?>"
                                        data-cart-value="<?php echo esc_attr( $cart['cart_value'] ); ?>">
                                    <?php esc_html_e( 'Send Recovery Email', 'wc-advanced-reporting' ); ?>
                                </button>
                            <?php else : ?>
                                <span class="dashicons dashicons-minus"></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="6">
                            <?php esc_html_e( 'No abandoned carts found in the selected period.', 'wc-advanced-reporting' ); ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Recovery Strategies -->
    <div class="wcar-recovery-strategies">
        <h3><?php esc_html_e( 'Recovery Strategies & Recommendations', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-strategy-grid">
            <div class="wcar-strategy-card">
                <h4><?php esc_html_e( 'Email Recovery Campaigns', 'wc-advanced-reporting' ); ?></h4>
                <p><?php esc_html_e( 'Set up automated emails to remind customers about their abandoned carts.', 'wc-advanced-reporting' ); ?></p>
                <ul>
                    <li><?php esc_html_e( 'Send first reminder after 1 hour', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Follow up after 24 hours with a discount', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Final reminder after 72 hours', 'wc-advanced-reporting' ); ?></li>
                </ul>
            </div>

            <div class="wcar-strategy-card">
                <h4><?php esc_html_e( 'Checkout Optimization', 'wc-advanced-reporting' ); ?></h4>
                <p><?php esc_html_e( 'Reduce friction in the checkout process to minimize abandonment.', 'wc-advanced-reporting' ); ?></p>
                <ul>
                    <li><?php esc_html_e( 'Enable guest checkout', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Display security badges', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Offer multiple payment options', 'wc-advanced-reporting' ); ?></li>
                </ul>
            </div>

            <div class="wcar-strategy-card">
                <h4><?php esc_html_e( 'Exit-Intent Popups', 'wc-advanced-reporting' ); ?></h4>
                <p><?php esc_html_e( 'Capture customers before they leave with targeted offers.', 'wc-advanced-reporting' ); ?></p>
                <ul>
                    <li><?php esc_html_e( 'Offer limited-time discount', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Provide free shipping incentive', 'wc-advanced-reporting' ); ?></li>
                    <li><?php esc_html_e( 'Collect email for follow-up', 'wc-advanced-reporting' ); ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-cart-abandonment-report {
    padding: 20px;
    background: #fff;
}

.wcar-date-filter {
    margin-bottom: 30px;
    padding: 15px;
    background: #f5f5f5;
    border-radius: 5px;
}

.wcar-date-filter form {
    display: flex;
    gap: 15px;
    align-items: center;
}

.wcar-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-metric-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
}

.wcar-metric-card h3 {
    margin-top: 0;
    color: #666;
    font-size: 14px;
    font-weight: normal;
}

.wcar-metric-value {
    font-size: 36px;
    font-weight: bold;
    color: #333;
    margin: 10px 0;
}

.wcar-metric-unit {
    font-size: 16px;
    font-weight: normal;
    color: #666;
}

.wcar-metric-detail {
    font-size: 14px;
    color: #666;
}

.wcar-abandoned-value-section {
    margin: 30px 0;
    padding: 20px;
    background: #fafafa;
    border-radius: 8px;
}

.wcar-value-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-stat-box {
    background: #fff;
    padding: 15px;
    border-radius: 5px;
    text-align: center;
}

.wcar-stat-box h4 {
    margin: 0 0 10px 0;
    color: #666;
    font-size: 14px;
}

.wcar-stat-value {
    font-size: 24px;
    font-weight: bold;
    color: #333;
}

.wcar-abandonment-patterns {
    margin: 30px 0;
}

.wcar-time-chart {
    height: 300px;
    margin-top: 20px;
}

.wcar-recent-abandoned {
    margin: 30px 0;
}

.wcar-recovery-strategies {
    margin-top: 30px;
    padding: 20px;
    background: #f0f8ff;
    border-radius: 8px;
}

.wcar-strategy-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-strategy-card {
    background: #fff;
    padding: 20px;
    border-radius: 5px;
    border: 1px solid #ddd;
}

.wcar-strategy-card h4 {
    margin-top: 0;
    color: #0073aa;
}

.wcar-strategy-card ul {
    margin: 10px 0 0 20px;
}

.send-recovery-email {
    cursor: pointer;
}
</style>

<script>
jQuery(document).ready(function($) {
    $('.send-recovery-email').on('click', function() {
        var email = $(this).data('email');
        var cartValue = $(this).data('cart-value');

        if (confirm('Send recovery email to ' + email + '?')) {
            // Here you would implement the actual email sending logic
            alert('Recovery email functionality would be implemented here.');
        }
    });
});
</script>