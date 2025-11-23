<?php
/**
 * Coupon Reports Class
 *
 * Handles detailed coupon analytics and performance tracking
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WCAR_Coupon_Reports {

    /**
     * Get coupon usage over time
     *
     * @param array $date_range Date range
     * @return array Coupon usage time series data
     */
    public function get_coupon_usage_over_time( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Determine date grouping based on range
        $days_diff = ( strtotime( $end_date ) - strtotime( $start_date ) ) / ( 60 * 60 * 24 );

        if ( $days_diff <= 7 ) {
            $date_format = '%Y-%m-%d';
            $group_by = 'DATE(os.date_created)';
        } elseif ( $days_diff <= 31 ) {
            $date_format = '%Y-%m-%d';
            $group_by = 'DATE(os.date_created)';
        } elseif ( $days_diff <= 365 ) {
            $date_format = '%Y-%m';
            $group_by = 'DATE_FORMAT(os.date_created, "%Y-%m")';
        } else {
            $date_format = '%Y-%m';
            $group_by = 'DATE_FORMAT(os.date_created, "%Y-%m")';
        }

        // Get usage data
        $usage_data = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                DATE_FORMAT(os.date_created, %s) as date_period,
                COUNT(DISTINCT c.order_id) as orders_with_coupon,
                COUNT(DISTINCT c.coupon_id) as unique_coupons,
                SUM(c.discount_amount) as total_discount
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.date_created >= %s
            AND os.date_created <= %s
            GROUP BY $group_by
            ORDER BY date_period ASC",
            $date_format,
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Get total orders for conversion rate
        $total_orders_data = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                DATE_FORMAT(date_created, %s) as date_period,
                COUNT(*) as total_orders
            FROM {$wpdb->prefix}wc_order_stats
            WHERE status IN ('wc-completed', 'wc-processing')
            AND date_created >= %s
            AND date_created <= %s
            GROUP BY $group_by",
            $date_format,
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Combine data
        $combined_data = array();
        $total_orders_map = array();

        foreach ( $total_orders_data as $row ) {
            $total_orders_map[$row->date_period] = $row->total_orders;
        }

        foreach ( $usage_data as $row ) {
            $total_orders = isset( $total_orders_map[$row->date_period] ) ? $total_orders_map[$row->date_period] : 0;
            $combined_data[] = array(
                'date' => $row->date_period,
                'orders_with_coupon' => intval( $row->orders_with_coupon ),
                'unique_coupons' => intval( $row->unique_coupons ),
                'total_discount' => floatval( $row->total_discount ),
                'total_orders' => intval( $total_orders ),
                'coupon_usage_rate' => $total_orders > 0 ?
                    round( ( intval( $row->orders_with_coupon ) / $total_orders ) * 100, 2 ) : 0
            );
        }

        return $combined_data;
    }

    /**
     * Get total discount given
     *
     * @param array $date_range Date range
     * @return array Discount statistics
     */
    public function get_discount_given( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Get discount by type
        $discount_by_type = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                pm.meta_value as discount_type,
                COUNT(DISTINCT c.order_id) as order_count,
                SUM(c.discount_amount) as total_discount,
                AVG(c.discount_amount) as avg_discount
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            INNER JOIN {$wpdb->prefix}postmeta pm ON c.coupon_id = pm.post_id
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND pm.meta_key = 'discount_type'
            AND os.date_created >= %s
            AND os.date_created <= %s
            GROUP BY pm.meta_value",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Calculate totals
        $total_discount = 0;
        $total_orders = 0;

        $formatted_data = array();
        foreach ( $discount_by_type as $type ) {
            $total_discount += floatval( $type->total_discount );
            $total_orders += intval( $type->order_count );

            $formatted_data[] = array(
                'type' => $this->format_discount_type( $type->discount_type ),
                'type_raw' => $type->discount_type,
                'order_count' => intval( $type->order_count ),
                'total_discount' => floatval( $type->total_discount ),
                'avg_discount' => floatval( $type->avg_discount )
            );
        }

        // Get discount as percentage of revenue
        $total_revenue = $wpdb->get_var( $wpdb->prepare(
            "SELECT SUM(total_sales)
            FROM {$wpdb->prefix}wc_order_stats
            WHERE status IN ('wc-completed', 'wc-processing')
            AND date_created >= %s
            AND date_created <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        return array(
            'by_type' => $formatted_data,
            'summary' => array(
                'total_discount_amount' => $total_discount,
                'total_orders_with_discount' => $total_orders,
                'avg_discount_per_order' => $total_orders > 0 ? $total_discount / $total_orders : 0,
                'discount_as_percent_of_revenue' => $total_revenue > 0 ?
                    round( ( $total_discount / $total_revenue ) * 100, 2 ) : 0,
                'total_revenue' => floatval( $total_revenue )
            )
        );
    }

    /**
     * Get revenue with coupons
     *
     * @param array $date_range Date range
     * @return array Revenue metrics with coupons
     */
    public function get_revenue_with_coupons( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Revenue from orders with coupons
        $coupon_revenue = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT c.order_id) as order_count,
                SUM(os.total_sales) as total_revenue,
                SUM(c.discount_amount) as total_discount,
                AVG(os.total_sales) as avg_order_value
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.date_created >= %s
            AND os.date_created <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Revenue from orders without coupons
        $no_coupon_revenue = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(*) as order_count,
                SUM(total_sales) as total_revenue,
                AVG(total_sales) as avg_order_value
            FROM {$wpdb->prefix}wc_order_stats os
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.date_created >= %s
            AND os.date_created <= %s
            AND os.order_id NOT IN (
                SELECT DISTINCT order_id
                FROM {$wpdb->prefix}wc_order_coupon_lookup
            )",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Calculate metrics
        $total_revenue = floatval( $coupon_revenue->total_revenue ) + floatval( $no_coupon_revenue->total_revenue );
        $total_orders = intval( $coupon_revenue->order_count ) + intval( $no_coupon_revenue->order_count );

        return array(
            'with_coupons' => array(
                'order_count' => intval( $coupon_revenue->order_count ),
                'total_revenue' => floatval( $coupon_revenue->total_revenue ),
                'total_discount' => floatval( $coupon_revenue->total_discount ),
                'avg_order_value' => floatval( $coupon_revenue->avg_order_value ),
                'net_revenue' => floatval( $coupon_revenue->total_revenue ) - floatval( $coupon_revenue->total_discount )
            ),
            'without_coupons' => array(
                'order_count' => intval( $no_coupon_revenue->order_count ),
                'total_revenue' => floatval( $no_coupon_revenue->total_revenue ),
                'avg_order_value' => floatval( $no_coupon_revenue->avg_order_value )
            ),
            'comparison' => array(
                'coupon_orders_percentage' => $total_orders > 0 ?
                    round( ( intval( $coupon_revenue->order_count ) / $total_orders ) * 100, 2 ) : 0,
                'coupon_revenue_percentage' => $total_revenue > 0 ?
                    round( ( floatval( $coupon_revenue->total_revenue ) / $total_revenue ) * 100, 2 ) : 0,
                'aov_difference' => floatval( $coupon_revenue->avg_order_value ) - floatval( $no_coupon_revenue->avg_order_value )
            )
        );
    }

    /**
     * Calculate coupon ROI
     *
     * @param int $coupon_id Coupon ID
     * @return array ROI metrics
     */
    public function get_coupon_roi( $coupon_id ) {
        global $wpdb;

        $coupon_id = intval( $coupon_id );

        // Get coupon cost (if set as custom meta)
        $coupon_cost = get_post_meta( $coupon_id, '_coupon_cost', true );

        if ( empty( $coupon_cost ) ) {
            return array(
                'message' => __( 'Coupon cost not set. ROI calculation requires cost data.', 'wc-advanced-reporting' ),
                'help' => __( 'Add "_coupon_cost" custom field to the coupon to enable ROI calculation.', 'wc-advanced-reporting' )
            );
        }

        $coupon_cost = floatval( $coupon_cost );

        // Get revenue and discount data
        $coupon_data = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT c.order_id) as total_orders,
                SUM(os.total_sales) as total_revenue,
                SUM(c.discount_amount) as total_discount,
                COUNT(DISTINCT os.customer_id) as unique_customers
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE c.coupon_id = %d
            AND os.status IN ('wc-completed', 'wc-processing')",
            $coupon_id
        ) );

        // Get new vs returning customer data
        $customer_data = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                SUM(CASE WHEN os.new_customer = 1 THEN 1 ELSE 0 END) as new_customers,
                SUM(CASE WHEN os.new_customer = 1 THEN os.total_sales ELSE 0 END) as new_customer_revenue
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE c.coupon_id = %d
            AND os.status IN ('wc-completed', 'wc-processing')",
            $coupon_id
        ) );

        $total_revenue = floatval( $coupon_data->total_revenue );
        $total_discount = floatval( $coupon_data->total_discount );
        $net_revenue = $total_revenue - $total_discount;

        // Calculate ROI
        $roi = $coupon_cost > 0 ? ( ( $net_revenue - $coupon_cost ) / $coupon_cost ) * 100 : 0;

        // Calculate customer lifetime value impact (simplified)
        $new_customer_value = floatval( $customer_data->new_customer_revenue );

        return array(
            'coupon_id' => $coupon_id,
            'metrics' => array(
                'cost' => $coupon_cost,
                'total_revenue' => $total_revenue,
                'total_discount' => $total_discount,
                'net_revenue' => $net_revenue,
                'roi_percentage' => round( $roi, 2 ),
                'profit' => $net_revenue - $coupon_cost
            ),
            'customer_acquisition' => array(
                'new_customers' => intval( $customer_data->new_customers ),
                'new_customer_revenue' => $new_customer_value,
                'cost_per_acquisition' => intval( $customer_data->new_customers ) > 0 ?
                    $coupon_cost / intval( $customer_data->new_customers ) : 0
            ),
            'usage' => array(
                'total_uses' => intval( $coupon_data->total_orders ),
                'unique_customers' => intval( $coupon_data->unique_customers ),
                'avg_order_value' => intval( $coupon_data->total_orders ) > 0 ?
                    $total_revenue / intval( $coupon_data->total_orders ) : 0
            )
        );
    }

    /**
     * Get most used coupons
     *
     * @param int $limit Number of coupons to return
     * @return array Most used coupons
     */
    public function get_most_used_coupons( $limit = 10 ) {
        global $wpdb;

        $limit = intval( $limit );

        $most_used = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                c.coupon_id,
                p.post_title as coupon_code,
                pm.meta_value as discount_type,
                COUNT(DISTINCT c.order_id) as usage_count,
                COUNT(DISTINCT os.customer_id) as unique_customers,
                SUM(c.discount_amount) as total_discount,
                SUM(os.total_sales) as total_revenue,
                MAX(os.date_created) as last_used
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            INNER JOIN {$wpdb->posts} p ON c.coupon_id = p.ID
            LEFT JOIN {$wpdb->prefix}postmeta pm ON c.coupon_id = pm.post_id AND pm.meta_key = 'discount_type'
            WHERE os.status IN ('wc-completed', 'wc-processing')
            GROUP BY c.coupon_id
            ORDER BY usage_count DESC
            LIMIT %d",
            $limit
        ) );

        $formatted_coupons = array();

        foreach ( $most_used as $coupon ) {
            // Get coupon object for additional details
            $coupon_obj = new WC_Coupon( $coupon->coupon_id );

            $formatted_coupons[] = array(
                'coupon_id' => intval( $coupon->coupon_id ),
                'coupon_code' => $coupon->coupon_code,
                'discount_type' => $this->format_discount_type( $coupon->discount_type ),
                'usage_count' => intval( $coupon->usage_count ),
                'unique_customers' => intval( $coupon->unique_customers ),
                'total_discount' => floatval( $coupon->total_discount ),
                'total_revenue' => floatval( $coupon->total_revenue ),
                'last_used' => $coupon->last_used,
                'status' => $coupon_obj->get_date_expires() && $coupon_obj->get_date_expires()->getTimestamp() < time() ?
                    'expired' : 'active',
                'usage_limit' => $coupon_obj->get_usage_limit(),
                'usage_remaining' => $coupon_obj->get_usage_limit() > 0 ?
                    $coupon_obj->get_usage_limit() - $coupon_obj->get_usage_count() : 'unlimited'
            );
        }

        return $formatted_coupons;
    }

    /**
     * Get coupon customer overlap
     *
     * @return array Customer reuse detection data
     */
    public function get_coupon_customer_overlap() {
        global $wpdb;

        // Get customers using multiple coupons
        $multi_coupon_users = $wpdb->get_results(
            "SELECT
                os.customer_id,
                COUNT(DISTINCT c.coupon_id) as coupons_used,
                COUNT(DISTINCT c.order_id) as total_orders,
                SUM(c.discount_amount) as total_discount,
                SUM(os.total_sales) as total_spent
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.customer_id IS NOT NULL
            GROUP BY os.customer_id
            HAVING coupons_used > 1
            ORDER BY coupons_used DESC
            LIMIT 100"
        );

        // Get coupon combinations
        $coupon_combinations = $wpdb->get_results(
            "SELECT
                GROUP_CONCAT(DISTINCT p.post_title ORDER BY p.post_title SEPARATOR ', ') as coupon_combination,
                COUNT(*) as usage_count
            FROM (
                SELECT
                    os.order_id,
                    GROUP_CONCAT(c.coupon_id ORDER BY c.coupon_id) as coupon_ids
                FROM {$wpdb->prefix}wc_order_coupon_lookup c
                INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
                WHERE os.status IN ('wc-completed', 'wc-processing')
                GROUP BY os.order_id
                HAVING COUNT(DISTINCT c.coupon_id) > 1
            ) multi_orders
            INNER JOIN {$wpdb->prefix}wc_order_coupon_lookup ocl ON FIND_IN_SET(ocl.coupon_id, multi_orders.coupon_ids)
            INNER JOIN {$wpdb->posts} p ON ocl.coupon_id = p.ID
            GROUP BY multi_orders.coupon_ids
            ORDER BY usage_count DESC
            LIMIT 20"
        );

        // Calculate statistics
        $total_customers = $wpdb->get_var(
            "SELECT COUNT(DISTINCT customer_id)
            FROM {$wpdb->prefix}wc_order_stats
            WHERE customer_id IS NOT NULL"
        );

        $coupon_customers = $wpdb->get_var(
            "SELECT COUNT(DISTINCT os.customer_id)
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.customer_id IS NOT NULL"
        );

        $multi_coupon_count = count( $multi_coupon_users );

        return array(
            'summary' => array(
                'total_customers' => intval( $total_customers ),
                'customers_using_coupons' => intval( $coupon_customers ),
                'customers_using_multiple' => $multi_coupon_count,
                'coupon_usage_rate' => $total_customers > 0 ?
                    round( ( $coupon_customers / $total_customers ) * 100, 2 ) : 0,
                'multi_coupon_rate' => $coupon_customers > 0 ?
                    round( ( $multi_coupon_count / $coupon_customers ) * 100, 2 ) : 0
            ),
            'top_multi_users' => array_map( function( $user ) {
                $customer = new WC_Customer( $user->customer_id );
                return array(
                    'customer_id' => intval( $user->customer_id ),
                    'customer_email' => $customer->get_email(),
                    'coupons_used' => intval( $user->coupons_used ),
                    'total_orders' => intval( $user->total_orders ),
                    'total_discount' => floatval( $user->total_discount ),
                    'total_spent' => floatval( $user->total_spent ),
                    'avg_discount_rate' => floatval( $user->total_spent ) > 0 ?
                        round( ( floatval( $user->total_discount ) / floatval( $user->total_spent ) ) * 100, 2 ) : 0
                );
            }, array_slice( $multi_coupon_users, 0, 10 ) ),
            'popular_combinations' => $coupon_combinations
        );
    }

    /**
     * Format discount type for display
     */
    private function format_discount_type( $type ) {
        $types = array(
            'fixed_cart' => __( 'Fixed Cart Discount', 'wc-advanced-reporting' ),
            'percent' => __( 'Percentage Discount', 'wc-advanced-reporting' ),
            'fixed_product' => __( 'Fixed Product Discount', 'wc-advanced-reporting' ),
            'percent_product' => __( 'Product Percentage', 'wc-advanced-reporting' )
        );

        return isset( $types[$type] ) ? $types[$type] : ucfirst( str_replace( '_', ' ', $type ) );
    }
}