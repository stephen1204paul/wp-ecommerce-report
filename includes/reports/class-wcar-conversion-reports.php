<?php
/**
 * Conversion Reports Class
 *
 * Handles conversion funnel analytics and cart abandonment tracking
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WCAR_Conversion_Reports {

    /**
     * Instance of tracking class
     */
    private $tracking;

    /**
     * Constructor
     */
    public function __construct() {
        if ( class_exists( 'WCAR_Tracking' ) ) {
            $this->tracking = new WCAR_Tracking();
        }
    }

    /**
     * Get conversion funnel data
     *
     * @param array $date_range Array with 'start' and 'end' dates
     * @return array Funnel data with counts and rates
     */
    public function get_conversion_funnel( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Get product views from tracking table
        $views = $this->get_product_views_count( $start_date, $end_date );

        // Get add to cart events
        $cart_adds = $this->get_cart_adds_count( $start_date, $end_date );

        // Get checkout initiations
        $checkouts = $this->get_checkout_starts_count( $start_date, $end_date );

        // Get completed purchases
        $purchases = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT ID)
            FROM {$wpdb->prefix}wc_order_stats
            WHERE status IN ('wc-completed', 'wc-processing')
            AND date_created >= %s
            AND date_created <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Calculate conversion rates
        $funnel = array(
            'product_views' => array(
                'count' => intval( $views ),
                'label' => __( 'Product Views', 'wc-advanced-reporting' )
            ),
            'add_to_cart' => array(
                'count' => intval( $cart_adds ),
                'label' => __( 'Added to Cart', 'wc-advanced-reporting' ),
                'conversion_rate' => $views > 0 ? round( ( $cart_adds / $views ) * 100, 2 ) : 0
            ),
            'checkout_started' => array(
                'count' => intval( $checkouts ),
                'label' => __( 'Checkout Started', 'wc-advanced-reporting' ),
                'conversion_rate' => $cart_adds > 0 ? round( ( $checkouts / $cart_adds ) * 100, 2 ) : 0
            ),
            'purchase_completed' => array(
                'count' => intval( $purchases ),
                'label' => __( 'Purchase Completed', 'wc-advanced-reporting' ),
                'conversion_rate' => $checkouts > 0 ? round( ( $purchases / $checkouts ) * 100, 2 ) : 0
            )
        );

        // Overall conversion rate
        $funnel['overall_conversion'] = $views > 0 ? round( ( $purchases / $views ) * 100, 2 ) : 0;

        return $funnel;
    }

    /**
     * Get cart abandonment rate
     *
     * @param array $date_range Date range
     * @return array Abandonment metrics
     */
    public function get_cart_abandonment_rate( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Get carts created but not purchased
        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return array(
                'abandonment_rate' => 0,
                'abandoned_carts' => 0,
                'recovered_carts' => 0,
                'message' => __( 'Tracking not yet initialized', 'wc-advanced-reporting' )
            );
        }

        // Get sessions with cart adds
        $cart_sessions = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
            FROM $table_name
            WHERE event_type = 'add_to_cart'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Get sessions that completed purchase
        $completed_sessions = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
            FROM $table_name
            WHERE event_type = 'purchase_completed'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $abandoned_carts = $cart_sessions - $completed_sessions;
        $abandonment_rate = $cart_sessions > 0 ? round( ( $abandoned_carts / $cart_sessions ) * 100, 2 ) : 0;

        return array(
            'abandonment_rate' => $abandonment_rate,
            'abandoned_carts' => $abandoned_carts,
            'recovered_carts' => $completed_sessions,
            'total_carts' => $cart_sessions
        );
    }

    /**
     * Get abandoned cart details
     *
     * @param array $date_range Date range
     * @return array Detailed abandoned cart information
     */
    public function get_abandoned_cart_details( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return array();
        }

        // Get abandoned cart sessions (cart adds without purchase)
        $abandoned_sessions = $wpdb->get_results( $wpdb->prepare(
            "SELECT DISTINCT t1.session_id, t1.user_id, t1.event_time, t1.event_data
            FROM $table_name t1
            LEFT JOIN $table_name t2 ON t1.session_id = t2.session_id
                AND t2.event_type = 'purchase_completed'
            WHERE t1.event_type = 'add_to_cart'
            AND t1.event_time >= %s
            AND t1.event_time <= %s
            AND t2.session_id IS NULL
            ORDER BY t1.event_time DESC
            LIMIT 100",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $abandoned_details = array();

        foreach ( $abandoned_sessions as $session ) {
            $cart_data = maybe_unserialize( $session->event_data );
            $user_info = array();

            if ( $session->user_id > 0 ) {
                $user = get_userdata( $session->user_id );
                if ( $user ) {
                    $user_info = array(
                        'name' => $user->display_name,
                        'email' => $user->user_email
                    );
                }
            }

            $abandoned_details[] = array(
                'session_id' => $session->session_id,
                'user_info' => $user_info,
                'abandonment_time' => $session->event_time,
                'cart_value' => isset( $cart_data['total'] ) ? $cart_data['total'] : 0,
                'items_count' => isset( $cart_data['items_count'] ) ? $cart_data['items_count'] : 0
            );
        }

        return $abandoned_details;
    }

    /**
     * Get checkout abandonment data
     *
     * @param array $date_range Date range
     * @return array Checkout abandonment metrics
     */
    public function get_checkout_abandonment( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return array(
                'abandonment_rate' => 0,
                'abandoned_checkouts' => 0,
                'message' => __( 'Tracking not yet initialized', 'wc-advanced-reporting' )
            );
        }

        // Get checkout starts
        $checkout_starts = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
            FROM $table_name
            WHERE event_type = 'checkout_started'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Get completed purchases from checkout
        $completed_checkouts = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT t1.session_id)
            FROM $table_name t1
            INNER JOIN $table_name t2 ON t1.session_id = t2.session_id
            WHERE t1.event_type = 'checkout_started'
            AND t2.event_type = 'purchase_completed'
            AND t1.event_time >= %s
            AND t1.event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $abandoned_checkouts = $checkout_starts - $completed_checkouts;
        $abandonment_rate = $checkout_starts > 0 ? round( ( $abandoned_checkouts / $checkout_starts ) * 100, 2 ) : 0;

        return array(
            'abandonment_rate' => $abandonment_rate,
            'abandoned_checkouts' => $abandoned_checkouts,
            'completed_checkouts' => $completed_checkouts,
            'total_checkouts' => $checkout_starts
        );
    }

    /**
     * Get product view to purchase conversion
     *
     * @param int   $product_id Product ID
     * @param array $date_range Date range
     * @return array Conversion metrics for product
     */
    public function get_product_view_to_purchase( $product_id, $date_range ) {
        global $wpdb;

        $product_id = intval( $product_id );
        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return array(
                'views' => 0,
                'purchases' => 0,
                'conversion_rate' => 0
            );
        }

        // Get product views
        $views = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
            FROM $table_name
            WHERE event_type = 'product_view'
            AND event_data LIKE %s
            AND event_time >= %s
            AND event_time <= %s",
            '%"product_id":' . $product_id . '%',
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Get purchases of this product
        $purchases = $wpdb->get_var( $wpdb->prepare(
            "SELECT SUM(product_qty)
            FROM {$wpdb->prefix}wc_order_product_lookup opl
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON opl.order_id = os.order_id
            WHERE opl.product_id = %d
            AND os.status IN ('wc-completed', 'wc-processing')
            AND os.date_created >= %s
            AND os.date_created <= %s",
            $product_id,
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $conversion_rate = $views > 0 ? round( ( $purchases / $views ) * 100, 2 ) : 0;

        return array(
            'views' => intval( $views ),
            'purchases' => intval( $purchases ),
            'conversion_rate' => $conversion_rate
        );
    }

    /**
     * Get session metrics
     *
     * @param array $date_range Date range
     * @return array Session metrics
     */
    public function get_session_metrics( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return array(
                'avg_session_duration' => 0,
                'avg_pages_per_session' => 0,
                'total_sessions' => 0
            );
        }

        // Get session data
        $session_data = $wpdb->get_results( $wpdb->prepare(
            "SELECT session_id,
                COUNT(*) as event_count,
                MIN(event_time) as session_start,
                MAX(event_time) as session_end
            FROM $table_name
            WHERE event_time >= %s
            AND event_time <= %s
            GROUP BY session_id",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $total_sessions = count( $session_data );
        $total_duration = 0;
        $total_pages = 0;

        foreach ( $session_data as $session ) {
            $duration = strtotime( $session->session_end ) - strtotime( $session->session_start );
            $total_duration += $duration;
            $total_pages += $session->event_count;
        }

        $avg_duration = $total_sessions > 0 ? round( $total_duration / $total_sessions / 60, 2 ) : 0; // In minutes
        $avg_pages = $total_sessions > 0 ? round( $total_pages / $total_sessions, 2 ) : 0;

        return array(
            'avg_session_duration' => $avg_duration,
            'avg_pages_per_session' => $avg_pages,
            'total_sessions' => $total_sessions,
            'bounce_rate' => $this->calculate_bounce_rate( $session_data )
        );
    }

    /**
     * Get product views count
     */
    private function get_product_views_count( $start_date, $end_date ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return 0;
        }

        return $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
            FROM $table_name
            WHERE event_type = 'product_view'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );
    }

    /**
     * Get cart adds count
     */
    private function get_cart_adds_count( $start_date, $end_date ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return 0;
        }

        return $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
            FROM $table_name
            WHERE event_type = 'add_to_cart'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );
    }

    /**
     * Get checkout starts count
     */
    private function get_checkout_starts_count( $start_date, $end_date ) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        // Check if tracking table exists
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
            return 0;
        }

        return $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT session_id)
            FROM $table_name
            WHERE event_type = 'checkout_started'
            AND event_time >= %s
            AND event_time <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );
    }

    /**
     * Calculate bounce rate
     */
    private function calculate_bounce_rate( $session_data ) {
        $single_page_sessions = 0;
        $total_sessions = count( $session_data );

        foreach ( $session_data as $session ) {
            if ( $session->event_count == 1 ) {
                $single_page_sessions++;
            }
        }

        return $total_sessions > 0 ? round( ( $single_page_sessions / $total_sessions ) * 100, 2 ) : 0;
    }
}