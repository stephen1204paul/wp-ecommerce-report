<?php
/**
 * Event Tracking Class
 *
 * Handles user behavior tracking for conversion analytics
 * Privacy-compliant tracking without PII unless consent given
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WCAR_Tracking {

    /**
     * Table name for tracking events
     */
    private $table_name;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Hook into WooCommerce actions
        add_action( 'init', array( $this, 'init_tracking' ) );
        add_action( 'woocommerce_after_single_product', array( $this, 'track_product_view' ) );
        add_action( 'woocommerce_add_to_cart', array( $this, 'track_add_to_cart' ), 10, 6 );
        add_action( 'woocommerce_before_checkout_form', array( $this, 'track_checkout_start' ) );
        add_action( 'woocommerce_thankyou', array( $this, 'track_purchase_complete' ) );
        add_action( 'wp_footer', array( $this, 'add_tracking_script' ) );

        // Session management
        add_action( 'init', array( $this, 'start_session' ), 1 );

        // Privacy compliance
        add_filter( 'woocommerce_privacy_export_order_personal_data', array( $this, 'export_tracking_data' ), 10, 2 );
        add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'remove_tracking_data' ) );

        // Cleanup old data
        add_action( 'wcar_cleanup_tracking_data', array( $this, 'cleanup_old_tracking_data' ) );

        // Schedule cleanup if not already scheduled
        if ( ! wp_next_scheduled( 'wcar_cleanup_tracking_data' ) ) {
            wp_schedule_event( time(), 'daily', 'wcar_cleanup_tracking_data' );
        }
    }

    /**
     * Initialize tracking
     */
    public function init_tracking() {
        // Check if tracking is enabled
        if ( ! $this->is_tracking_enabled() ) {
            return;
        }

        // Create tracking table if it doesn't exist
        $this->create_tracking_table();

        // Track session start
        if ( ! $this->is_bot() && ! is_admin() ) {
            $this->track_session_start();
        }
    }

    /**
     * Create tracking table
     */
    private function create_tracking_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            user_id bigint(20) DEFAULT 0,
            event_type varchar(50) NOT NULL,
            event_data longtext,
            event_time datetime DEFAULT CURRENT_TIMESTAMP,
            ip_address varchar(45),
            user_agent varchar(255),
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY user_id (user_id),
            KEY event_type (event_type),
            KEY event_time (event_time)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    }

    /**
     * Start session
     */
    public function start_session() {
        if ( ! session_id() && ! headers_sent() ) {
            session_start();
        }

        // Generate session ID if not exists
        if ( ! isset( $_SESSION['wcar_session_id'] ) ) {
            $_SESSION['wcar_session_id'] = $this->generate_session_id();
        }
    }

    /**
     * Generate unique session ID
     */
    private function generate_session_id() {
        return 'wcar_' . md5( uniqid( rand(), true ) );
    }

    /**
     * Get current session ID
     */
    private function get_session_id() {
        if ( isset( $_SESSION['wcar_session_id'] ) ) {
            return $_SESSION['wcar_session_id'];
        }

        // Fallback to cookie-based session
        if ( isset( $_COOKIE['wcar_session_id'] ) ) {
            return sanitize_text_field( $_COOKIE['wcar_session_id'] );
        }

        // Generate new session ID
        $session_id = $this->generate_session_id();
        setcookie( 'wcar_session_id', $session_id, time() + ( 86400 * 30 ), '/' );
        return $session_id;
    }

    /**
     * Track session start
     */
    private function track_session_start() {
        // Check if session already started
        $session_id = $this->get_session_id();

        global $wpdb;
        $existing = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$this->table_name}
            WHERE session_id = %s
            AND event_type = 'session_start'
            AND event_time > DATE_SUB(NOW(), INTERVAL 30 MINUTE)",
            $session_id
        ) );

        if ( $existing ) {
            return; // Session already tracked recently
        }

        $event_data = array(
            'landing_page' => esc_url_raw( $_SERVER['REQUEST_URI'] ),
            'referrer' => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( $_SERVER['HTTP_REFERER'] ) : '',
            'utm_source' => isset( $_GET['utm_source'] ) ? sanitize_text_field( $_GET['utm_source'] ) : '',
            'utm_medium' => isset( $_GET['utm_medium'] ) ? sanitize_text_field( $_GET['utm_medium'] ) : '',
            'utm_campaign' => isset( $_GET['utm_campaign'] ) ? sanitize_text_field( $_GET['utm_campaign'] ) : ''
        );

        $this->track_event( 'session_start', $event_data );
    }

    /**
     * Track product view
     */
    public function track_product_view() {
        if ( ! is_product() ) {
            return;
        }

        global $product;

        if ( ! $product ) {
            return;
        }

        $event_data = array(
            'product_id' => $product->get_id(),
            'product_name' => $product->get_name(),
            'product_price' => $product->get_price(),
            'product_category' => $this->get_product_categories( $product->get_id() )
        );

        $this->track_event( 'product_view', $event_data );
    }

    /**
     * Track add to cart
     */
    public function track_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
        $product = wc_get_product( $variation_id ? $variation_id : $product_id );

        $event_data = array(
            'product_id' => $product_id,
            'variation_id' => $variation_id,
            'product_name' => $product->get_name(),
            'quantity' => $quantity,
            'price' => $product->get_price(),
            'cart_item_key' => $cart_item_key
        );

        // Add cart total if available
        if ( WC()->cart ) {
            $event_data['cart_total'] = WC()->cart->get_cart_contents_total();
            $event_data['cart_items_count'] = WC()->cart->get_cart_contents_count();
        }

        $this->track_event( 'add_to_cart', $event_data );
    }

    /**
     * Track checkout start
     */
    public function track_checkout_start() {
        if ( ! WC()->cart ) {
            return;
        }

        $event_data = array(
            'cart_total' => WC()->cart->get_cart_contents_total(),
            'cart_items' => WC()->cart->get_cart_contents_count(),
            'applied_coupons' => WC()->cart->get_applied_coupons(),
            'shipping_total' => WC()->cart->get_shipping_total(),
            'tax_total' => WC()->cart->get_taxes_total()
        );

        // Add cart items summary
        $cart_items = array();
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            $product = $cart_item['data'];
            $cart_items[] = array(
                'product_id' => $cart_item['product_id'],
                'product_name' => $product->get_name(),
                'quantity' => $cart_item['quantity'],
                'price' => $product->get_price()
            );
        }
        $event_data['cart_items_detail'] = $cart_items;

        $this->track_event( 'checkout_started', $event_data );
    }

    /**
     * Track purchase complete
     */
    public function track_purchase_complete( $order_id ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        $event_data = array(
            'order_id' => $order_id,
            'order_total' => $order->get_total(),
            'order_items' => $order->get_item_count(),
            'payment_method' => $order->get_payment_method(),
            'shipping_method' => $order->get_shipping_method(),
            'coupons_used' => $order->get_coupon_codes(),
            'customer_type' => $order->get_customer_id() > 0 ? 'registered' : 'guest'
        );

        // Add order items summary
        $order_items = array();
        foreach ( $order->get_items() as $item ) {
            $order_items[] = array(
                'product_id' => $item->get_product_id(),
                'product_name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total()
            );
        }
        $event_data['order_items_detail'] = $order_items;

        $this->track_event( 'purchase_completed', $event_data );

        // Store UTM parameters with order if available
        if ( isset( $_SESSION['utm_source'] ) ) {
            update_post_meta( $order_id, '_utm_source', sanitize_text_field( $_SESSION['utm_source'] ) );
        }
        if ( isset( $_SESSION['utm_medium'] ) ) {
            update_post_meta( $order_id, '_utm_medium', sanitize_text_field( $_SESSION['utm_medium'] ) );
        }
        if ( isset( $_SESSION['utm_campaign'] ) ) {
            update_post_meta( $order_id, '_utm_campaign', sanitize_text_field( $_SESSION['utm_campaign'] ) );
        }
    }

    /**
     * Track event
     */
    private function track_event( $event_type, $event_data = array() ) {
        if ( ! $this->is_tracking_enabled() ) {
            return false;
        }

        global $wpdb;

        // Get user data (if logged in)
        $user_id = get_current_user_id();

        // Get IP address (anonymized for privacy)
        $ip_address = $this->get_anonymized_ip();

        // Get user agent
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ?
            substr( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ), 0, 255 ) : '';

        // Insert tracking event
        $result = $wpdb->insert(
            $this->table_name,
            array(
                'session_id' => $this->get_session_id(),
                'user_id' => $user_id,
                'event_type' => $event_type,
                'event_data' => maybe_serialize( $event_data ),
                'event_time' => current_time( 'mysql' ),
                'ip_address' => $ip_address,
                'user_agent' => $user_agent
            ),
            array(
                '%s', '%d', '%s', '%s', '%s', '%s', '%s'
            )
        );

        return $result !== false;
    }

    /**
     * Add tracking JavaScript
     */
    public function add_tracking_script() {
        if ( ! $this->is_tracking_enabled() || is_admin() ) {
            return;
        }

        ?>
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Track time on page
            var startTime = new Date().getTime();

            $(window).on('beforeunload', function() {
                var endTime = new Date().getTime();
                var timeSpent = Math.round((endTime - startTime) / 1000);

                // Send time spent via AJAX (beacon API if available)
                if (navigator.sendBeacon) {
                    var data = new FormData();
                    data.append('action', 'wcar_track_time');
                    data.append('time_spent', timeSpent);
                    data.append('page_url', window.location.href);
                    navigator.sendBeacon('<?php echo admin_url('admin-ajax.php'); ?>', data);
                }
            });

            // Track scroll depth
            var maxScroll = 0;
            $(window).scroll(function() {
                var scrollPercent = ($(window).scrollTop() / ($(document).height() - $(window).height())) * 100;
                if (scrollPercent > maxScroll) {
                    maxScroll = scrollPercent;
                }
            });
        });
        </script>
        <?php
    }

    /**
     * Check if tracking is enabled
     */
    private function is_tracking_enabled() {
        // Check if user has opted out
        if ( isset( $_COOKIE['wcar_tracking_optout'] ) && $_COOKIE['wcar_tracking_optout'] == '1' ) {
            return false;
        }

        // Check if DNT header is set
        if ( isset( $_SERVER['HTTP_DNT'] ) && $_SERVER['HTTP_DNT'] == '1' ) {
            return false;
        }

        // Check plugin settings
        $tracking_enabled = get_option( 'wcar_tracking_enabled', 'yes' );
        return $tracking_enabled === 'yes';
    }

    /**
     * Check if visitor is a bot
     */
    private function is_bot() {
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';

        $bot_patterns = array(
            'bot', 'crawler', 'spider', 'slurp', 'facebook', 'twitter',
            'pinterest', 'google', 'bing', 'yahoo', 'baidu'
        );

        foreach ( $bot_patterns as $pattern ) {
            if ( stripos( $user_agent, $pattern ) !== false ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get anonymized IP address
     */
    private function get_anonymized_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';

        if ( empty( $ip ) ) {
            return '';
        }

        // Check for IPv4
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            // Remove last octet
            $parts = explode( '.', $ip );
            $parts[3] = '0';
            return implode( '.', $parts );
        }

        // Check for IPv6
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            // Remove last 80 bits
            $parts = explode( ':', $ip );
            for ( $i = 3; $i < count( $parts ); $i++ ) {
                $parts[$i] = '0';
            }
            return implode( ':', $parts );
        }

        return '';
    }

    /**
     * Get product categories
     */
    private function get_product_categories( $product_id ) {
        $categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
        return ! empty( $categories ) ? implode( ', ', $categories ) : '';
    }

    /**
     * Export tracking data for privacy request
     */
    public function export_tracking_data( $personal_data, $order ) {
        global $wpdb;

        $order_id = $order->get_id();
        $user_id = $order->get_user_id();

        if ( $user_id ) {
            $tracking_data = $wpdb->get_results( $wpdb->prepare(
                "SELECT event_type, event_time
                FROM {$this->table_name}
                WHERE user_id = %d
                ORDER BY event_time DESC
                LIMIT 100",
                $user_id
            ) );

            if ( $tracking_data ) {
                $personal_data[] = array(
                    'name' => __( 'Tracking Events', 'wc-advanced-reporting' ),
                    'value' => count( $tracking_data ) . ' ' . __( 'events recorded', 'wc-advanced-reporting' )
                );
            }
        }

        return $personal_data;
    }

    /**
     * Remove tracking data for privacy request
     */
    public function remove_tracking_data( $order ) {
        global $wpdb;

        $user_id = $order->get_user_id();

        if ( $user_id ) {
            // Remove user's tracking data
            $wpdb->delete(
                $this->table_name,
                array( 'user_id' => $user_id ),
                array( '%d' )
            );
        }
    }

    /**
     * Cleanup old tracking data
     */
    public function cleanup_old_tracking_data() {
        global $wpdb;

        // Remove data older than 90 days
        $retention_days = apply_filters( 'wcar_tracking_retention_days', 90 );

        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$this->table_name}
            WHERE event_time < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $retention_days
        ) );
    }
}