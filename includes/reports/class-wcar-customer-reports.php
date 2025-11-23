<?php
/**
 * Customer Reports Class
 *
 * Handles customer analytics and reporting
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Reports
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Customer Reports Class
 */
class WCAR_Customer_Reports {

    /**
     * Constructor
     */
    public function __construct() {
        // Initialize
    }

    /**
     * Get customer lifetime value
     *
     * @param int $customer_id Customer ID
     * @return float Customer lifetime value
     */
    public function get_customer_lifetime_value( $customer_id ) {
        global $wpdb;

        $query = $wpdb->prepare( "
            SELECT SUM(meta.meta_value) as total
            FROM {$wpdb->posts} AS posts
            LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
            WHERE posts.post_type = 'shop_order'
            AND posts.post_status IN ('wc-completed', 'wc-processing')
            AND meta.meta_key = '_order_total'
            AND posts.post_author = %d
        ", $customer_id );

        $result = $wpdb->get_var( $query );
        return floatval( $result ?: 0 );
    }

    /**
     * Get average customer lifetime value
     *
     * @return float Average CLV
     */
    public function get_average_clv() {
        global $wpdb;

        $query = "
            SELECT AVG(customer_total) as avg_clv
            FROM (
                SELECT posts.post_author as customer_id,
                       SUM(meta.meta_value) as customer_total
                FROM {$wpdb->posts} AS posts
                LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
                WHERE posts.post_type = 'shop_order'
                AND posts.post_status IN ('wc-completed', 'wc-processing')
                AND meta.meta_key = '_order_total'
                GROUP BY posts.post_author
            ) as customer_totals
        ";

        $result = $wpdb->get_var( $query );
        return floatval( $result ?: 0 );
    }

    /**
     * Get cohort analysis data
     *
     * @param array $date_range Date range array
     * @return array Cohort data grouped by first purchase month
     */
    public function get_cohort_analysis( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Get first purchase date for each customer
        $query = $wpdb->prepare( "
            SELECT
                customer_id,
                MIN(order_date) as first_purchase_date,
                DATE_FORMAT(MIN(order_date), '%%Y-%%m') as cohort_month
            FROM (
                SELECT
                    posts.post_author as customer_id,
                    posts.post_date as order_date
                FROM {$wpdb->posts} AS posts
                WHERE posts.post_type = 'shop_order'
                AND posts.post_status IN ('wc-completed', 'wc-processing')
                AND posts.post_date BETWEEN %s AND %s
            ) as orders
            GROUP BY customer_id
        ", $start_date, $end_date );

        $cohorts = $wpdb->get_results( $query, ARRAY_A );

        // Group customers by cohort month
        $cohort_data = array();
        foreach ( $cohorts as $cohort ) {
            $month = $cohort['cohort_month'];
            if ( ! isset( $cohort_data[ $month ] ) ) {
                $cohort_data[ $month ] = array(
                    'customers' => array(),
                    'total' => 0,
                    'retention' => array()
                );
            }
            $cohort_data[ $month ]['customers'][] = $cohort['customer_id'];
            $cohort_data[ $month ]['total']++;
        }

        return $cohort_data;
    }

    /**
     * Get first-time vs returning customers analysis
     *
     * @param array $date_range Date range
     * @return array First-time vs returning customer data
     */
    public function get_first_vs_returning( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Count first-time customers
        $first_time_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT customer_id) as count
            FROM (
                SELECT
                    posts.post_author as customer_id,
                    MIN(posts.post_date) as first_order_date
                FROM {$wpdb->posts} AS posts
                WHERE posts.post_type = 'shop_order'
                AND posts.post_status IN ('wc-completed', 'wc-processing')
                GROUP BY posts.post_author
                HAVING first_order_date BETWEEN %s AND %s
            ) as first_orders
        ", $start_date, $end_date );

        $first_time = $wpdb->get_var( $first_time_query );

        // Count returning customers
        $returning_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT customer_id) as count
            FROM (
                SELECT posts.post_author as customer_id
                FROM {$wpdb->posts} AS posts
                WHERE posts.post_type = 'shop_order'
                AND posts.post_status IN ('wc-completed', 'wc-processing')
                AND posts.post_date BETWEEN %s AND %s
                AND posts.post_author IN (
                    SELECT DISTINCT post_author
                    FROM {$wpdb->posts}
                    WHERE post_type = 'shop_order'
                    AND post_status IN ('wc-completed', 'wc-processing')
                    AND post_date < %s
                )
            ) as returning_orders
        ", $start_date, $end_date, $start_date );

        $returning = $wpdb->get_var( $returning_query );

        $total = $first_time + $returning;

        return array(
            'first_time' => intval( $first_time ),
            'returning' => intval( $returning ),
            'total' => $total,
            'first_time_percentage' => $total > 0 ? round( ( $first_time / $total ) * 100, 2 ) : 0,
            'returning_percentage' => $total > 0 ? round( ( $returning / $total ) * 100, 2 ) : 0
        );
    }

