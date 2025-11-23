<?php
/**
 * Dashboard Class for WooCommerce Advanced Reporting
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WCAR_Dashboard Class
 */
class WCAR_Dashboard {

    /**
     * User preferences key
     */
    const USER_PREFERENCES_KEY = 'wcar_dashboard_preferences';

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // AJAX endpoints
        add_action( 'wp_ajax_wcar_get_dashboard_data', array( $this, 'ajax_get_dashboard_data' ) );
        add_action( 'wp_ajax_wcar_refresh_widget', array( $this, 'ajax_refresh_widget' ) );
        add_action( 'wp_ajax_wcar_save_widget_preferences', array( $this, 'ajax_save_widget_preferences' ) );
        add_action( 'wp_ajax_wcar_get_realtime_stats', array( $this, 'ajax_get_realtime_stats' ) );
    }

    /**
     * Render main dashboard
     */
    public function render_dashboard() {
        $date_range = $this->get_date_range();
        $comparison_enabled = isset( $_GET['comparison'] ) ? sanitize_text_field( $_GET['comparison'] ) === 'true' : false;

        // Load dashboard template
        include WCAR_PLUGIN_DIR . 'templates/admin/dashboard.php';
    }

    /**
     * Get date range from request or default
     *
     * @return array
     */
    private function get_date_range() {
        $range = isset( $_GET['range'] ) ? sanitize_text_field( $_GET['range'] ) : '7d';
        $custom_start = isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : '';
        $custom_end = isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : '';

        $dates = array();
        $now = current_time( 'timestamp' );

        switch ( $range ) {
            case 'today':
                $dates['start'] = date( 'Y-m-d 00:00:00', $now );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Today', 'wcar' );
                break;

            case 'yesterday':
                $yesterday = strtotime( '-1 day', $now );
                $dates['start'] = date( 'Y-m-d 00:00:00', $yesterday );
                $dates['end'] = date( 'Y-m-d 23:59:59', $yesterday );
                $dates['label'] = __( 'Yesterday', 'wcar' );
                break;

            case '7d':
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 7 Days', 'wcar' );
                break;

            case '30d':
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-30 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 30 Days', 'wcar' );
                break;

            case 'this_month':
                $dates['start'] = date( 'Y-m-01 00:00:00', $now );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'This Month', 'wcar' );
                break;

            case 'last_month':
                $last_month = strtotime( 'first day of last month', $now );
                $dates['start'] = date( 'Y-m-01 00:00:00', $last_month );
                $dates['end'] = date( 'Y-m-t 23:59:59', $last_month );
                $dates['label'] = __( 'Last Month', 'wcar' );
                break;

            case 'custom':
                $dates['start'] = $custom_start ? $custom_start . ' 00:00:00' : date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = $custom_end ? $custom_end . ' 23:59:59' : date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Custom Range', 'wcar' );
                break;

            default:
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 7 Days', 'wcar' );
        }

        $dates['range'] = $range;
        return $dates;
    }

    /**
     * Get comparison period dates
     *
     * @param array $current_period
     * @return array
     */
    private function get_comparison_period( $current_period ) {
        $start = strtotime( $current_period['start'] );
        $end = strtotime( $current_period['end'] );
        $duration = $end - $start;

        return array(
            'start' => date( 'Y-m-d H:i:s', $start - $duration - 86400 ),
            'end' => date( 'Y-m-d H:i:s', $end - $duration - 86400 ),
            'label' => __( 'Previous Period', 'wcar' )
        );
    }

    /**
     * Get key metrics
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_key_metrics( $start_date, $end_date ) {
        global $wpdb;

        $metrics = array();

        // Total sales
        $metrics['total_sales'] = $this->get_total_sales( $start_date, $end_date );

        // Total orders
        $metrics['total_orders'] = $this->get_total_orders( $start_date, $end_date );

        // Average order value
        $metrics['avg_order_value'] = $metrics['total_orders'] > 0
            ? $metrics['total_sales'] / $metrics['total_orders']
            : 0;

        // New customers
        $metrics['new_customers'] = $this->get_new_customers( $start_date, $end_date );

        // Returning customers
        $metrics['returning_customers'] = $this->get_returning_customers( $start_date, $end_date );

        // Conversion rate
        $metrics['conversion_rate'] = $this->get_conversion_rate( $start_date, $end_date );

        return $metrics;
    }

    /**
     * Get total sales
     *
     * @param string $start_date
     * @param string $end_date
     * @return float
     */
    private function get_total_sales( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT SUM(meta_value) as total
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE pm.meta_key = '_order_total'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s",
            $start_date,
            $end_date
        );

        return floatval( $wpdb->get_var( $query ) );
    }

    /**
     * Get total orders
     *
     * @param string $start_date
     * @param string $end_date
     * @return int
     */
    private function get_total_orders( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT COUNT(*) as total
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
            AND post_status IN ('wc-completed', 'wc-processing')
            AND post_date >= %s
            AND post_date <= %s",
            $start_date,
            $end_date
        );

        return intval( $wpdb->get_var( $query ) );
    }

    /**
     * Get new customers count
     *
     * @param string $start_date
     * @param string $end_date
     * @return int
     */
    private function get_new_customers( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT COUNT(DISTINCT pm.meta_value) as total
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            LEFT JOIN (
                SELECT DISTINCT pm2.meta_value
                FROM {$wpdb->postmeta} pm2
                JOIN {$wpdb->posts} p2 ON pm2.post_id = p2.ID
                WHERE pm2.meta_key = '_customer_user'
                AND p2.post_type = 'shop_order'
                AND p2.post_date < %s
            ) as previous_customers ON pm.meta_value = previous_customers.meta_value
            WHERE pm.meta_key = '_customer_user'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
            AND previous_customers.meta_value IS NULL
            AND pm.meta_value != '0'",
            $start_date,
            $start_date,
            $end_date
        );

        return intval( $wpdb->get_var( $query ) );
    }

    /**
     * Get returning customers count
     *
     * @param string $start_date
     * @param string $end_date
     * @return int
     */
    private function get_returning_customers( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT COUNT(DISTINCT pm.meta_value) as total
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            JOIN (
                SELECT DISTINCT pm2.meta_value
                FROM {$wpdb->postmeta} pm2
                JOIN {$wpdb->posts} p2 ON pm2.post_id = p2.ID
                WHERE pm2.meta_key = '_customer_user'
                AND p2.post_type = 'shop_order'
                AND p2.post_date < %s
            ) as previous_customers ON pm.meta_value = previous_customers.meta_value
            WHERE pm.meta_key = '_customer_user'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
            AND pm.meta_value != '0'",
            $start_date,
            $start_date,
            $end_date
        );

        return intval( $wpdb->get_var( $query ) );
    }

    /**
     * Get conversion rate
     *
     * @param string $start_date
     * @param string $end_date
     * @return float
     */
    private function get_conversion_rate( $start_date, $end_date ) {
        // This would typically integrate with analytics
        // For now, return a calculated estimate
        $orders = $this->get_total_orders( $start_date, $end_date );
        $sessions = max( $orders * 25, 1 ); // Estimate sessions

        return ( $orders / $sessions ) * 100;
    }

    /**
     * Get real-time stats
     *
     * @return array
     */
    public function get_realtime_stats() {
        $today_start = date( 'Y-m-d 00:00:00' );
        $now = current_time( 'mysql' );

        return array(
            'todays_revenue' => $this->get_total_sales( $today_start, $now ),
            'todays_orders' => $this->get_total_orders( $today_start, $now ),
            'current_visitors' => rand( 10, 100 ), // This would integrate with analytics
            'conversion_rate' => $this->get_conversion_rate( $today_start, $now )
        );
    }

    /**
     * Get user widget preferences
     *
     * @return array
     */
    public function get_widget_preferences() {
        $user_id = get_current_user_id();
        $preferences = get_user_meta( $user_id, self::USER_PREFERENCES_KEY, true );

        if ( empty( $preferences ) ) {
            $preferences = $this->get_default_widget_preferences();
        }

        return $preferences;
    }

    /**
     * Get default widget preferences
     *
     * @return array
     */
    private function get_default_widget_preferences() {
        return array(
            'layout' => array(
                'sales-summary',
                'sales-chart',
                'top-products',
                'recent-orders',
                'customer-stats',
                'inventory-alerts'
            ),
            'collapsed' => array(),
            'hidden' => array()
        );
    }

    /**
     * Save user widget preferences
     *
     * @param array $preferences
     * @return bool
     */
    public function save_widget_preferences( $preferences ) {
        $user_id = get_current_user_id();
        return update_user_meta( $user_id, self::USER_PREFERENCES_KEY, $preferences );
    }

    /**
     * AJAX handler for getting dashboard data
     */
    public function ajax_get_dashboard_data() {
        check_ajax_referer( 'wcar_dashboard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Insufficient permissions', 'wcar' ) );
        }

        $date_range = $this->get_date_range();
        $metrics = $this->get_key_metrics( $date_range['start'], $date_range['end'] );

        $response = array(
            'success' => true,
            'data' => array(
                'metrics' => $metrics,
                'date_range' => $date_range
            )
        );

        if ( isset( $_POST['comparison'] ) && $_POST['comparison'] === 'true' ) {
            $comparison_period = $this->get_comparison_period( $date_range );
            $comparison_metrics = $this->get_key_metrics( $comparison_period['start'], $comparison_period['end'] );

            $response['data']['comparison'] = array(
                'metrics' => $comparison_metrics,
                'period' => $comparison_period,
                'changes' => $this->calculate_percentage_changes( $metrics, $comparison_metrics )
            );
        }

        wp_send_json( $response );
    }

    /**
     * Calculate percentage changes between periods
     *
     * @param array $current
     * @param array $previous
     * @return array
     */
    private function calculate_percentage_changes( $current, $previous ) {
        $changes = array();

        foreach ( $current as $key => $value ) {
            if ( isset( $previous[$key] ) && $previous[$key] != 0 ) {
                $changes[$key] = ( ( $value - $previous[$key] ) / $previous[$key] ) * 100;
            } else {
                $changes[$key] = $value > 0 ? 100 : 0;
            }
        }

        return $changes;
    }

    /**
     * AJAX handler for refreshing widget
     */
    public function ajax_refresh_widget() {
        check_ajax_referer( 'wcar_dashboard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Insufficient permissions', 'wcar' ) );
        }

        $widget_id = isset( $_POST['widget_id'] ) ? sanitize_text_field( $_POST['widget_id'] ) : '';

        if ( empty( $widget_id ) ) {
            wp_send_json_error( __( 'Widget ID required', 'wcar' ) );
        }

        $date_range = $this->get_date_range();

        ob_start();
        $this->render_widget( $widget_id, $date_range );
        $html = ob_get_clean();

        wp_send_json_success( array( 'html' => $html ) );
    }

    /**
     * Render specific widget
     *
     * @param string $widget_id
     * @param array $date_range
     */
    public function render_widget( $widget_id, $date_range ) {
        $template_file = WCAR_PLUGIN_DIR . "templates/admin/partials/widget-{$widget_id}.php";

        if ( file_exists( $template_file ) ) {
            include $template_file;
        }
    }

    /**
     * AJAX handler for saving widget preferences
     */
    public function ajax_save_widget_preferences() {
        check_ajax_referer( 'wcar_dashboard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Insufficient permissions', 'wcar' ) );
        }

        $preferences = isset( $_POST['preferences'] ) ? $_POST['preferences'] : array();

        if ( $this->save_widget_preferences( $preferences ) ) {
            wp_send_json_success();
        } else {
            wp_send_json_error( __( 'Failed to save preferences', 'wcar' ) );
        }
    }

    /**
     * AJAX handler for getting real-time stats
     */
    public function ajax_get_realtime_stats() {
        check_ajax_referer( 'wcar_dashboard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Insufficient permissions', 'wcar' ) );
        }

        $stats = $this->get_realtime_stats();
        wp_send_json_success( $stats );
    }

    /**
     * Get widget title by ID
     *
     * @param string $widget_id
     * @return string
     */
    public function get_widget_title( $widget_id ) {
        $titles = array(
            'sales-summary' => __( 'Sales Summary', 'wcar' ),
            'sales-chart' => __( 'Sales Chart', 'wcar' ),
            'top-products' => __( 'Top Products', 'wcar' ),
            'recent-orders' => __( 'Recent Orders', 'wcar' ),
            'customer-stats' => __( 'Customer Statistics', 'wcar' ),
            'inventory-alerts' => __( 'Inventory Alerts', 'wcar' )
        );

        return isset( $titles[$widget_id] ) ? $titles[$widget_id] : __( 'Widget', 'wcar' );
    }

    /**
     * Calculate percentage changes between periods
     *
     * @param array $current
     * @param array $previous
     * @return array
     */
    public function calculate_percentage_changes( $current, $previous ) {
        $changes = array();

        foreach ( $current as $key => $value ) {
            if ( isset( $previous[$key] ) && $previous[$key] != 0 ) {
                $changes[$key] = ( ( $value - $previous[$key] ) / $previous[$key] ) * 100;
            } else {
                $changes[$key] = $value > 0 ? 100 : 0;
            }
        }

        return $changes;
    }

    /**
     * Get comparison period dates
     *
     * @param array $current_period
     * @return array
     */
    public function get_comparison_period( $current_period ) {
        $start = strtotime( $current_period['start'] );
        $end = strtotime( $current_period['end'] );
        $duration = $end - $start;

        return array(
            'start' => date( 'Y-m-d H:i:s', $start - $duration - 86400 ),
            'end' => date( 'Y-m-d H:i:s', $end - $duration - 86400 ),
            'label' => __( 'Previous Period', 'wcar' )
        );
    }

    /**
     * Get date range from request or default
     *
     * @return array
     */
    public function get_date_range() {
        $range = isset( $_GET['range'] ) ? sanitize_text_field( $_GET['range'] ) : '7d';
        $custom_start = isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : '';
        $custom_end = isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : '';

        $dates = array();
        $now = current_time( 'timestamp' );

        switch ( $range ) {
            case 'today':
                $dates['start'] = date( 'Y-m-d 00:00:00', $now );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Today', 'wcar' );
                break;

            case 'yesterday':
                $yesterday = strtotime( '-1 day', $now );
                $dates['start'] = date( 'Y-m-d 00:00:00', $yesterday );
                $dates['end'] = date( 'Y-m-d 23:59:59', $yesterday );
                $dates['label'] = __( 'Yesterday', 'wcar' );
                break;

            case '7d':
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 7 Days', 'wcar' );
                break;

            case '30d':
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-30 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 30 Days', 'wcar' );
                break;

            case 'this_month':
                $dates['start'] = date( 'Y-m-01 00:00:00', $now );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'This Month', 'wcar' );
                break;

            case 'last_month':
                $last_month = strtotime( 'first day of last month', $now );
                $dates['start'] = date( 'Y-m-01 00:00:00', $last_month );
                $dates['end'] = date( 'Y-m-t 23:59:59', $last_month );
                $dates['label'] = __( 'Last Month', 'wcar' );
                break;

            case 'custom':
                $dates['start'] = $custom_start ? $custom_start . ' 00:00:00' : date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = $custom_end ? $custom_end . ' 23:59:59' : date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Custom Range', 'wcar' );
                break;

            default:
                $dates['start'] = date( 'Y-m-d 00:00:00', strtotime( '-7 days', $now ) );
                $dates['end'] = date( 'Y-m-d 23:59:59', $now );
                $dates['label'] = __( 'Last 7 Days', 'wcar' );
        }

        $dates['range'] = $range;
        return $dates;
    }
}