<?php
/**
 * Inventory Alerts Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

// Get low stock products
$low_stock_threshold = get_option( 'woocommerce_notify_low_stock_amount', 5 );

$low_stock_products = $wpdb->get_results( $wpdb->prepare( "
    SELECT p.ID, p.post_title, pm.meta_value as stock
    FROM {$wpdb->posts} p
    JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
    WHERE p.post_type = 'product'
    AND p.post_status = 'publish'
    AND pm.meta_key = '_stock'
    AND pm.meta_value > 0
    AND pm.meta_value <= %d
    ORDER BY CAST(pm.meta_value AS SIGNED) ASC
    LIMIT 10",
    $low_stock_threshold
) );

// Get out of stock products
$out_of_stock_products = $wpdb->get_results( "
    SELECT p.ID, p.post_title
    FROM {$wpdb->posts} p
    JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
    WHERE p.post_type = 'product'
    AND p.post_status = 'publish'
    AND pm.meta_key = '_stock_status'
    AND pm.meta_value = 'outofstock'
    LIMIT 5
" );

// Get bestsellers that might need restocking
$bestsellers_restock = $wpdb->get_results( $wpdb->prepare( "
    SELECT
        p.ID,
        p.post_title,
        pm_stock.meta_value as stock,
        COUNT(oi.order_item_id) as sales_velocity
    FROM {$wpdb->posts} p
    JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id
    LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON p.ID = oim.meta_value
    LEFT JOIN {$wpdb->prefix}woocommerce_order_items oi ON oim.order_item_id = oi.order_item_id
    LEFT JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID
    WHERE p.post_type = 'product'
    AND p.post_status = 'publish'
    AND pm_stock.meta_key = '_stock'
    AND oim.meta_key = '_product_id'
    AND orders.post_type = 'shop_order'
    AND orders.post_status IN ('wc-completed', 'wc-processing')
    AND orders.post_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY p.ID
    HAVING sales_velocity > 5
    ORDER BY sales_velocity DESC
    LIMIT 5",
    ''
) );
?>

<div class="widget-inventory-alerts">
    <div class="alert-summary">
        <div class="summary-card critical">
            <span class="dashicons dashicons-warning"></span>
            <div class="summary-content">
                <span class="count"><?php echo count( $out_of_stock_products ); ?></span>
                <span class="label"><?php esc_html_e( 'Out of Stock', 'wcar' ); ?></span>
            </div>
        </div>

        <div class="summary-card warning">
            <span class="dashicons dashicons-flag"></span>
            <div class="summary-content">
                <span class="count"><?php echo count( $low_stock_products ); ?></span>
                <span class="label"><?php esc_html_e( 'Low Stock', 'wcar' ); ?></span>
            </div>
        </div>

        <div class="summary-card info">
            <span class="dashicons dashicons-chart-line"></span>
            <div class="summary-content">
                <span class="count"><?php echo count( $bestsellers_restock ); ?></span>
                <span class="label"><?php esc_html_e( 'High Demand', 'wcar' ); ?></span>
            </div>
        </div>
    </div>

    <div class="alerts-tabs">
        <button class="tab-btn active" data-tab="out-of-stock">
            <?php esc_html_e( 'Out of Stock', 'wcar' ); ?>
        </button>
        <button class="tab-btn" data-tab="low-stock">
            <?php esc_html_e( 'Low Stock', 'wcar' ); ?>
        </button>
        <button class="tab-btn" data-tab="restock-soon">
            <?php esc_html_e( 'Restock Soon', 'wcar' ); ?>
        </button>
    </div>

    <div class="alerts-content">
        <!-- Out of Stock Tab -->
        <div class="tab-content active" id="tab-out-of-stock">
            <?php if ( $out_of_stock_products ) : ?>
                <ul class="alert-list">
                    <?php foreach ( $out_of_stock_products as $product ) : ?>
                        <li class="alert-item critical">
                            <span class="alert-icon">
                                <span class="dashicons dashicons-dismiss"></span>
                            </span>
                            <div class="alert-details">
                                <a href="<?php echo get_edit_post_link( $product->ID ); ?>" class="product-name">
                                    <?php echo esc_html( $product->post_title ); ?>
                                </a>
                                <span class="alert-status"><?php esc_html_e( 'Out of stock', 'wcar' ); ?></span>
                            </div>
                            <div class="alert-actions">
                                <button class="button button-small restock-btn" data-product="<?php echo $product->ID; ?>">
                                    <?php esc_html_e( 'Restock', 'wcar' ); ?>
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p class="no-alerts"><?php esc_html_e( 'No out of stock products.', 'wcar' ); ?></p>
            <?php endif; ?>
        </div>

        <!-- Low Stock Tab -->
        <div class="tab-content" id="tab-low-stock" style="display: none;">
            <?php if ( $low_stock_products ) : ?>
                <ul class="alert-list">
                    <?php foreach ( $low_stock_products as $product ) : ?>
                        <li class="alert-item warning">
                            <span class="alert-icon">
                                <span class="dashicons dashicons-warning"></span>
                            </span>
                            <div class="alert-details">
                                <a href="<?php echo get_edit_post_link( $product->ID ); ?>" class="product-name">
                                    <?php echo esc_html( $product->post_title ); ?>
                                </a>
                                <span class="alert-status">
                                    <?php
                                    printf(
                                        esc_html__( '%d units left', 'wcar' ),
                                        $product->stock
                                    );
                                    ?>
                                </span>
                            </div>
                            <div class="alert-actions">
                                <button class="button button-small order-btn" data-product="<?php echo $product->ID; ?>">
                                    <?php esc_html_e( 'Order', 'wcar' ); ?>
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p class="no-alerts"><?php esc_html_e( 'No low stock products.', 'wcar' ); ?></p>
            <?php endif; ?>
        </div>

        <!-- Restock Soon Tab -->
        <div class="tab-content" id="tab-restock-soon" style="display: none;">
            <?php if ( $bestsellers_restock ) : ?>
                <ul class="alert-list">
                    <?php foreach ( $bestsellers_restock as $product ) : ?>
                        <li class="alert-item info">
                            <span class="alert-icon">
                                <span class="dashicons dashicons-trending"></span>
                            </span>
                            <div class="alert-details">
                                <a href="<?php echo get_edit_post_link( $product->ID ); ?>" class="product-name">
                                    <?php echo esc_html( $product->post_title ); ?>
                                </a>
                                <span class="alert-status">
                                    <?php
                                    printf(
                                        esc_html__( '%d sales/week • %d in stock', 'wcar' ),
                                        $product->sales_velocity,
                                        $product->stock
                                    );
                                    ?>
                                </span>
                            </div>
                            <div class="alert-actions">
                                <span class="days-remaining">
                                    <?php
                                    $days_remaining = $product->stock > 0 ? floor( $product->stock / ( $product->sales_velocity / 7 ) ) : 0;
                                    printf(
                                        esc_html__( '~%d days', 'wcar' ),
                                        $days_remaining
                                    );
                                    ?>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p class="no-alerts"><?php esc_html_e( 'No high-velocity products requiring restocking.', 'wcar' ); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="alerts-footer">
        <a href="<?php echo admin_url( 'admin.php?page=wcar-inventory' ); ?>" class="button">
            <?php esc_html_e( 'Manage Inventory', 'wcar' ); ?>
        </a>
        <button class="button export-alerts">
            <span class="dashicons dashicons-download"></span>
            <?php esc_html_e( 'Export Alerts', 'wcar' ); ?>
        </button>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Tab switching
    $('.tab-btn').on('click', function() {
        $('.tab-btn').removeClass('active');
        $(this).addClass('active');

        var tabId = 'tab-' + $(this).data('tab');
        $('.tab-content').hide();
        $('#' + tabId).show();
    });

    // Quick actions
    $('.restock-btn, .order-btn').on('click', function(e) {
        e.preventDefault();
        var productId = $(this).data('product');
        // Implement quick restock/order logic
        console.log('Action for product:', productId);
    });
});
</script>