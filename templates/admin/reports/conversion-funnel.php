<?php
/**
 * Conversion Funnel Report Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get funnel data
$conversion_reports = new WCAR_Conversion_Reports();
$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-d', strtotime( '-30 days' ) ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

$funnel_data = $conversion_reports->get_conversion_funnel( $date_range );

// Get previous period data for comparison
$prev_date_range = array(
    'start' => date( 'Y-m-d', strtotime( $date_range['start'] . ' -30 days' ) ),
    'end' => date( 'Y-m-d', strtotime( $date_range['end'] . ' -30 days' ) )
);
$prev_funnel_data = $conversion_reports->get_conversion_funnel( $prev_date_range );

?>
<div class="wcar-conversion-funnel-report">
    <div class="wcar-report-header">
        <h2><?php esc_html_e( 'Conversion Funnel Analysis', 'wc-advanced-reporting' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Track customer journey from product view to purchase completion', 'wc-advanced-reporting' ); ?>
        </p>
    </div>

    <!-- Date Range Selector -->
    <div class="wcar-date-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wc-advanced-reporting" />
            <input type="hidden" name="tab" value="conversion-funnel" />

            <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />

            <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />

            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Update Report', 'wc-advanced-reporting' ); ?>
            </button>
        </form>
    </div>

    <!-- Overall Conversion Rate -->
    <div class="wcar-metric-card">
        <h3><?php esc_html_e( 'Overall Conversion Rate', 'wc-advanced-reporting' ); ?></h3>
        <div class="wcar-metric-value">
            <?php echo esc_html( $funnel_data['overall_conversion'] ); ?>%
            <?php
            $prev_conversion = $prev_funnel_data['overall_conversion'];
            $change = $funnel_data['overall_conversion'] - $prev_conversion;
            $change_class = $change >= 0 ? 'positive' : 'negative';
            ?>
            <span class="wcar-metric-change <?php echo esc_attr( $change_class ); ?>">
                <?php echo $change >= 0 ? '+' : ''; ?><?php echo esc_html( round( $change, 2 ) ); ?>%
            </span>
        </div>
    </div>

    <!-- Visual Funnel -->
    <div class="wcar-funnel-visualization">
        <h3><?php esc_html_e( 'Conversion Funnel', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-funnel-container">
            <?php
            $stages = array( 'product_views', 'add_to_cart', 'checkout_started', 'purchase_completed' );
            $max_width = 100;
            $width_step = 20;

            foreach ( $stages as $index => $stage ) :
                $stage_data = $funnel_data[$stage];
                $width = $max_width - ( $index * $width_step );

                // Calculate drop-off rate
                if ( $index > 0 ) {
                    $prev_stage = $stages[$index - 1];
                    $prev_count = $funnel_data[$prev_stage]['count'];
                    $drop_off = $prev_count > 0 ?
                        round( ( ( $prev_count - $stage_data['count'] ) / $prev_count ) * 100, 2 ) : 0;
                }
            ?>
                <div class="wcar-funnel-stage" style="width: <?php echo esc_attr( $width ); ?>%;">
                    <div class="wcar-stage-info">
                        <h4><?php echo esc_html( $stage_data['label'] ); ?></h4>
                        <div class="wcar-stage-count">
                            <?php echo esc_html( number_format( $stage_data['count'] ) ); ?>
                        </div>
                        <?php if ( isset( $stage_data['conversion_rate'] ) ) : ?>
                            <div class="wcar-stage-rate">
                                <?php echo esc_html( $stage_data['conversion_rate'] ); ?>%
                                <?php esc_html_e( 'conversion', 'wc-advanced-reporting' ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ( $index > 0 && isset( $drop_off ) ) : ?>
                    <div class="wcar-funnel-dropoff">
                        <span class="dropoff-arrow">↓</span>
                        <span class="dropoff-rate">
                            <?php echo esc_html( $drop_off ); ?>%
                            <?php esc_html_e( 'drop-off', 'wc-advanced-reporting' ); ?>
                        </span>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Detailed Metrics Table -->
    <div class="wcar-funnel-details">
        <h3><?php esc_html_e( 'Funnel Stage Details', 'wc-advanced-reporting' ); ?></h3>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Stage', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Current Period', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Previous Period', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Change', 'wc-advanced-reporting' ); ?></th>
                    <th><?php esc_html_e( 'Conversion Rate', 'wc-advanced-reporting' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $stages as $stage ) :
                    $current = $funnel_data[$stage];
                    $previous = $prev_funnel_data[$stage];
                    $change = $current['count'] - $previous['count'];
                    $change_percent = $previous['count'] > 0 ?
                        round( ( $change / $previous['count'] ) * 100, 2 ) : 0;
                ?>
                    <tr>
                        <td><strong><?php echo esc_html( $current['label'] ); ?></strong></td>
                        <td><?php echo esc_html( number_format( $current['count'] ) ); ?></td>
                        <td><?php echo esc_html( number_format( $previous['count'] ) ); ?></td>
                        <td class="<?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                            <?php echo $change >= 0 ? '+' : ''; ?><?php echo esc_html( number_format( $change ) ); ?>
                            (<?php echo $change_percent >= 0 ? '+' : ''; ?><?php echo esc_html( $change_percent ); ?>%)
                        </td>
                        <td>
                            <?php if ( isset( $current['conversion_rate'] ) ) : ?>
                                <?php echo esc_html( $current['conversion_rate'] ); ?>%
                            <?php else : ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Recommendations -->
    <div class="wcar-recommendations">
        <h3><?php esc_html_e( 'Optimization Recommendations', 'wc-advanced-reporting' ); ?></h3>

        <?php
        // Generate recommendations based on funnel data
        $recommendations = array();

        // Check product view to cart conversion
        if ( isset( $funnel_data['add_to_cart']['conversion_rate'] ) &&
             $funnel_data['add_to_cart']['conversion_rate'] < 10 ) {
            $recommendations[] = array(
                'type' => 'warning',
                'message' => __( 'Low product view to cart conversion rate. Consider improving product descriptions, images, or pricing visibility.', 'wc-advanced-reporting' )
            );
        }

        // Check cart to checkout conversion
        if ( isset( $funnel_data['checkout_started']['conversion_rate'] ) &&
             $funnel_data['checkout_started']['conversion_rate'] < 50 ) {
            $recommendations[] = array(
                'type' => 'warning',
                'message' => __( 'Many users abandon their carts before checkout. Consider simplifying the cart process or adding trust signals.', 'wc-advanced-reporting' )
            );
        }

        // Check checkout completion rate
        if ( isset( $funnel_data['purchase_completed']['conversion_rate'] ) &&
             $funnel_data['purchase_completed']['conversion_rate'] < 60 ) {
            $recommendations[] = array(
                'type' => 'warning',
                'message' => __( 'High checkout abandonment rate. Review your checkout process, shipping costs, and payment options.', 'wc-advanced-reporting' )
            );
        }

        if ( empty( $recommendations ) ) {
            $recommendations[] = array(
                'type' => 'success',
                'message' => __( 'Your conversion funnel is performing well! Continue monitoring for optimization opportunities.', 'wc-advanced-reporting' )
            );
        }

        foreach ( $recommendations as $rec ) :
        ?>
            <div class="notice notice-<?php echo esc_attr( $rec['type'] ); ?> inline">
                <p><?php echo esc_html( $rec['message'] ); ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<style>
.wcar-conversion-funnel-report {
    padding: 20px;
    background: #fff;
}

.wcar-report-header {
    margin-bottom: 30px;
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

.wcar-metric-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 30px;
}

.wcar-metric-value {
    font-size: 36px;
    font-weight: bold;
    color: #333;
}

.wcar-metric-change {
    font-size: 14px;
    margin-left: 10px;
}

.wcar-metric-change.positive {
    color: #46b450;
}

.wcar-metric-change.negative {
    color: #dc3232;
}

.wcar-funnel-visualization {
    margin: 30px 0;
    padding: 30px;
    background: #fafafa;
    border-radius: 8px;
}

.wcar-funnel-container {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 20px;
}

.wcar-funnel-stage {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    margin: 10px 0;
    border-radius: 5px;
    text-align: center;
    transition: all 0.3s ease;
}

.wcar-funnel-stage:hover {
    transform: scale(1.02);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.wcar-stage-info h4 {
    margin: 0 0 10px 0;
    color: white;
}

.wcar-stage-count {
    font-size: 24px;
    font-weight: bold;
    margin: 10px 0;
}

.wcar-stage-rate {
    font-size: 14px;
    opacity: 0.9;
}

.wcar-funnel-dropoff {
    text-align: center;
    margin: 5px 0;
    color: #dc3232;
    font-weight: bold;
}

.dropoff-arrow {
    font-size: 20px;
    display: block;
}

.wcar-funnel-details {
    margin-top: 30px;
}

.wcar-funnel-details table td.positive {
    color: #46b450;
}

.wcar-funnel-details table td.negative {
    color: #dc3232;
}

.wcar-recommendations {
    margin-top: 30px;
}

.wcar-recommendations .notice {
    margin: 10px 0;
}
</style>