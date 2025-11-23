<?php
/**
 * Admin Dashboard Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$dashboard = new WCAR_Dashboard();
$date_range = isset( $date_range ) ? $date_range : $dashboard->get_date_range();
$metrics = $dashboard->get_key_metrics( $date_range['start'], $date_range['end'] );
$realtime_stats = $dashboard->get_realtime_stats();
$widget_preferences = $dashboard->get_widget_preferences();

// Get comparison data if enabled
$comparison_data = null;
if ( $comparison_enabled ) {
    $comparison_period = $dashboard->get_comparison_period( $date_range );
    $comparison_metrics = $dashboard->get_key_metrics( $comparison_period['start'], $comparison_period['end'] );
    $comparison_data = $dashboard->calculate_percentage_changes( $metrics, $comparison_metrics );
}
?>

<div class="wrap wcar-dashboard">
    <h1 class="wp-heading-inline">
        <?php echo esc_html__( 'WooCommerce Advanced Reporting', 'wcar' ); ?>
    </h1>

    <!-- Real-time Stats Bar -->
    <div class="wcar-realtime-stats">
        <div class="realtime-stat">
            <span class="stat-label"><?php esc_html_e( "Today's Revenue", 'wcar' ); ?></span>
            <span class="stat-value" data-stat="todays_revenue">
                <?php echo wc_price( $realtime_stats['todays_revenue'] ); ?>
            </span>
        </div>
        <div class="realtime-stat">
            <span class="stat-label"><?php esc_html_e( "Today's Orders", 'wcar' ); ?></span>
            <span class="stat-value" data-stat="todays_orders">
                <?php echo number_format_i18n( $realtime_stats['todays_orders'] ); ?>
            </span>
        </div>
        <div class="realtime-stat">
            <span class="stat-label"><?php esc_html_e( 'Current Visitors', 'wcar' ); ?></span>
            <span class="stat-value" data-stat="current_visitors">
                <?php echo number_format_i18n( $realtime_stats['current_visitors'] ); ?>
            </span>
        </div>
        <div class="realtime-stat">
            <span class="stat-label"><?php esc_html_e( 'Conversion Rate', 'wcar' ); ?></span>
            <span class="stat-value" data-stat="conversion_rate">
                <?php echo number_format_i18n( $realtime_stats['conversion_rate'], 2 ); ?>%
            </span>
        </div>
    </div>

    <!-- Dashboard Controls -->
    <div class="wcar-dashboard-controls">
        <div class="controls-left">
            <!-- Date Range Selector -->
            <div class="date-range-selector">
                <button class="button date-range-toggle">
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <span class="range-label"><?php echo esc_html( $date_range['label'] ); ?></span>
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
                <div class="date-range-dropdown" style="display: none;">
                    <a href="#" data-range="today"><?php esc_html_e( 'Today', 'wcar' ); ?></a>
                    <a href="#" data-range="yesterday"><?php esc_html_e( 'Yesterday', 'wcar' ); ?></a>
                    <a href="#" data-range="7d" class="active"><?php esc_html_e( 'Last 7 Days', 'wcar' ); ?></a>
                    <a href="#" data-range="30d"><?php esc_html_e( 'Last 30 Days', 'wcar' ); ?></a>
                    <a href="#" data-range="this_month"><?php esc_html_e( 'This Month', 'wcar' ); ?></a>
                    <a href="#" data-range="last_month"><?php esc_html_e( 'Last Month', 'wcar' ); ?></a>
                    <div class="custom-range-section">
                        <label><?php esc_html_e( 'Custom Range', 'wcar' ); ?></label>
                        <div class="custom-range-inputs">
                            <input type="text" id="custom-start-date" class="date-picker" placeholder="<?php esc_attr_e( 'Start Date', 'wcar' ); ?>">
                            <span><?php esc_html_e( 'to', 'wcar' ); ?></span>
                            <input type="text" id="custom-end-date" class="date-picker" placeholder="<?php esc_attr_e( 'End Date', 'wcar' ); ?>">
                            <button class="button button-primary apply-custom-range"><?php esc_html_e( 'Apply', 'wcar' ); ?></button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Comparison Toggle -->
            <label class="comparison-toggle">
                <input type="checkbox" id="comparison-mode" <?php checked( $comparison_enabled ); ?>>
                <span><?php esc_html_e( 'Compare to Previous Period', 'wcar' ); ?></span>
            </label>
        </div>

        <div class="controls-right">
            <!-- Refresh Button -->
            <button class="button refresh-dashboard">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e( 'Refresh', 'wcar' ); ?>
            </button>

            <!-- Export Menu -->
            <div class="export-menu">
                <button class="button export-toggle">
                    <span class="dashicons dashicons-download"></span>
                    <?php esc_html_e( 'Export', 'wcar' ); ?>
                </button>
                <div class="export-dropdown" style="display: none;">
                    <a href="#" data-export="pdf"><?php esc_html_e( 'Export as PDF', 'wcar' ); ?></a>
                    <a href="#" data-export="csv"><?php esc_html_e( 'Export as CSV', 'wcar' ); ?></a>
                    <a href="#" data-export="excel"><?php esc_html_e( 'Export as Excel', 'wcar' ); ?></a>
                </div>
            </div>

            <!-- Settings Button -->
            <button class="button widget-settings">
                <span class="dashicons dashicons-admin-generic"></span>
            </button>
        </div>
    </div>

    <!-- Key Metrics Cards -->
    <div class="wcar-metrics-grid">
        <div class="metric-card">
            <div class="metric-header">
                <h3><?php esc_html_e( 'Total Sales', 'wcar' ); ?></h3>
                <?php if ( $comparison_data ) : ?>
                    <?php $change = $comparison_data['total_sales']; ?>
                    <span class="metric-change <?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                        <span class="dashicons dashicons-arrow-<?php echo $change >= 0 ? 'up' : 'down'; ?>-alt"></span>
                        <?php echo number_format_i18n( abs( $change ), 1 ); ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric-value">
                <?php echo wc_price( $metrics['total_sales'] ); ?>
            </div>
            <?php if ( $comparison_data ) : ?>
                <div class="metric-comparison">
                    <?php
                    printf(
                        esc_html__( 'Previous: %s', 'wcar' ),
                        wc_price( $comparison_metrics['total_sales'] )
                    );
                    ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="metric-card">
            <div class="metric-header">
                <h3><?php esc_html_e( 'Total Orders', 'wcar' ); ?></h3>
                <?php if ( $comparison_data ) : ?>
                    <?php $change = $comparison_data['total_orders']; ?>
                    <span class="metric-change <?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                        <span class="dashicons dashicons-arrow-<?php echo $change >= 0 ? 'up' : 'down'; ?>-alt"></span>
                        <?php echo number_format_i18n( abs( $change ), 1 ); ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric-value">
                <?php echo number_format_i18n( $metrics['total_orders'] ); ?>
            </div>
            <?php if ( $comparison_data ) : ?>
                <div class="metric-comparison">
                    <?php
                    printf(
                        esc_html__( 'Previous: %s', 'wcar' ),
                        number_format_i18n( $comparison_metrics['total_orders'] )
                    );
                    ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="metric-card">
            <div class="metric-header">
                <h3><?php esc_html_e( 'Average Order Value', 'wcar' ); ?></h3>
                <?php if ( $comparison_data ) : ?>
                    <?php $change = $comparison_data['avg_order_value']; ?>
                    <span class="metric-change <?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                        <span class="dashicons dashicons-arrow-<?php echo $change >= 0 ? 'up' : 'down'; ?>-alt"></span>
                        <?php echo number_format_i18n( abs( $change ), 1 ); ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric-value">
                <?php echo wc_price( $metrics['avg_order_value'] ); ?>
            </div>
            <?php if ( $comparison_data ) : ?>
                <div class="metric-comparison">
                    <?php
                    printf(
                        esc_html__( 'Previous: %s', 'wcar' ),
                        wc_price( $comparison_metrics['avg_order_value'] )
                    );
                    ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="metric-card">
            <div class="metric-header">
                <h3><?php esc_html_e( 'New Customers', 'wcar' ); ?></h3>
                <?php if ( $comparison_data ) : ?>
                    <?php $change = $comparison_data['new_customers']; ?>
                    <span class="metric-change <?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                        <span class="dashicons dashicons-arrow-<?php echo $change >= 0 ? 'up' : 'down'; ?>-alt"></span>
                        <?php echo number_format_i18n( abs( $change ), 1 ); ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric-value">
                <?php echo number_format_i18n( $metrics['new_customers'] ); ?>
            </div>
            <?php if ( $comparison_data ) : ?>
                <div class="metric-comparison">
                    <?php
                    printf(
                        esc_html__( 'Previous: %s', 'wcar' ),
                        number_format_i18n( $comparison_metrics['new_customers'] )
                    );
                    ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Dashboard Widgets -->
    <div class="wcar-widgets-container" id="wcar-widgets">
        <?php
        // Render widgets based on user preferences
        foreach ( $widget_preferences['layout'] as $widget_id ) {
            if ( ! in_array( $widget_id, $widget_preferences['hidden'] ) ) {
                $is_collapsed = in_array( $widget_id, $widget_preferences['collapsed'] );
                ?>
                <div class="wcar-widget" data-widget-id="<?php echo esc_attr( $widget_id ); ?>">
                    <div class="widget-header">
                        <h2><?php echo esc_html( $dashboard->get_widget_title( $widget_id ) ); ?></h2>
                        <div class="widget-actions">
                            <button class="widget-collapse" data-widget="<?php echo esc_attr( $widget_id ); ?>">
                                <span class="dashicons dashicons-arrow-<?php echo $is_collapsed ? 'down' : 'up'; ?>-alt2"></span>
                            </button>
                            <button class="widget-refresh" data-widget="<?php echo esc_attr( $widget_id ); ?>">
                                <span class="dashicons dashicons-update"></span>
                            </button>
                            <button class="widget-remove" data-widget="<?php echo esc_attr( $widget_id ); ?>">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>
                        </div>
                    </div>
                    <div class="widget-content <?php echo $is_collapsed ? 'collapsed' : ''; ?>">
                        <div class="widget-loading" style="display: none;">
                            <span class="spinner is-active"></span>
                        </div>
                        <div class="widget-body">
                            <?php $dashboard->render_widget( $widget_id, $date_range ); ?>
                        </div>
                    </div>
                </div>
                <?php
            }
        }
        ?>
    </div>

    <!-- Add Widget Button -->
    <div class="wcar-add-widget">
        <button class="button button-primary add-widget-btn">
            <span class="dashicons dashicons-plus"></span>
            <?php esc_html_e( 'Add Widget', 'wcar' ); ?>
        </button>
    </div>
</div>

<script type="text/javascript">
    var wcar_dashboard_vars = {
        ajax_url: '<?php echo admin_url( 'admin-ajax.php' ); ?>',
        nonce: '<?php echo wp_create_nonce( 'wcar_dashboard_nonce' ); ?>',
        date_range: <?php echo json_encode( $date_range ); ?>,
        currency_symbol: '<?php echo get_woocommerce_currency_symbol(); ?>',
        decimal_separator: '<?php echo wc_get_price_decimal_separator(); ?>',
        thousand_separator: '<?php echo wc_get_price_thousand_separator(); ?>',
        decimals: <?php echo wc_get_price_decimals(); ?>,
        price_format: '<?php echo get_woocommerce_price_format(); ?>'
    };
</script>