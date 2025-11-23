<?php
/**
 * Recent Orders Widget Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get recent orders
$args = array(
    'limit' => 10,
    'orderby' => 'date',
    'order' => 'DESC',
    'return' => 'objects',
    'status' => array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-pending' )
);

$orders = wc_get_orders( $args );
?>

<div class="widget-recent-orders">
    <div class="orders-header">
        <div class="order-stats">
            <span class="stat">
                <span class="dashicons dashicons-clock"></span>
                <?php
                $pending_count = wc_get_orders( array( 'status' => 'wc-pending', 'return' => 'count' ) );
                printf( esc_html__( '%d Pending', 'wcar' ), $pending_count );
                ?>
            </span>
            <span class="stat">
                <span class="dashicons dashicons-update"></span>
                <?php
                $processing_count = wc_get_orders( array( 'status' => 'wc-processing', 'return' => 'count' ) );
                printf( esc_html__( '%d Processing', 'wcar' ), $processing_count );
                ?>
            </span>
        </div>

        <div class="order-search">
            <input type="text" placeholder="<?php esc_attr_e( 'Search orders...', 'wcar' ); ?>" class="order-search-input">
        </div>
    </div>

    <div class="orders-list">
        <?php if ( $orders ) : ?>
            <?php foreach ( $orders as $order ) : ?>
                <div class="order-item" data-order-id="<?php echo $order->get_id(); ?>">
                    <div class="order-header">
                        <div class="order-info">
                            <a href="<?php echo $order->get_edit_order_url(); ?>" class="order-number">
                                #<?php echo $order->get_order_number(); ?>
                            </a>
                            <span class="order-customer">
                                <?php echo esc_html( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ); ?>
                            </span>
                        </div>
                        <div class="order-meta">
                            <span class="order-status status-<?php echo sanitize_html_class( $order->get_status() ); ?>">
                                <?php echo wc_get_order_status_name( $order->get_status() ); ?>
                            </span>
                            <span class="order-total">
                                <?php echo $order->get_formatted_order_total(); ?>
                            </span>
                        </div>
                    </div>

                    <div class="order-details">
                        <div class="order-date">
                            <span class="dashicons dashicons-calendar-alt"></span>
                            <?php echo $order->get_date_created()->format( 'M j, Y g:i A' ); ?>
                        </div>
                        <div class="order-items">
                            <?php
                            $items = $order->get_items();
                            $item_count = count( $items );
                            echo sprintf( _n( '%d item', '%d items', $item_count, 'wcar' ), $item_count );
                            ?>
                        </div>
                        <div class="order-payment">
                            <span class="dashicons dashicons-money-alt"></span>
                            <?php echo $order->get_payment_method_title(); ?>
                        </div>
                    </div>

                    <div class="order-actions">
                        <button class="button button-small view-order" data-order="<?php echo $order->get_id(); ?>">
                            <?php esc_html_e( 'View', 'wcar' ); ?>
                        </button>
                        <?php if ( $order->get_status() === 'processing' ) : ?>
                            <button class="button button-small button-primary complete-order" data-order="<?php echo $order->get_id(); ?>">
                                <?php esc_html_e( 'Complete', 'wcar' ); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else : ?>
            <div class="no-orders">
                <span class="dashicons dashicons-cart"></span>
                <p><?php esc_html_e( 'No recent orders found.', 'wcar' ); ?></p>
            </div>
        <?php endif; ?>
    </div>

    <div class="orders-footer">
        <a href="<?php echo admin_url( 'edit.php?post_type=shop_order' ); ?>" class="button">
            <?php esc_html_e( 'View All Orders', 'wcar' ); ?>
        </a>
        <button class="button export-orders">
            <span class="dashicons dashicons-download"></span>
            <?php esc_html_e( 'Export Orders', 'wcar' ); ?>
        </button>
    </div>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Order search functionality
    $('.order-search-input').on('keyup', function() {
        var searchTerm = $(this).val().toLowerCase();

        $('.order-item').each(function() {
            var orderText = $(this).text().toLowerCase();
            if (orderText.indexOf(searchTerm) !== -1) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    // Quick order actions
    $('.complete-order').on('click', function(e) {
        e.preventDefault();
        var orderId = $(this).data('order');
        // Implement order completion logic
        console.log('Complete order:', orderId);
    });

    $('.view-order').on('click', function(e) {
        e.preventDefault();
        var orderId = $(this).data('order');
        // Implement quick view modal
        console.log('View order:', orderId);
    });
});
</script>