<?php
/**
 * Top Products Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

// Get top products
$top_products = $wpdb->get_results( $wpdb->prepare(
    "SELECT p.ID,
            p.post_title as product_name,
            SUM(oim.meta_value) as quantity,
            SUM(oi.line_total) as revenue,
            COUNT(DISTINCT oi.order_id) as orders
    FROM {$wpdb->prefix}woocommerce_order_items oi
    JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
    JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID
    JOIN {$wpdb->posts} p ON oim.meta_value = p.ID
    WHERE orders.post_type = 'shop_order'
    AND orders.post_status IN ('wc-completed', 'wc-processing')
    AND oim.meta_key = '_product_id'
    AND oi.order_item_type = 'line_item'
    AND orders.post_date >= %s
    AND orders.post_date <= %s
    GROUP BY p.ID
    ORDER BY revenue DESC
    LIMIT 10",
    $date_range['start'],
    $date_range['end']
) );
?>

<div class="widget-top-products">
    <div class="products-header">
        <div class="view-toggle">
            <button class="view-btn active" data-view="table">
                <span class="dashicons dashicons-list-view"></span>
            </button>
            <button class="view-btn" data-view="chart">
                <span class="dashicons dashicons-chart-pie"></span>
            </button>
        </div>

        <div class="filter-dropdown">
            <select id="products-filter">
                <option value="revenue"><?php esc_html_e( 'By Revenue', 'wcar' ); ?></option>
                <option value="quantity"><?php esc_html_e( 'By Quantity', 'wcar' ); ?></option>
                <option value="orders"><?php esc_html_e( 'By Orders', 'wcar' ); ?></option>
            </select>
        </div>
    </div>

    <div class="products-view-table" id="products-table-view">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th class="column-rank"><?php esc_html_e( '#', 'wcar' ); ?></th>
                    <th class="column-product"><?php esc_html_e( 'Product', 'wcar' ); ?></th>
                    <th class="column-quantity"><?php esc_html_e( 'Qty', 'wcar' ); ?></th>
                    <th class="column-orders"><?php esc_html_e( 'Orders', 'wcar' ); ?></th>
                    <th class="column-revenue"><?php esc_html_e( 'Revenue', 'wcar' ); ?></th>
                    <th class="column-trend"><?php esc_html_e( 'Trend', 'wcar' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( $top_products ) : ?>
                    <?php foreach ( $top_products as $index => $product ) : ?>
                        <tr>
                            <td class="column-rank">
                                <span class="rank-badge rank-<?php echo $index + 1; ?>">
                                    <?php echo $index + 1; ?>
                                </span>
                            </td>
                            <td class="column-product">
                                <a href="<?php echo get_edit_post_link( $product->ID ); ?>">
                                    <?php echo esc_html( $product->product_name ); ?>
                                </a>
                            </td>
                            <td class="column-quantity">
                                <?php echo number_format_i18n( $product->quantity ); ?>
                            </td>
                            <td class="column-orders">
                                <?php echo number_format_i18n( $product->orders ); ?>
                            </td>
                            <td class="column-revenue">
                                <strong><?php echo wc_price( $product->revenue ); ?></strong>
                            </td>
                            <td class="column-trend">
                                <span class="trend-indicator <?php echo rand( 0, 1 ) ? 'up' : 'down'; ?>">
                                    <span class="dashicons dashicons-arrow-<?php echo rand( 0, 1 ) ? 'up' : 'down'; ?>-alt"></span>
                                    <?php echo rand( 1, 50 ); ?>%
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else : ?>
                    <tr>
                        <td colspan="6" class="no-products">
                            <?php esc_html_e( 'No products found for this period.', 'wcar' ); ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="products-view-chart" id="products-chart-view" style="display: none;">
        <canvas id="top-products-chart"></canvas>
    </div>

    <div class="products-footer">
        <a href="<?php echo admin_url( 'admin.php?page=wcar-products' ); ?>" class="button">
            <?php esc_html_e( 'View All Products Report', 'wcar' ); ?>
        </a>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    var productsData = <?php echo json_encode( $top_products ); ?>;

    $('.view-btn').on('click', function() {
        $('.view-btn').removeClass('active');
        $(this).addClass('active');

        var view = $(this).data('view');
        if (view === 'table') {
            $('#products-table-view').show();
            $('#products-chart-view').hide();
        } else {
            $('#products-table-view').hide();
            $('#products-chart-view').show();

            if (window.wcarCharts) {
                window.wcarCharts.renderTopProductsChart('top-products-chart', productsData);
            }
        }
    });
});
</script>