    /**
     * Get customer retention rate
     *
     * @param array $date_range Date range
     * @return float Retention rate percentage
     */
    public function get_retention_rate( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Get customers from previous period
        $period_length = strtotime( $end_date ) - strtotime( $start_date );
        $prev_start = date( 'Y-m-d', strtotime( $start_date ) - $period_length );
        $prev_end = date( 'Y-m-d', strtotime( $start_date ) - 1 );

        // Count customers in previous period
        $prev_customers_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT post_author) as count
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
            AND post_status IN ('wc-completed', 'wc-processing')
            AND post_date BETWEEN %s AND %s
        ", $prev_start, $prev_end );

        $prev_customers = $wpdb->get_var( $prev_customers_query );

        // Count retained customers (purchased in both periods)
        $retained_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT customer_id) as count
            FROM (
                SELECT post_author as customer_id
                FROM {$wpdb->posts}
                WHERE post_type = 'shop_order'
                AND post_status IN ('wc-completed', 'wc-processing')
                AND post_date BETWEEN %s AND %s
                AND post_author IN (
                    SELECT DISTINCT post_author
                    FROM {$wpdb->posts}
                    WHERE post_type = 'shop_order'
                    AND post_status IN ('wc-completed', 'wc-processing')
                    AND post_date BETWEEN %s AND %s
                )
            ) as retained
        ", $start_date, $end_date, $prev_start, $prev_end );

        $retained = $wpdb->get_var( $retained_query );

        return $prev_customers > 0 ? round( ( $retained / $prev_customers ) * 100, 2 ) : 0;
    }

    /**
     * Get customer segments based on purchase behavior
     *
     * @return array Customer segments
     */
    public function get_customer_segments() {
        $rfm_analysis = new WCAR_RFM();
        $segments = $rfm_analysis->get_all_segments();

        return array(
            'champions' => $segments['champions'] ?? array(),
            'loyal' => $segments['loyal'] ?? array(),
            'potential_loyalist' => $segments['potential_loyalist'] ?? array(),
            'recent_customers' => $segments['recent_customers'] ?? array(),
            'promising' => $segments['promising'] ?? array(),
            'needs_attention' => $segments['needs_attention'] ?? array(),
            'about_to_sleep' => $segments['about_to_sleep'] ?? array(),
            'at_risk' => $segments['at_risk'] ?? array(),
            'cant_lose' => $segments['cant_lose'] ?? array(),
            'hibernating' => $segments['hibernating'] ?? array(),
            'lost' => $segments['lost'] ?? array()
        );
    }

    /**
     * Get RFM (Recency, Frequency, Monetary) analysis
     *
     * @return array RFM analysis data
     */
    public function get_rfm_analysis() {
        $rfm = new WCAR_RFM();
        return $rfm->calculate_rfm_scores();
    }

    /**
     * Get customers by location
     *
     * @param string $level Location level (country, state, city)
     * @return array Customer location data
     */
    public function get_customers_by_location( $level = 'country' ) {
        global $wpdb;

        $meta_key = '_billing_country';
        if ( $level === 'state' ) {
            $meta_key = '_billing_state';
        } elseif ( $level === 'city' ) {
            $meta_key = '_billing_city';
        }

        $query = $wpdb->prepare( "
            SELECT
                meta.meta_value as location,
                COUNT(DISTINCT posts.post_author) as customer_count,
                SUM(total_meta.meta_value) as total_revenue
            FROM {$wpdb->posts} AS posts
            LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
            LEFT JOIN {$wpdb->postmeta} AS total_meta ON posts.ID = total_meta.post_id
            WHERE posts.post_type = 'shop_order'
            AND posts.post_status IN ('wc-completed', 'wc-processing')
            AND meta.meta_key = %s
            AND total_meta.meta_key = '_order_total'
            AND meta.meta_value != ''
            GROUP BY meta.meta_value
            ORDER BY customer_count DESC
        ", $meta_key );

        $results = $wpdb->get_results( $query, ARRAY_A );

        // Add country names for country codes
        if ( $level === 'country' ) {
            foreach ( $results as &$result ) {
                $result['location_name'] = WC()->countries->countries[ $result['location'] ] ?? $result['location'];
            }
        }

        return $results;
    }

    /**
     * Get average orders per customer
     *
     * @param array $date_range Date range
     * @return float Average orders per customer
     */
    public function get_average_orders_per_customer( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        $query = $wpdb->prepare( "
            SELECT
                COUNT(*) / COUNT(DISTINCT post_author) as avg_orders
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
            AND post_status IN ('wc-completed', 'wc-processing')
            AND post_date BETWEEN %s AND %s
        ", $start_date, $end_date );

        $result = $wpdb->get_var( $query );
        return round( floatval( $result ?: 0 ), 2 );
    }

    /**
     * Get purchase frequency
     *
     * @param array $date_range Date range
     * @return float Average days between purchases
     */
    public function get_purchase_frequency( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        $query = $wpdb->prepare( "
            SELECT AVG(days_between) as avg_frequency
            FROM (
                SELECT
                    customer_id,
                    DATEDIFF(MAX(order_date), MIN(order_date)) / (COUNT(*) - 1) as days_between
                FROM (
                    SELECT
                        post_author as customer_id,
                        post_date as order_date
                    FROM {$wpdb->posts}
                    WHERE post_type = 'shop_order'
                    AND post_status IN ('wc-completed', 'wc-processing')
                    AND post_date BETWEEN %s AND %s
                ) as orders
                GROUP BY customer_id
                HAVING COUNT(*) > 1
            ) as frequencies
        ", $start_date, $end_date );

        $result = $wpdb->get_var( $query );
        return round( floatval( $result ?: 0 ), 2 );
    }

    /**
     * Get customer churn rate
     *
     * @param array $date_range Date range
     * @return float Churn rate percentage
     */
    public function get_churn_rate( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Define churn as customers who haven't purchased in last 90 days
        $churn_threshold = 90;
        $churn_date = date( 'Y-m-d', strtotime( $end_date ) - ( $churn_threshold * DAY_IN_SECONDS ) );

        // Count customers at start of period
        $start_customers_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT post_author) as count
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
            AND post_status IN ('wc-completed', 'wc-processing')
            AND post_date < %s
        ", $start_date );

        $start_customers = $wpdb->get_var( $start_customers_query );

        // Count churned customers
        $churned_query = $wpdb->prepare( "
            SELECT COUNT(DISTINCT customer_id) as count
            FROM (
                SELECT post_author as customer_id
                FROM {$wpdb->posts}
                WHERE post_type = 'shop_order'
                AND post_status IN ('wc-completed', 'wc-processing')
                AND post_date < %s
                AND post_author NOT IN (
                    SELECT DISTINCT post_author
                    FROM {$wpdb->posts}
                    WHERE post_type = 'shop_order'
                    AND post_status IN ('wc-completed', 'wc-processing')
                    AND post_date BETWEEN %s AND %s
                )
            ) as churned
        ", $churn_date, $churn_date, $end_date );

        $churned = $wpdb->get_var( $churned_query );

        return $start_customers > 0 ? round( ( $churned / $start_customers ) * 100, 2 ) : 0;
    }

    /**
     * Get customer acquisition over time
     *
     * @param array $date_range Date range
     * @return array Customer acquisition data by period
     */
    public function get_customer_acquisition_over_time( $date_range ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        $query = $wpdb->prepare( "
            SELECT
                DATE_FORMAT(first_order_date, '%%Y-%%m') as month,
                COUNT(*) as new_customers
            FROM (
                SELECT
                    post_author as customer_id,
                    MIN(post_date) as first_order_date
                FROM {$wpdb->posts}
                WHERE post_type = 'shop_order'
                AND post_status IN ('wc-completed', 'wc-processing')
                GROUP BY post_author
                HAVING first_order_date BETWEEN %s AND %s
            ) as first_orders
            GROUP BY month
            ORDER BY month ASC
        ", $start_date, $end_date );

        $results = $wpdb->get_results( $query, ARRAY_A );

        // Calculate cumulative total
        $cumulative = 0;
        foreach ( $results as &$result ) {
            $cumulative += $result['new_customers'];
            $result['cumulative_total'] = $cumulative;
        }

        return $results;
    }

    /**
     * Get top customers by revenue
     *
     * @param int $limit Number of customers to return
     * @param array $date_range Optional date range
     * @return array Top customers data
     */
    public function get_top_customers( $limit = 10, $date_range = null ) {
        global $wpdb;

        $date_condition = '';
        if ( $date_range ) {
            $date_condition = $wpdb->prepare(
                " AND posts.post_date BETWEEN %s AND %s",
                $date_range['start'],
                $date_range['end']
            );
        }

        $query = $wpdb->prepare( "
            SELECT
                posts.post_author as customer_id,
                u.display_name as customer_name,
                u.user_email as customer_email,
                COUNT(*) as order_count,
                SUM(meta.meta_value) as total_spent,
                MAX(posts.post_date) as last_order_date
            FROM {$wpdb->posts} AS posts
            LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
            LEFT JOIN {$wpdb->users} AS u ON posts.post_author = u.ID
            WHERE posts.post_type = 'shop_order'
            AND posts.post_status IN ('wc-completed', 'wc-processing')
            AND meta.meta_key = '_order_total'
            {$date_condition}
            GROUP BY posts.post_author
            ORDER BY total_spent DESC
            LIMIT %d
        ", $limit );

        return $wpdb->get_results( $query, ARRAY_A );
    }
}