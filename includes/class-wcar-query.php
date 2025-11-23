<?php
/**
 * Query Class
 *
 * Optimized query methods for report data retrieval
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Query
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCAR_Query class
 */
class WCAR_Query {

	/**
	 * Default query limit
	 *
	 * @var int
	 */
	private static $default_limit = 100;

	/**
	 * Maximum query limit
	 *
	 * @var int
	 */
	private static $max_limit = 10000;

	/**
	 * Get sales data
	 *
	 * @param array $args Query arguments
	 * @return array Sales data
	 */
	public static function get_sales_data( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'date_from'      => date( 'Y-m-d', strtotime( '-30 days' ) ),
			'date_to'        => date( 'Y-m-d' ),
			'group_by'       => 'day',
			'order_status'   => array( 'wc-completed', 'wc-processing' ),
			'customer_type'  => '',
			'payment_method' => '',
			'country'        => '',
			'state'          => '',
			'limit'          => self::$default_limit,
			'offset'         => 0,
			'orderby'        => 'date_created',
			'order'          => 'DESC',
			'cache'          => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'sales_data_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Build query
		$select = "SELECT ";
		$from = " FROM {$wpdb->prefix}wcar_order_stats";
		$where = " WHERE 1=1";
		$group = "";
		$order = "";
		$limit = "";

		// Date grouping
		switch ( $args['group_by'] ) {
			case 'day':
				$select .= "date_created,
					COUNT(*) as orders_count,
					SUM(order_total) as total_sales,
					SUM(order_net) as net_sales,
					SUM(order_tax) as total_tax,
					SUM(order_shipping) as total_shipping,
					SUM(order_discount) as total_discount,
					SUM(order_refund) as total_refunds,
					SUM(items_count) as total_items,
					COUNT(DISTINCT customer_id) as customers_count";
				$group = " GROUP BY date_created";
				break;

			case 'week':
				$select .= "YEARWEEK(date_created) as period,
					MIN(date_created) as date_start,
					MAX(date_created) as date_end,
					COUNT(*) as orders_count,
					SUM(order_total) as total_sales,
					SUM(order_net) as net_sales,
					SUM(order_tax) as total_tax,
					SUM(order_shipping) as total_shipping,
					SUM(order_discount) as total_discount,
					SUM(order_refund) as total_refunds,
					SUM(items_count) as total_items,
					COUNT(DISTINCT customer_id) as customers_count";
				$group = " GROUP BY YEARWEEK(date_created)";
				break;

			case 'month':
				$select .= "DATE_FORMAT(date_created, '%Y-%m') as period,
					MIN(date_created) as date_start,
					MAX(date_created) as date_end,
					COUNT(*) as orders_count,
					SUM(order_total) as total_sales,
					SUM(order_net) as net_sales,
					SUM(order_tax) as total_tax,
					SUM(order_shipping) as total_shipping,
					SUM(order_discount) as total_discount,
					SUM(order_refund) as total_refunds,
					SUM(items_count) as total_items,
					COUNT(DISTINCT customer_id) as customers_count";
				$group = " GROUP BY DATE_FORMAT(date_created, '%Y-%m')";
				break;

			case 'year':
				$select .= "YEAR(date_created) as period,
					MIN(date_created) as date_start,
					MAX(date_created) as date_end,
					COUNT(*) as orders_count,
					SUM(order_total) as total_sales,
					SUM(order_net) as net_sales,
					SUM(order_tax) as total_tax,
					SUM(order_shipping) as total_shipping,
					SUM(order_discount) as total_discount,
					SUM(order_refund) as total_refunds,
					SUM(items_count) as total_items,
					COUNT(DISTINCT customer_id) as customers_count";
				$group = " GROUP BY YEAR(date_created)";
				break;

			default:
				$select .= "*";
		}

		// Date filters
		if ( $args['date_from'] ) {
			$where .= $wpdb->prepare( " AND date_created >= %s", $args['date_from'] );
		}

		if ( $args['date_to'] ) {
			$where .= $wpdb->prepare( " AND date_created <= %s", $args['date_to'] );
		}

		// Status filter
		if ( ! empty( $args['order_status'] ) ) {
			$statuses = array_map( array( $wpdb, 'prepare' ), array_fill( 0, count( $args['order_status'] ), '%s' ), $args['order_status'] );
			$where .= " AND order_status IN (" . implode( ',', $statuses ) . ")";
		}

		// Customer type filter
		if ( $args['customer_type'] ) {
			$where .= $wpdb->prepare( " AND customer_type = %s", $args['customer_type'] );
		}

		// Payment method filter
		if ( $args['payment_method'] ) {
			$where .= $wpdb->prepare( " AND payment_method = %s", $args['payment_method'] );
		}

		// Country filter
		if ( $args['country'] ) {
			$where .= $wpdb->prepare( " AND billing_country = %s", $args['country'] );
		}

		// State filter
		if ( $args['state'] ) {
			$where .= $wpdb->prepare( " AND billing_state = %s", $args['state'] );
		}

		// Ordering
		$order = " ORDER BY " . esc_sql( $args['orderby'] ) . " " . esc_sql( $args['order'] );

		// Limit
		$limit = $wpdb->prepare( " LIMIT %d, %d", $args['offset'], min( $args['limit'], self::$max_limit ) );

		// Execute query
		$query = $select . $from . $where . $group . $order . $limit;
		$results = $wpdb->get_results( $query ); // phpcs:ignore

		// Get totals
		$totals_query = "SELECT
			COUNT(DISTINCT order_id) as total_orders,
			SUM(order_total) as total_sales,
			SUM(order_net) as total_net,
			AVG(order_total) as average_order_value
			" . $from . $where;

		$totals = $wpdb->get_row( $totals_query ); // phpcs:ignore

		$data = array(
			'data'   => $results,
			'totals' => $totals,
		);

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $data, HOUR_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Get product performance data
	 *
	 * @param array $args Query arguments
	 * @return array Product performance data
	 */
	public static function get_product_performance( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'date_from'    => date( 'Y-m-d', strtotime( '-30 days' ) ),
			'date_to'      => date( 'Y-m-d' ),
			'product_ids'  => array(),
			'category_ids' => array(),
			'limit'        => self::$default_limit,
			'offset'       => 0,
			'orderby'      => 'quantity_sold',
			'order'        => 'DESC',
			'include_variations' => false,
			'cache'        => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'product_performance_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Build query
		$select = "SELECT
			product_id,
			product_name,
			sku,
			SUM(quantity_sold) as total_quantity,
			SUM(gross_revenue) as total_revenue,
			SUM(net_revenue) as total_net_revenue,
			SUM(total_discount) as total_discounts,
			SUM(total_refunds) as total_refunds,
			SUM(total_refunded_quantity) as refunded_quantity,
			SUM(orders_count) as total_orders,
			AVG(gross_revenue / NULLIF(quantity_sold, 0)) as average_price";

		if ( $args['include_variations'] ) {
			$select .= ", variation_id";
		}

		$from = " FROM {$wpdb->prefix}wcar_product_stats";
		$where = " WHERE 1=1";

		// Date filters
		if ( $args['date_from'] ) {
			$where .= $wpdb->prepare( " AND date_created >= %s", $args['date_from'] );
		}

		if ( $args['date_to'] ) {
			$where .= $wpdb->prepare( " AND date_created <= %s", $args['date_to'] );
		}

		// Product filter
		if ( ! empty( $args['product_ids'] ) ) {
			$product_ids = array_map( 'intval', $args['product_ids'] );
			$where .= " AND product_id IN (" . implode( ',', $product_ids ) . ")";
		}

		// Category filter
		if ( ! empty( $args['category_ids'] ) ) {
			$category_conditions = array();
			foreach ( $args['category_ids'] as $cat_id ) {
				$category_conditions[] = $wpdb->prepare( "FIND_IN_SET(%d, category_ids)", $cat_id );
			}
			$where .= " AND (" . implode( ' OR ', $category_conditions ) . ")";
		}

		// Grouping
		$group = " GROUP BY product_id";
		if ( $args['include_variations'] ) {
			$group .= ", variation_id";
		}

		// Ordering
		$order = " ORDER BY " . esc_sql( $args['orderby'] ) . " " . esc_sql( $args['order'] );

		// Limit
		$limit = $wpdb->prepare( " LIMIT %d, %d", $args['offset'], min( $args['limit'], self::$max_limit ) );

		// Execute query
		$query = $select . $from . $where . $group . $order . $limit;
		$results = $wpdb->get_results( $query ); // phpcs:ignore

		// Add additional product data
		foreach ( $results as &$product ) {
			// Calculate profit if costs are available
			$cost = WCAR_Data_Store::get_product_cost( $product->product_id );
			if ( $cost ) {
				$product->total_cost = $cost * $product->total_quantity;
				$product->total_profit = $product->total_net_revenue - $product->total_cost;
				$product->profit_margin = $product->total_net_revenue > 0 ? ( $product->total_profit / $product->total_net_revenue ) * 100 : 0;
			}

			// Add stock info
			$wc_product = wc_get_product( $product->product_id );
			if ( $wc_product ) {
				$product->current_stock = $wc_product->get_stock_quantity();
				$product->stock_status = $wc_product->get_stock_status();
			}
		}

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $results, HOUR_IN_SECONDS );
		}

