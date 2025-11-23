<?php
/**
 * Sales Chart Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$charts = new WCAR_Charts();
$sales_data = $charts->get_sales_chart_data( $date_range['start'], $date_range['end'] );
?>

<div class="widget-sales-chart">
    <div class="chart-controls">
        <div class="chart-type-selector">
            <button class="chart-type-btn active" data-type="line">
                <span class="dashicons dashicons-chart-line"></span>
            </button>
            <button class="chart-type-btn" data-type="bar">
                <span class="dashicons dashicons-chart-bar"></span>
            </button>
            <button class="chart-type-btn" data-type="area">
                <span class="dashicons dashicons-chart-area"></span>
            </button>
        </div>

        <div class="chart-actions">
            <button class="button-link fullscreen-chart">
                <span class="dashicons dashicons-fullscreen-on"></span>
            </button>
            <button class="button-link export-chart">
                <span class="dashicons dashicons-download"></span>
            </button>
        </div>
    </div>

    <div class="chart-container">
        <canvas id="sales-main-chart"></canvas>
    </div>

    <div class="chart-legend">
        <div class="legend-item">
            <span class="legend-color" style="background-color: #7C3AED;"></span>
            <span class="legend-label"><?php esc_html_e( 'Sales', 'wcar' ); ?></span>
            <span class="legend-value"><?php echo wc_price( array_sum( $sales_data['datasets'][0]['data'] ) ); ?></span>
        </div>
        <div class="legend-item">
            <span class="legend-color" style="background-color: #10B981;"></span>
            <span class="legend-label"><?php esc_html_e( 'Orders', 'wcar' ); ?></span>
            <span class="legend-value"><?php echo number_format_i18n( array_sum( $sales_data['datasets'][1]['data'] ) ); ?></span>
        </div>
    </div>

    <div class="chart-insights">
        <h4><?php esc_html_e( 'Insights', 'wcar' ); ?></h4>
        <ul>
            <?php
            $max_sales = max( $sales_data['datasets'][0]['data'] );
            $max_sales_index = array_search( $max_sales, $sales_data['datasets'][0]['data'] );
            $min_sales = min( array_filter( $sales_data['datasets'][0]['data'] ) );
            $min_sales_index = array_search( $min_sales, $sales_data['datasets'][0]['data'] );
            ?>
            <li>
                <?php
                printf(
                    esc_html__( 'Peak sales day: %s with %s', 'wcar' ),
                    $sales_data['labels'][$max_sales_index],
                    wc_price( $max_sales )
                );
                ?>
            </li>
            <li>
                <?php
                printf(
                    esc_html__( 'Lowest sales day: %s with %s', 'wcar' ),
                    $sales_data['labels'][$min_sales_index],
                    wc_price( $min_sales )
                );
                ?>
            </li>
            <li>
                <?php
                $avg_sales = array_sum( $sales_data['datasets'][0]['data'] ) / count( $sales_data['datasets'][0]['data'] );
                printf(
                    esc_html__( 'Average daily sales: %s', 'wcar' ),
                    wc_price( $avg_sales )
                );
                ?>
            </li>
        </ul>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    var salesChartData = <?php echo json_encode( $sales_data ); ?>;
    if (window.wcarCharts) {
        window.wcarCharts.renderSalesChart('sales-main-chart', salesChartData, 'line');
    }
});
</script>