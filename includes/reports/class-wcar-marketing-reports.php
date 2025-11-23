<?php
/**
 * Marketing Reports Class
 *
 * Handles marketing analytics including traffic sources and sales attribution
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WCAR_Marketing_Reports {

    /**
     * Get traffic sources breakdown
     *
     * @param array $date_range Date range
     * @return array Traffic source data
     */
    public function get_traffic_sources( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Note: Full traffic data requires Google Analytics integration
        // This provides basic tracking based on order meta and referrer data

        $sources = array(
            'direct' => 0,
            'organic' => 0,
            'referral' => 0,
            'social' => 0,
            'email' => 0,
            'paid' => 0,
            'other' => 0
        );

        // Get order data with source information (if tracked)
        $orders = $wpdb->get_results( $wpdb->prepare(
            "SELECT om.meta_value as source, COUNT(DISTINCT o.order_id) as count
            FROM {$wpdb->prefix}wc_order_stats o
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta om ON o.order_id = om.order_item_id
            WHERE o.status IN ('wc-completed', 'wc-processing')
            AND om.meta_key = '_traffic_source'
            AND o.date_created >= %s
            AND o.date_created <= %s
            GROUP BY om.meta_value",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Process orders by source
        foreach ( $orders as $order ) {
            $source = $this->categorize_traffic_source( $order->source );
            if ( isset( $sources[$source] ) ) {
                $sources[$source] += intval( $order->count );
            } else {
                $sources['other'] += intval( $order->count );
            }
        }

        // Get session-based tracking if available
        $table_name = $wpdb->prefix . 'wcar_tracking_events';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) == $table_name ) {
            $session_sources = $wpdb->get_results( $wpdb->prepare(
                "SELECT event_data, COUNT(DISTINCT session_id) as sessions
                FROM $table_name
                WHERE event_type = 'session_start'
                AND event_time >= %s
                AND event_time <= %s
                GROUP BY event_data",
                $start_date . ' 00:00:00',
                $end_date . ' 23:59:59'
            ) );

            foreach ( $session_sources as $session ) {
                $data = maybe_unserialize( $session->event_data );
                if ( isset( $data['referrer'] ) ) {
                    $source = $this->categorize_referrer( $data['referrer'] );
                    // Note: This is session data, not order data
                }
            }
        }

        // Calculate percentages
        $total = array_sum( $sources );
        $source_data = array();

        foreach ( $sources as $source => $count ) {
            $source_data[] = array(
                'source' => ucfirst( $source ),
                'count' => $count,
                'percentage' => $total > 0 ? round( ( $count / $total ) * 100, 2 ) : 0
            );
        }

        return array(
            'sources' => $source_data,
            'total' => $total,
            'note' => __( 'Full traffic source data requires Google Analytics integration', 'wc-advanced-reporting' )
        );
    }

    /**
     * Get sales by traffic source
     *
     * @param array $date_range Date range
     * @return array Sales data by source
     */
    public function get_sales_by_source( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $sales_by_source = array();

        // Get orders with UTM parameters or referrer data
        $orders = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                o.order_id,
                o.total_sales,
                o.num_items_sold,
                MAX(CASE WHEN om.meta_key = '_utm_source' THEN om.meta_value END) as utm_source,
                MAX(CASE WHEN om.meta_key = '_utm_medium' THEN om.meta_value END) as utm_medium,
                MAX(CASE WHEN om.meta_key = '_utm_campaign' THEN om.meta_value END) as utm_campaign,
                MAX(CASE WHEN om.meta_key = '_referrer' THEN om.meta_value END) as referrer
            FROM {$wpdb->prefix}wc_order_stats o
            LEFT JOIN {$wpdb->prefix}postmeta om ON o.order_id = om.post_id
            WHERE o.status IN ('wc-completed', 'wc-processing')
            AND o.date_created >= %s
            AND o.date_created <= %s
            AND om.meta_key IN ('_utm_source', '_utm_medium', '_utm_campaign', '_referrer')
            GROUP BY o.order_id",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        // Process orders and attribute to sources
        $source_totals = array();

        foreach ( $orders as $order ) {
            $source = $this->determine_order_source( $order );

            if ( ! isset( $source_totals[$source] ) ) {
                $source_totals[$source] = array(
                    'revenue' => 0,
                    'orders' => 0,
                    'items' => 0
                );
            }

            $source_totals[$source]['revenue'] += floatval( $order->total_sales );
            $source_totals[$source]['orders']++;
            $source_totals[$source]['items'] += intval( $order->num_items_sold );
        }

        // Calculate conversion rates and AOV
        foreach ( $source_totals as $source => $data ) {
            $sales_by_source[] = array(
                'source' => $source,
                'revenue' => wc_price( $data['revenue'] ),
                'revenue_raw' => $data['revenue'],
                'orders' => $data['orders'],
                'items' => $data['items'],
                'aov' => $data['orders'] > 0 ? wc_price( $data['revenue'] / $data['orders'] ) : wc_price( 0 )
            );
        }

        // Sort by revenue
        usort( $sales_by_source, function( $a, $b ) {
            return $b['revenue_raw'] - $a['revenue_raw'];
        });

        return $sales_by_source;
    }

    /**
     * Get coupon performance metrics
     *
     * @param array $date_range Date range
     * @return array Coupon performance data
     */
    public function get_coupon_performance( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        // Get coupon usage data
        $coupons = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                c.coupon_id,
                p.post_title as coupon_code,
                COUNT(DISTINCT c.order_id) as usage_count,
                SUM(c.discount_amount) as total_discount,
                SUM(os.total_sales) as total_revenue
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            INNER JOIN {$wpdb->posts} p ON c.coupon_id = p.ID
            WHERE os.status IN ('wc-completed', 'wc-processing')
            AND os.date_created >= %s
            AND os.date_created <= %s
            GROUP BY c.coupon_id
            ORDER BY usage_count DESC",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ) );

        $performance_data = array();

        foreach ( $coupons as $coupon ) {
            // Get coupon type
            $coupon_type = get_post_meta( $coupon->coupon_id, 'discount_type', true );

            $performance_data[] = array(
                'coupon_id' => $coupon->coupon_id,
                'coupon_code' => $coupon->coupon_code,
                'coupon_type' => $coupon_type,
                'usage_count' => intval( $coupon->usage_count ),
                'total_discount' => floatval( $coupon->total_discount ),
                'total_revenue' => floatval( $coupon->total_revenue ),
                'avg_order_value' => $coupon->usage_count > 0 ?
                    floatval( $coupon->total_revenue ) / intval( $coupon->usage_count ) : 0
            );
        }

        // Calculate summary metrics
        $total_discount = array_sum( array_column( $performance_data, 'total_discount' ) );
        $total_usage = array_sum( array_column( $performance_data, 'usage_count' ) );
        $total_revenue_with_coupons = array_sum( array_column( $performance_data, 'total_revenue' ) );

        return array(
            'coupons' => $performance_data,
            'summary' => array(
                'total_coupons_used' => count( $performance_data ),
                'total_usage_count' => $total_usage,
                'total_discount_given' => $total_discount,
                'total_revenue' => $total_revenue_with_coupons,
                'avg_discount_per_order' => $total_usage > 0 ? $total_discount / $total_usage : 0
            )
        );
    }

    /**
     * Get detailed coupon performance
     *
     * @param int   $coupon_id Coupon ID
     * @return array Detailed coupon metrics
     */
    public function get_coupon_details( $coupon_id ) {
        global $wpdb;

        $coupon_id = intval( $coupon_id );

        // Get coupon basic info
        $coupon = new WC_Coupon( $coupon_id );

        if ( ! $coupon->get_id() ) {
            return array( 'error' => __( 'Coupon not found', 'wc-advanced-reporting' ) );
        }

        // Get usage statistics
        $usage_stats = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT c.order_id) as total_uses,
                COUNT(DISTINCT os.customer_id) as unique_customers,
                SUM(c.discount_amount) as total_discount,
                SUM(os.total_sales) as total_revenue,
                AVG(os.total_sales) as avg_order_value,
                MIN(os.date_created) as first_use,
                MAX(os.date_created) as last_use
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE c.coupon_id = %d
            AND os.status IN ('wc-completed', 'wc-processing')",
            $coupon_id
        ) );

        // Get product performance with this coupon
        $product_stats = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                pl.product_id,
                p.post_title as product_name,
                SUM(pl.product_qty) as quantity_sold,
                SUM(pl.product_net_revenue) as revenue
            FROM {$wpdb->prefix}wc_order_product_lookup pl
            INNER JOIN {$wpdb->prefix}wc_order_coupon_lookup c ON pl.order_id = c.order_id
            INNER JOIN {$wpdb->posts} p ON pl.product_id = p.ID
            WHERE c.coupon_id = %d
            GROUP BY pl.product_id
            ORDER BY quantity_sold DESC
            LIMIT 10",
            $coupon_id
        ) );

        // Get customer segments using this coupon
        $customer_segments = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                CASE
                    WHEN os.new_customer = 1 THEN 'new_customer'
                    ELSE 'returning_customer'
                END as customer_type,
                COUNT(*) as count
            FROM {$wpdb->prefix}wc_order_coupon_lookup c
            INNER JOIN {$wpdb->prefix}wc_order_stats os ON c.order_id = os.order_id
            WHERE c.coupon_id = %d
            AND os.status IN ('wc-completed', 'wc-processing')
            GROUP BY customer_type",
            $coupon_id
        ) );

        return array(
            'coupon_info' => array(
                'code' => $coupon->get_code(),
                'description' => $coupon->get_description(),
                'type' => $coupon->get_discount_type(),
                'amount' => $coupon->get_amount(),
                'usage_limit' => $coupon->get_usage_limit(),
                'usage_limit_per_user' => $coupon->get_usage_limit_per_user(),
                'expiry_date' => $coupon->get_date_expires() ? $coupon->get_date_expires()->format( 'Y-m-d' ) : null
            ),
            'usage_stats' => array(
                'total_uses' => intval( $usage_stats->total_uses ),
                'unique_customers' => intval( $usage_stats->unique_customers ),
                'total_discount' => floatval( $usage_stats->total_discount ),
                'total_revenue' => floatval( $usage_stats->total_revenue ),
                'avg_order_value' => floatval( $usage_stats->avg_order_value ),
                'first_use' => $usage_stats->first_use,
                'last_use' => $usage_stats->last_use
            ),
            'top_products' => $product_stats,
            'customer_segments' => $customer_segments
        );
    }

    /**
     * Get top referrers
     *
     * @param array $date_range Date range
     * @return array Top referring domains
     */
    public function get_top_referrers( $date_range ) {
        global $wpdb;

        $start_date = sanitize_text_field( $date_range['start'] );
        $end_date = sanitize_text_field( $date_range['end'] );

        $referrers = array();

        // Get referrer data from tracking events if available
        $table_name = $wpdb->prefix . 'wcar_tracking_events';

        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) == $table_name ) {
            $referrer_data = $wpdb->get_results( $wpdb->prepare(
                "SELECT event_data, COUNT(*) as count
                FROM $table_name
                WHERE event_type = 'session_start'
                AND event_time >= %s
                AND event_time <= %s
                AND event_data LIKE '%referrer%'
                GROUP BY event_data",
                $start_date . ' 00:00:00',
                $end_date . ' 23:59:59'
            ) );

            foreach ( $referrer_data as $data ) {
                $event_data = maybe_unserialize( $data->event_data );
                if ( isset( $event_data['referrer'] ) && ! empty( $event_data['referrer'] ) ) {
                    $domain = $this->extract_domain( $event_data['referrer'] );
                    if ( ! isset( $referrers[$domain] ) ) {
                        $referrers[$domain] = 0;
                    }
                    $referrers[$domain] += intval( $data->count );
                }
            }
        }

        // Sort by count
        arsort( $referrers );

        // Format for output
        $top_referrers = array();
        $count = 0;
        foreach ( $referrers as $domain => $visits ) {
            if ( $count >= 20 ) break; // Limit to top 20

            $top_referrers[] = array(
                'domain' => $domain,
                'visits' => $visits,
                'type' => $this->categorize_referrer( $domain )
            );
            $count++;
        }

        return $top_referrers;
    }

    /**
     * Categorize traffic source
     */
    private function categorize_traffic_source( $source ) {
        if ( empty( $source ) ) {
            return 'direct';
        }

        $source = strtolower( $source );

        // Social media patterns
        $social_patterns = array( 'facebook', 'twitter', 'instagram', 'linkedin', 'pinterest', 'youtube', 'tiktok' );
        foreach ( $social_patterns as $pattern ) {
            if ( strpos( $source, $pattern ) !== false ) {
                return 'social';
            }
        }

        // Search engines
        $search_patterns = array( 'google', 'bing', 'yahoo', 'duckduckgo', 'baidu' );
        foreach ( $search_patterns as $pattern ) {
            if ( strpos( $source, $pattern ) !== false ) {
                return 'organic';
            }
        }

        // Email
        if ( strpos( $source, 'email' ) !== false || strpos( $source, 'newsletter' ) !== false ) {
            return 'email';
        }

        // Paid
        if ( strpos( $source, 'cpc' ) !== false || strpos( $source, 'ppc' ) !== false || strpos( $source, 'ads' ) !== false ) {
            return 'paid';
        }

        return 'referral';
    }

    /**
     * Categorize referrer URL
     */
    private function categorize_referrer( $url ) {
        if ( empty( $url ) ) {
            return 'direct';
        }

        $domain = $this->extract_domain( $url );
        return $this->categorize_traffic_source( $domain );
    }

    /**
     * Extract domain from URL
     */
    private function extract_domain( $url ) {
        $parsed = parse_url( $url );
        return isset( $parsed['host'] ) ? $parsed['host'] : $url;
    }

    /**
     * Determine order source from UTM and referrer data
     */
    private function determine_order_source( $order ) {
        if ( ! empty( $order->utm_source ) ) {
            return $order->utm_source;
        }

        if ( ! empty( $order->utm_medium ) ) {
            return $order->utm_medium;
        }

        if ( ! empty( $order->referrer ) ) {
            return $this->categorize_referrer( $order->referrer );
        }

        return 'direct';
    }
}