		return $results;
	}

	/**
	 * Get customer analytics data
	 *
	 * @param array $args Query arguments
	 * @return array Customer analytics data
	 */
	public static function get_customer_analytics( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'segment'       => '',
			'country'       => '',
			'min_orders'    => 0,
			'min_spent'     => 0,
			'rfm_score'     => '',
			'limit'         => self::$default_limit,
			'offset'        => 0,
			'orderby'       => 'lifetime_value',
			'order'         => 'DESC',
			'cache'         => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'customer_analytics_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Build query
		$select = "SELECT * ";
		$from = " FROM {$wpdb->prefix}wcar_customer_stats";
		$where = " WHERE 1=1";

		// Segment filter
		if ( $args['segment'] ) {
			$where .= $wpdb->prepare( " AND customer_segment = %s", $args['segment'] );
		}

		// Country filter
		if ( $args['country'] ) {
			$where .= $wpdb->prepare( " AND billing_country = %s", $args['country'] );
		}

		// Min orders filter
		if ( $args['min_orders'] > 0 ) {
			$where .= $wpdb->prepare( " AND total_orders >= %d", $args['min_orders'] );
		}

		// Min spent filter
		if ( $args['min_spent'] > 0 ) {
			$where .= $wpdb->prepare( " AND total_spent >= %f", $args['min_spent'] );
		}

		// RFM score filter
		if ( $args['rfm_score'] ) {
			$where .= $wpdb->prepare( " AND rfm_score = %s", $args['rfm_score'] );
		}

		// Ordering
		$order = " ORDER BY " . esc_sql( $args['orderby'] ) . " " . esc_sql( $args['order'] );

		// Limit
		$limit = $wpdb->prepare( " LIMIT %d, %d", $args['offset'], min( $args['limit'], self::$max_limit ) );

		// Execute query
		$query = $select . $from . $where . $order . $limit;
		$customers = $wpdb->get_results( $query ); // phpcs:ignore

		// Get segment distribution
		$segments_query = "SELECT
			customer_segment,
			COUNT(*) as count,
			AVG(lifetime_value) as avg_ltv,
			AVG(total_orders) as avg_orders,
			AVG(average_order_value) as avg_aov
			FROM {$wpdb->prefix}wcar_customer_stats
			GROUP BY customer_segment";

		$segments = $wpdb->get_results( $segments_query ); // phpcs:ignore

		// Get totals
		$totals_query = "SELECT
			COUNT(*) as total_customers,
			SUM(lifetime_value) as total_ltv,
			AVG(lifetime_value) as average_ltv,
			AVG(total_orders) as average_orders,
			AVG(average_order_value) as average_aov
			" . $from . $where;

		$totals = $wpdb->get_row( $totals_query ); // phpcs:ignore

		$data = array(
			'customers' => $customers,
			'segments'  => $segments,
			'totals'    => $totals,
		);

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $data, HOUR_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Get inventory analytics
	 *
	 * @param array $args Query arguments
	 * @return array Inventory data
	 */
	public static function get_inventory_analytics( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'stock_status'  => '',
			'min_stock'     => null,
			'max_stock'     => null,
			'category_ids'  => array(),
			'limit'         => self::$default_limit,
			'offset'        => 0,
			'orderby'       => 'stock_quantity',
			'order'         => 'ASC',
			'cache'         => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'inventory_analytics_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Build query - get latest stats for each product
		$select = "SELECT
			p1.product_id,
			p1.product_name,
			p1.sku,
			p1.stock_quantity,
			p1.stock_status,
			SUM(p2.quantity_sold) as last_30_days_sold,
			AVG(p2.quantity_sold) as daily_average_sold";

		$from = " FROM {$wpdb->prefix}wcar_product_stats p1";
		$join = " LEFT JOIN {$wpdb->prefix}wcar_product_stats p2
			ON p1.product_id = p2.product_id
			AND p2.date_created >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
		$where = " WHERE p1.date_created = (
			SELECT MAX(date_created)
			FROM {$wpdb->prefix}wcar_product_stats
			WHERE product_id = p1.product_id
		)";

		// Stock status filter
		if ( $args['stock_status'] ) {
			$where .= $wpdb->prepare( " AND p1.stock_status = %s", $args['stock_status'] );
		}

		// Min stock filter
		if ( null !== $args['min_stock'] ) {
			$where .= $wpdb->prepare( " AND p1.stock_quantity >= %d", $args['min_stock'] );
		}

		// Max stock filter
		if ( null !== $args['max_stock'] ) {
			$where .= $wpdb->prepare( " AND p1.stock_quantity <= %d", $args['max_stock'] );
		}

		// Category filter
		if ( ! empty( $args['category_ids'] ) ) {
			$category_conditions = array();
			foreach ( $args['category_ids'] as $cat_id ) {
				$category_conditions[] = $wpdb->prepare( "FIND_IN_SET(%d, p1.category_ids)", $cat_id );
			}
			$where .= " AND (" . implode( ' OR ', $category_conditions ) . ")";
		}

		// Grouping
		$group = " GROUP BY p1.product_id";

		// Ordering
		$order = " ORDER BY " . esc_sql( $args['orderby'] ) . " " . esc_sql( $args['order'] );

		// Limit
		$limit = $wpdb->prepare( " LIMIT %d, %d", $args['offset'], min( $args['limit'], self::$max_limit ) );

		// Execute query
		$query = $select . $from . $join . $where . $group . $order . $limit;
		$results = $wpdb->get_results( $query ); // phpcs:ignore

		// Calculate additional metrics
		foreach ( $results as &$product ) {
			// Calculate days of stock
			if ( $product->daily_average_sold > 0 && $product->stock_quantity !== null ) {
				$product->days_of_stock = round( $product->stock_quantity / $product->daily_average_sold );
			} else {
				$product->days_of_stock = null;
			}

			// Get product cost
			$cost = WCAR_Data_Store::get_product_cost( $product->product_id );
			if ( $cost && $product->stock_quantity !== null ) {
				$product->stock_value = $cost * $product->stock_quantity;
			}
		}

		// Get totals
		$totals_query = "SELECT
			COUNT(DISTINCT product_id) as total_products,
			SUM(stock_quantity) as total_stock,
			COUNT(CASE WHEN stock_status = 'instock' THEN 1 END) as in_stock_count,
			COUNT(CASE WHEN stock_status = 'outofstock' THEN 1 END) as out_of_stock_count
			FROM {$wpdb->prefix}wcar_product_stats
			WHERE date_created = (
				SELECT MAX(date_created)
				FROM {$wpdb->prefix}wcar_product_stats
			)";

		$totals = $wpdb->get_row( $totals_query ); // phpcs:ignore

		$data = array(
			'products' => $results,
			'totals'   => $totals,
		);

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $data, HOUR_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Get comparison data
	 *
	 * @param array $args Query arguments
	 * @return array Comparison data
	 */
	public static function get_comparison_data( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'metric'         => 'sales',
			'current_from'   => date( 'Y-m-d', strtotime( '-30 days' ) ),
			'current_to'     => date( 'Y-m-d' ),
			'previous_from'  => date( 'Y-m-d', strtotime( '-60 days' ) ),
			'previous_to'    => date( 'Y-m-d', strtotime( '-31 days' ) ),
			'cache'          => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'comparison_data_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Get current period data
		$current_query = $wpdb->prepare(
			"SELECT
				COUNT(*) as orders_count,
				SUM(order_total) as total_sales,
				SUM(order_net) as net_sales,
				AVG(order_total) as average_order_value,
				COUNT(DISTINCT customer_id) as customers_count
			FROM {$wpdb->prefix}wcar_order_stats
			WHERE date_created BETWEEN %s AND %s
			AND order_status IN ('wc-completed', 'wc-processing')",
			$args['current_from'],
			$args['current_to']
		);

		$current = $wpdb->get_row( $current_query ); // phpcs:ignore

		// Get previous period data
		$previous_query = $wpdb->prepare(
			"SELECT
				COUNT(*) as orders_count,
				SUM(order_total) as total_sales,
				SUM(order_net) as net_sales,
				AVG(order_total) as average_order_value,
				COUNT(DISTINCT customer_id) as customers_count
			FROM {$wpdb->prefix}wcar_order_stats
			WHERE date_created BETWEEN %s AND %s
			AND order_status IN ('wc-completed', 'wc-processing')",
			$args['previous_from'],
			$args['previous_to']
		);

		$previous = $wpdb->get_row( $previous_query ); // phpcs:ignore

		// Calculate changes
		$data = array(
			'current'  => $current,
			'previous' => $previous,
			'change'   => array(),
			'percentage' => array(),
		);

		$metrics = array( 'orders_count', 'total_sales', 'net_sales', 'average_order_value', 'customers_count' );

		foreach ( $metrics as $metric ) {
			$current_value = $current->$metric ?? 0;
			$previous_value = $previous->$metric ?? 0;

			$data['change'][ $metric ] = $current_value - $previous_value;

			if ( $previous_value > 0 ) {
				$data['percentage'][ $metric ] = round( ( ( $current_value - $previous_value ) / $previous_value ) * 100, 2 );
			} else {
				$data['percentage'][ $metric ] = $current_value > 0 ? 100 : 0;
			}
		}

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $data, HOUR_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Get top performers
	 *
	 * @param string $type Type of top performers (products, customers, countries)
	 * @param array  $args Query arguments
	 * @return array Top performers data
	 */
	public static function get_top_performers( $type = 'products', $args = array() ) {
		global $wpdb;

		$defaults = array(
			'date_from' => date( 'Y-m-d', strtotime( '-30 days' ) ),
			'date_to'   => date( 'Y-m-d' ),
			'limit'     => 10,
			'metric'    => 'revenue',
			'cache'     => true,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'top_' . $type . '_' . md5( serialize( $args ) );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$results = array();

		switch ( $type ) {
			case 'products':
				$metric_column = $args['metric'] === 'quantity' ? 'SUM(quantity_sold)' : 'SUM(net_revenue)';
				$query = $wpdb->prepare(
					"SELECT
						product_id,
						product_name,
						sku,
						SUM(quantity_sold) as total_quantity,
						SUM(net_revenue) as total_revenue,
						{$metric_column} as metric_value
					FROM {$wpdb->prefix}wcar_product_stats
					WHERE date_created BETWEEN %s AND %s
					GROUP BY product_id
					ORDER BY metric_value DESC
					LIMIT %d",
					$args['date_from'],
					$args['date_to'],
					$args['limit']
				);
				$results = $wpdb->get_results( $query ); // phpcs:ignore
				break;

			case 'customers':
				$query = $wpdb->prepare(
					"SELECT
						customer_id,
						customer_email,
						customer_name,
						total_orders,
						lifetime_value,
						average_order_value,
						customer_segment
					FROM {$wpdb->prefix}wcar_customer_stats
					ORDER BY lifetime_value DESC
					LIMIT %d",
					$args['limit']
				);
				$results = $wpdb->get_results( $query ); // phpcs:ignore
				break;

			case 'countries':
				$query = $wpdb->prepare(
					"SELECT
						billing_country as country,
						COUNT(*) as orders_count,
						SUM(order_total) as total_sales,
						AVG(order_total) as average_order_value
					FROM {$wpdb->prefix}wcar_order_stats
					WHERE date_created BETWEEN %s AND %s
					AND order_status IN ('wc-completed', 'wc-processing')
					GROUP BY billing_country
					ORDER BY total_sales DESC
					LIMIT %d",
					$args['date_from'],
					$args['date_to'],
					$args['limit']
				);
				$results = $wpdb->get_results( $query ); // phpcs:ignore

				// Add country names
				foreach ( $results as &$row ) {
					$countries = WC()->countries->get_countries();
					$row->country_name = isset( $countries[ $row->country ] ) ? $countries[ $row->country ] : $row->country;
				}
				break;

			case 'categories':
				// Complex query for categories
				$query = $wpdb->prepare(
					"SELECT
						category_id,
						COUNT(DISTINCT product_id) as products_count,
						SUM(quantity_sold) as total_quantity,
						SUM(net_revenue) as total_revenue
					FROM (
						SELECT
							product_id,
							SUBSTRING_INDEX(SUBSTRING_INDEX(category_ids, ',', numbers.n), ',', -1) as category_id,
							quantity_sold,
							net_revenue
						FROM {$wpdb->prefix}wcar_product_stats
						CROSS JOIN (
							SELECT 1 n UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL
							SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL
							SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10
						) numbers
						WHERE date_created BETWEEN %s AND %s
						AND CHAR_LENGTH(category_ids) - CHAR_LENGTH(REPLACE(category_ids, ',', '')) >= numbers.n - 1
					) as cat_stats
					WHERE category_id != ''
					GROUP BY category_id
					ORDER BY total_revenue DESC
					LIMIT %d",
					$args['date_from'],
					$args['date_to'],
					$args['limit']
				);
				$results = $wpdb->get_results( $query ); // phpcs:ignore

				// Add category names
				foreach ( $results as &$row ) {
					$term = get_term( $row->category_id, 'product_cat' );
					$row->category_name = $term ? $term->name : 'Unknown';
				}
				break;
		}

		// Cache results
		if ( $args['cache'] ) {
			WCAR_Cache::set( $cache_key, $results, HOUR_IN_SECONDS );
		}

		return $results;
	}

	/**
	 * Execute raw query with caching
	 *
	 * @param string $query SQL query
	 * @param array  $args  Query arguments for caching
	 * @return mixed Query results
	 */
	public static function raw_query( $query, $args = array() ) {
		global $wpdb;

		$defaults = array(
			'cache'      => true,
			'cache_time' => HOUR_IN_SECONDS,
		);

		$args = wp_parse_args( $args, $defaults );

		// Generate cache key
		$cache_key = 'raw_query_' . md5( $query );

		// Check cache
		if ( $args['cache'] ) {
			$cached = WCAR_Cache::get( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		// Execute query
		$results = $wpdb->get_results( $query ); // phpcs:ignore

		// Cache results
		if ( $args['cache'] && ! empty( $results ) ) {
			WCAR_Cache::set( $cache_key, $results, $args['cache_time'] );
		}

		return $results;
	}

	/**
	 * Get query count for pagination
	 *
	 * @param string $table Table name
	 * @param array  $where Where conditions
	 * @return int Total count
	 */
	public static function get_count( $table, $where = array() ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wcar_' . $table;
		$where_clause = '';

		if ( ! empty( $where ) ) {
			$conditions = array();
			foreach ( $where as $column => $value ) {
				if ( is_array( $value ) ) {
					$placeholders = array_fill( 0, count( $value ), '%s' );
					$conditions[] = $wpdb->prepare( "{$column} IN (" . implode( ',', $placeholders ) . ")", $value );
				} else {
					$conditions[] = $wpdb->prepare( "{$column} = %s", $value );
				}
			}
			$where_clause = ' WHERE ' . implode( ' AND ', $conditions );
		}

		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name} {$where_clause}" ); // phpcs:ignore

		return intval( $count );
	}
}