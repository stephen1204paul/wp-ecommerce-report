<?php
/**
 * Charts Class for WooCommerce Advanced Reporting
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WCAR_Charts Class
 */
class WCAR_Charts {

    /**
     * Color schemes
     */
    private $color_schemes = array(
        'default' => array(
            'primary' => '#7C3AED',
            'secondary' => '#10B981',
            'accent' => '#F59E0B',
            'danger' => '#EF4444',
            'success' => '#10B981',
            'info' => '#3B82F6',
            'warning' => '#F59E0B',
            'neutral' => '#6B7280'
        ),
        'positive' => '#10B981',
        'negative' => '#EF4444'
    );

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
        add_action( 'wp_ajax_wcar_get_chart_data', array( $this, 'ajax_get_chart_data' ) );
    }

    /**
     * Get sales chart configuration
     *
     * @param string $start_date
     * @param string $end_date
     * @param string $type
     * @return array
     */
    public function get_sales_chart_config( $start_date, $end_date, $type = 'line' ) {
        $data = $this->get_sales_chart_data( $start_date, $end_date );

        return array(
            'type' => $type,
            'data' => $data,
            'options' => $this->get_line_chart_options( __( 'Sales Over Time', 'wcar' ) )
        );
    }

    /**
     * Get sales chart data
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_sales_chart_data( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT DATE(p.post_date) as date,
                    SUM(pm.meta_value) as total,
                    COUNT(p.ID) as orders
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND pm.meta_key = '_order_total'
            AND p.post_date >= %s
            AND p.post_date <= %s
            GROUP BY DATE(p.post_date)
            ORDER BY date ASC",
            $start_date,
            $end_date
        );

        $results = $wpdb->get_results( $query );

        $labels = array();
        $sales_data = array();
        $orders_data = array();

        // Fill in missing dates
        $current = strtotime( $start_date );
        $end = strtotime( $end_date );

        while ( $current <= $end ) {
            $date = date( 'Y-m-d', $current );
            $labels[] = date( 'M j', $current );

            $found = false;
            foreach ( $results as $row ) {
                if ( $row->date === $date ) {
                    $sales_data[] = floatval( $row->total );
                    $orders_data[] = intval( $row->orders );
                    $found = true;
                    break;
                }
            }

            if ( ! $found ) {
                $sales_data[] = 0;
                $orders_data[] = 0;
            }

            $current = strtotime( '+1 day', $current );
        }

        return array(
            'labels' => $labels,
            'datasets' => array(
                array(
                    'label' => __( 'Sales', 'wcar' ),
                    'data' => $sales_data,
                    'borderColor' => $this->color_schemes['default']['primary'],
                    'backgroundColor' => $this->hex_to_rgba( $this->color_schemes['default']['primary'], 0.1 ),
                    'tension' => 0.4,
                    'fill' => true,
                    'yAxisID' => 'y'
                ),
                array(
                    'label' => __( 'Orders', 'wcar' ),
                    'data' => $orders_data,
                    'borderColor' => $this->color_schemes['default']['secondary'],
                    'backgroundColor' => $this->hex_to_rgba( $this->color_schemes['default']['secondary'], 0.1 ),
                    'tension' => 0.4,
                    'fill' => true,
                    'yAxisID' => 'y1'
                )
            )
        );
    }

    /**
     * Get category chart configuration
     *
     * @param string $start_date
     * @param string $end_date
     * @param string $type
     * @return array
     */
    public function get_category_chart_config( $start_date, $end_date, $type = 'bar' ) {
        $data = $this->get_category_chart_data( $start_date, $end_date );

        return array(
            'type' => $type,
            'data' => $data,
            'options' => $this->get_bar_chart_options( __( 'Sales by Category', 'wcar' ) )
        );
    }

    /**
     * Get category chart data
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_category_chart_data( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT t.name as category,
                    SUM(oi.line_total) as total
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            JOIN {$wpdb->term_relationships} tr ON oim.meta_value = tr.object_id
            JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND oim.meta_key = '_product_id'
            AND tt.taxonomy = 'product_cat'
            AND p.post_date >= %s
            AND p.post_date <= %s
            GROUP BY t.term_id
            ORDER BY total DESC
            LIMIT 10",
            $start_date,
            $end_date
        );

        $results = $wpdb->get_results( $query );

        $labels = array();
        $data = array();
        $colors = array();

        foreach ( $results as $row ) {
            $labels[] = $row->category;
            $data[] = floatval( $row->total );
            $colors[] = $this->get_color_from_palette( count( $labels ) - 1 );
        }

        return array(
            'labels' => $labels,
            'datasets' => array(
                array(
                    'label' => __( 'Sales', 'wcar' ),
                    'data' => $data,
                    'backgroundColor' => $colors,
                    'borderColor' => $colors,
                    'borderWidth' => 1
                )
            )
        );
    }

    /**
     * Get customer chart configuration
     *
     * @param string $start_date
     * @param string $end_date
     * @param string $type
     * @return array
     */
    public function get_customer_chart_config( $start_date, $end_date, $type = 'doughnut' ) {
        $data = $this->get_customer_chart_data( $start_date, $end_date );

        return array(
            'type' => $type,
            'data' => $data,
            'options' => $this->get_pie_chart_options( __( 'Customer Distribution', 'wcar' ) )
        );
    }

    /**
     * Get customer chart data
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_customer_chart_data( $start_date, $end_date ) {
        global $wpdb;

        // Get new vs returning customers
        $new_customers = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT pm.meta_value)
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            LEFT JOIN (
                SELECT DISTINCT pm2.meta_value
                FROM {$wpdb->postmeta} pm2
                JOIN {$wpdb->posts} p2 ON pm2.post_id = p2.ID
                WHERE pm2.meta_key = '_customer_user'
                AND p2.post_type = 'shop_order'
                AND p2.post_date < %s
            ) as prev ON pm.meta_value = prev.meta_value
            WHERE pm.meta_key = '_customer_user'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
            AND prev.meta_value IS NULL
            AND pm.meta_value != '0'",
            $start_date,
            $start_date,
            $end_date
        ) );

        $returning_customers = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT pm.meta_value)
            FROM {$wpdb->postmeta} pm
            JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            JOIN (
                SELECT DISTINCT pm2.meta_value
                FROM {$wpdb->postmeta} pm2
                JOIN {$wpdb->posts} p2 ON pm2.post_id = p2.ID
                WHERE pm2.meta_key = '_customer_user'
                AND p2.post_type = 'shop_order'
                AND p2.post_date < %s
            ) as prev ON pm.meta_value = prev.meta_value
            WHERE pm.meta_key = '_customer_user'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
            AND pm.meta_value != '0'",
            $start_date,
            $start_date,
            $end_date
        ) );

        $guest_customers = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID)
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND pm.meta_key = '_customer_user'
            AND pm.meta_value = '0'
            AND p.post_date >= %s
            AND p.post_date <= %s",
            $start_date,
            $end_date
        ) );

        return array(
            'labels' => array(
                __( 'New Customers', 'wcar' ),
                __( 'Returning Customers', 'wcar' ),
                __( 'Guest Customers', 'wcar' )
            ),
            'datasets' => array(
                array(
                    'data' => array(
                        intval( $new_customers ),
                        intval( $returning_customers ),
                        intval( $guest_customers )
                    ),
                    'backgroundColor' => array(
                        $this->color_schemes['default']['success'],
                        $this->color_schemes['default']['info'],
                        $this->color_schemes['default']['neutral']
                    ),
                    'borderWidth' => 2,
                    'borderColor' => '#ffffff'
                )
            )
        );
    }

    /**
     * Get payment methods chart data
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_payment_methods_chart_data( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT pm.meta_value as payment_method,
                    COUNT(p.ID) as count,
                    SUM(pm2.meta_value) as total
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND pm.meta_key = '_payment_method_title'
            AND pm2.meta_key = '_order_total'
            AND p.post_date >= %s
            AND p.post_date <= %s
            GROUP BY pm.meta_value
            ORDER BY total DESC",
            $start_date,
            $end_date
        );

        $results = $wpdb->get_results( $query );

        $labels = array();
        $data = array();
        $colors = array();

        foreach ( $results as $row ) {
            $labels[] = $row->payment_method;
            $data[] = floatval( $row->total );
            $colors[] = $this->get_color_from_palette( count( $labels ) - 1 );
        }

        return array(
            'labels' => $labels,
            'datasets' => array(
                array(
                    'label' => __( 'Payment Methods', 'wcar' ),
                    'data' => $data,
                    'backgroundColor' => $colors,
                    'borderWidth' => 2,
                    'borderColor' => '#ffffff'
                )
            )
        );
    }

    /**
     * Get sales by day of week
     *
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public function get_sales_by_day_of_week( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT DAYNAME(p.post_date) as day_name,
                    DAYOFWEEK(p.post_date) as day_num,
                    SUM(pm.meta_value) as total,
                    COUNT(p.ID) as orders
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND pm.meta_key = '_order_total'
            AND p.post_date >= %s
            AND p.post_date <= %s
            GROUP BY DAYOFWEEK(p.post_date)
            ORDER BY day_num",
            $start_date,
            $end_date
        );

        $results = $wpdb->get_results( $query );

        $days = array(
            __( 'Sunday', 'wcar' ),
            __( 'Monday', 'wcar' ),
            __( 'Tuesday', 'wcar' ),
            __( 'Wednesday', 'wcar' ),
            __( 'Thursday', 'wcar' ),
            __( 'Friday', 'wcar' ),
            __( 'Saturday', 'wcar' )
        );

        $data = array_fill( 0, 7, 0 );
        $orders = array_fill( 0, 7, 0 );

        foreach ( $results as $row ) {
            $index = intval( $row->day_num ) - 1;
            $data[$index] = floatval( $row->total );
            $orders[$index] = intval( $row->orders );
        }

        return array(
            'labels' => $days,
            'datasets' => array(
                array(
                    'label' => __( 'Sales', 'wcar' ),
                    'data' => $data,
                    'backgroundColor' => $this->hex_to_rgba( $this->color_schemes['default']['primary'], 0.8 ),
                    'borderColor' => $this->color_schemes['default']['primary'],
                    'borderWidth' => 2
                )
            )
        );
    }

    /**
     * Get line chart options
     *
     * @param string $title
     * @return array
     */
    private function get_line_chart_options( $title = '' ) {
        return array(
            'responsive' => true,
            'maintainAspectRatio' => false,
            'interaction' => array(
                'mode' => 'index',
                'intersect' => false
            ),
            'plugins' => array(
                'legend' => array(
                    'display' => true,
                    'position' => 'top'
                ),
                'title' => array(
                    'display' => ! empty( $title ),
                    'text' => $title
                ),
                'tooltip' => array(
                    'callbacks' => array(
                        'label' => 'formatTooltipLabel'
                    )
                )
            ),
            'scales' => array(
                'x' => array(
                    'display' => true,
                    'grid' => array(
                        'display' => false
                    )
                ),
                'y' => array(
                    'display' => true,
                    'position' => 'left',
                    'ticks' => array(
                        'callback' => 'formatCurrency'
                    )
                ),
                'y1' => array(
                    'display' => true,
                    'position' => 'right',
                    'grid' => array(
                        'drawOnChartArea' => false
                    )
                )
            ),
            'animation' => array(
                'duration' => 750,
                'easing' => 'easeInOutQuart'
            )
        );
    }

    /**
     * Get bar chart options
     *
     * @param string $title
     * @return array
     */
    private function get_bar_chart_options( $title = '' ) {
        return array(
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => array(
                'legend' => array(
                    'display' => false
                ),
                'title' => array(
                    'display' => ! empty( $title ),
                    'text' => $title
                ),
                'tooltip' => array(
                    'callbacks' => array(
                        'label' => 'formatTooltipLabel'
                    )
                )
            ),
            'scales' => array(
                'x' => array(
                    'display' => true,
                    'grid' => array(
                        'display' => false
                    )
                ),
                'y' => array(
                    'display' => true,
                    'ticks' => array(
                        'callback' => 'formatCurrency'
                    )
                )
            ),
            'animation' => array(
                'duration' => 750,
                'easing' => 'easeInOutQuart'
            )
        );
    }

    /**
     * Get pie chart options
     *
     * @param string $title
     * @return array
     */
    private function get_pie_chart_options( $title = '' ) {
        return array(
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => array(
                'legend' => array(
                    'display' => true,
                    'position' => 'right'
                ),
                'title' => array(
                    'display' => ! empty( $title ),
                    'text' => $title
                ),
                'tooltip' => array(
                    'callbacks' => array(
                        'label' => 'formatTooltipLabel'
                    )
                )
            ),
            'animation' => array(
                'animateScale' => true,
                'animateRotate' => true,
                'duration' => 750,
                'easing' => 'easeInOutQuart'
            )
        );
    }

    /**
     * Get color from palette
     *
     * @param int $index
     * @return string
     */
    private function get_color_from_palette( $index ) {
        $palette = array_values( $this->color_schemes['default'] );
        return $palette[$index % count( $palette )];
    }

    /**
     * Convert hex to rgba
     *
     * @param string $hex
     * @param float $alpha
     * @return string
     */
    private function hex_to_rgba( $hex, $alpha = 1 ) {
        $hex = str_replace( '#', '', $hex );

        if ( strlen( $hex ) == 3 ) {
            $r = hexdec( substr( $hex, 0, 1 ) . substr( $hex, 0, 1 ) );
            $g = hexdec( substr( $hex, 1, 1 ) . substr( $hex, 1, 1 ) );
            $b = hexdec( substr( $hex, 2, 1 ) . substr( $hex, 2, 1 ) );
        } else {
            $r = hexdec( substr( $hex, 0, 2 ) );
            $g = hexdec( substr( $hex, 2, 2 ) );
            $b = hexdec( substr( $hex, 4, 2 ) );
        }

        return "rgba($r, $g, $b, $alpha)";
    }

    /**
     * AJAX handler for getting chart data
     */
    public function ajax_get_chart_data() {
        check_ajax_referer( 'wcar_dashboard_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'Insufficient permissions', 'wcar' ) );
        }

        $chart_type = isset( $_POST['chart_type'] ) ? sanitize_text_field( $_POST['chart_type'] ) : 'sales';
        $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( $_POST['start_date'] ) : '';
        $end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( $_POST['end_date'] ) : '';

        if ( empty( $start_date ) || empty( $end_date ) ) {
            wp_send_json_error( __( 'Date range required', 'wcar' ) );
        }

        $data = array();

        switch ( $chart_type ) {
            case 'sales':
                $data = $this->get_sales_chart_config( $start_date, $end_date );
                break;

            case 'category':
                $data = $this->get_category_chart_config( $start_date, $end_date );
                break;

            case 'customers':
                $data = $this->get_customer_chart_config( $start_date, $end_date );
                break;

            case 'payment_methods':
                $data = array(
                    'type' => 'pie',
                    'data' => $this->get_payment_methods_chart_data( $start_date, $end_date ),
                    'options' => $this->get_pie_chart_options( __( 'Payment Methods', 'wcar' ) )
                );
                break;

            case 'day_of_week':
                $data = array(
                    'type' => 'bar',
                    'data' => $this->get_sales_by_day_of_week( $start_date, $end_date ),
                    'options' => $this->get_bar_chart_options( __( 'Sales by Day of Week', 'wcar' ) )
                );
                break;

            default:
                wp_send_json_error( __( 'Invalid chart type', 'wcar' ) );
        }

        wp_send_json_success( $data );
    }
}