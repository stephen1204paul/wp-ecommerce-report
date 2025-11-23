<?php
/**
 * Data Store Class
 *
 * Handles CRUD operations for all custom tables
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage DataStore
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCAR_Data_Store class
 */
class WCAR_Data_Store {

	/**
	 * Insert order stats
	 *
	 * @param array $data Order stats data
	 * @return int|false Insert ID or false on failure
	 */
	public static function insert_order_stats( $data ) {
		global $wpdb;

		$defaults = array(
			'date_created'    => current_time( 'mysql' ),
			'order_total'     => 0,
			'order_subtotal'  => 0,
			'order_tax'       => 0,
			'order_shipping'  => 0,
			'order_discount'  => 0,
			'order_refund'    => 0,
			'order_net'       => 0,
			'customer_id'     => 0,
			'customer_type'   => 'guest',
			'items_count'     => 0,
		);

		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$wpdb->prefix . 'wcar_order_stats',
			$data,
			array(
				'%s', // date_created
				'%d', // order_id
				'%f', // order_total
				'%f', // order_subtotal
				'%f', // order_tax
				'%f', // order_shipping
				'%f', // order_discount
				'%f', // order_refund
				'%f', // order_net
				'%s', // order_status
				'%d', // customer_id
				'%s', // customer_type
				'%s', // payment_method
				'%s', // shipping_method
				'%s', // billing_country
				'%s', // billing_state
				'%d', // items_count
				'%s', // created_via
				'%d', // parent_order_id
				'%s', // date_completed
				'%s', // date_paid
			)
		);

		if ( $result ) {
			wp_cache_delete( 'order_stats_' . $data['order_id'], 'wcar' );
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Update order stats
	 *
	 * @param int   $order_id Order ID
	 * @param array $data     Data to update
	 * @return bool Success or failure
	 */
	public static function update_order_stats( $order_id, $data ) {
		global $wpdb;

		$result = $wpdb->update(
			$wpdb->prefix . 'wcar_order_stats',
			$data,
			array( 'order_id' => $order_id ),
			null,
			array( '%d' )
		);

		if ( false !== $result ) {
			wp_cache_delete( 'order_stats_' . $order_id, 'wcar' );
			return true;
		}

		return false;
	}

	/**
	 * Get order stats
	 *
	 * @param int $order_id Order ID
	 * @return object|null Order stats object or null
	 */
	public static function get_order_stats( $order_id ) {
		global $wpdb;

		$cache_key = 'order_stats_' . $order_id;
		$stats = wp_cache_get( $cache_key, 'wcar' );

		if ( false === $stats ) {
			$stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}wcar_order_stats WHERE order_id = %d",
					$order_id
				)
			);

			if ( $stats ) {
				wp_cache_set( $cache_key, $stats, 'wcar', 3600 );
			}
		}

		return $stats;
	}

	/**
	 * Delete order stats
	 *
	 * @param int $order_id Order ID
	 * @return bool Success or failure
	 */
	public static function delete_order_stats( $order_id ) {
		global $wpdb;

		$result = $wpdb->delete(
			$wpdb->prefix . 'wcar_order_stats',
			array( 'order_id' => $order_id ),
			array( '%d' )
		);

		if ( $result ) {
			wp_cache_delete( 'order_stats_' . $order_id, 'wcar' );
			return true;
		}

		return false;
	}

	/**
	 * Bulk insert order stats
	 *
	 * @param array $data_array Array of order stats data
	 * @return int Number of rows inserted
	 */
	public static function bulk_insert_order_stats( $data_array ) {
		global $wpdb;

		if ( empty( $data_array ) ) {
			return 0;
		}

		$values = array();
		$place_holders = array();

		foreach ( $data_array as $data ) {
			$place_holders[] = "(%s, %d, %f, %f, %f, %f, %f, %f, %f, %s, %d, %s, %s, %s, %s, %s, %d, %s, %d, %s, %s)";

			array_push(
				$values,
				$data['date_created'],
				$data['order_id'],
				$data['order_total'],
				$data['order_subtotal'],
				$data['order_tax'],
				$data['order_shipping'],
				$data['order_discount'],
				$data['order_refund'],
				$data['order_net'],
				$data['order_status'],
				$data['customer_id'],
				$data['customer_type'],
				$data['payment_method'],
				$data['shipping_method'],
				$data['billing_country'],
				$data['billing_state'],
				$data['items_count'],
				$data['created_via'],
				$data['parent_order_id'],
				$data['date_completed'],
				$data['date_paid']
			);
		}

		$query = "INSERT INTO {$wpdb->prefix}wcar_order_stats
			(date_created, order_id, order_total, order_subtotal, order_tax, order_shipping,
			order_discount, order_refund, order_net, order_status, customer_id, customer_type,
			payment_method, shipping_method, billing_country, billing_state, items_count,
			created_via, parent_order_id, date_completed, date_paid)
			VALUES " . implode( ', ', $place_holders );

		$result = $wpdb->query( $wpdb->prepare( $query, $values ) ); // phpcs:ignore

		// Clear related caches
		wp_cache_flush();

		return $result;
	}

	/**
	 * Insert product stats
	 *
	 * @param array $data Product stats data
	 * @return int|false Insert ID or false on failure
	 */
	public static function insert_product_stats( $data ) {
		global $wpdb;

		$defaults = array(
			'date_created'            => current_time( 'mysql' ),
			'variation_id'            => 0,
			'quantity_sold'           => 0,
			'gross_revenue'           => 0,
			'net_revenue'             => 0,
			'total_discount'          => 0,
			'total_tax'               => 0,
			'total_shipping'          => 0,
			'total_refunds'           => 0,
			'total_refunded_quantity' => 0,
			'orders_count'            => 0,
		);

		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$wpdb->prefix . 'wcar_product_stats',
			$data,
			array(
				'%s', // date_created
				'%d', // product_id
				'%d', // variation_id
				'%s', // product_name
				'%s', // sku
				'%d', // quantity_sold
				'%f', // gross_revenue
				'%f', // net_revenue
				'%f', // total_discount
				'%f', // total_tax
				'%f', // total_shipping
				'%f', // total_refunds
				'%d', // total_refunded_quantity
				'%d', // orders_count
				'%d', // stock_quantity
				'%s', // stock_status
				'%s', // category_ids
				'%s', // tag_ids
			)
		);

		if ( $result ) {
			self::clear_product_cache( $data['product_id'] );
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Update product stats
	 *
	 * @param int   $product_id Product ID
	 * @param array $data       Data to update
	 * @return bool Success or failure
	 */
	public static function update_product_stats( $product_id, $data ) {
		global $wpdb;

		$result = $wpdb->update(
			$wpdb->prefix . 'wcar_product_stats',
			$data,
			array( 'product_id' => $product_id ),
			null,
			array( '%d' )
		);

		if ( false !== $result ) {
			self::clear_product_cache( $product_id );
			return true;
		}

		return false;
	}

	/**
	 * Get product stats
	 *
	 * @param int    $product_id Product ID
	 * @param string $date_from  Date from
	 * @param string $date_to    Date to
	 * @return array Product stats
	 */
	public static function get_product_stats( $product_id, $date_from = null, $date_to = null ) {
		global $wpdb;

		$cache_key = 'product_stats_' . $product_id . '_' . md5( $date_from . $date_to );
		$stats = wp_cache_get( $cache_key, 'wcar' );

		if ( false === $stats ) {
			$query = "SELECT
				SUM(quantity_sold) as total_quantity,
				SUM(gross_revenue) as total_gross,
				SUM(net_revenue) as total_net,
				SUM(orders_count) as total_orders
				FROM {$wpdb->prefix}wcar_product_stats
				WHERE product_id = %d";

			$params = array( $product_id );

			if ( $date_from ) {
				$query .= ' AND date_created >= %s';
				$params[] = $date_from;
			}

			if ( $date_to ) {
				$query .= ' AND date_created <= %s';
				$params[] = $date_to;
			}

			$stats = $wpdb->get_row( $wpdb->prepare( $query, $params ) ); // phpcs:ignore

			if ( $stats ) {
				wp_cache_set( $cache_key, $stats, 'wcar', 3600 );
			}
		}

		return $stats;
	}

	/**
	 * Bulk insert product stats
	 *
	 * @param array $data_array Array of product stats data
	 * @return int Number of rows inserted
	 */
	public static function bulk_insert_product_stats( $data_array ) {
		global $wpdb;

		if ( empty( $data_array ) ) {
			return 0;
		}

		$values = array();
		$place_holders = array();

		foreach ( $data_array as $data ) {
			$place_holders[] = "(%s, %d, %d, %s, %s, %d, %f, %f, %f, %f, %f, %f, %d, %d, %d, %s, %s, %s)";

			array_push(
				$values,
				$data['date_created'],
				$data['product_id'],
				$data['variation_id'],
				$data['product_name'],
				$data['sku'],
				$data['quantity_sold'],
				$data['gross_revenue'],
				$data['net_revenue'],
				$data['total_discount'],
				$data['total_tax'],
				$data['total_shipping'],
				$data['total_refunds'],
				$data['total_refunded_quantity'],
				$data['orders_count'],
				$data['stock_quantity'],
				$data['stock_status'],
				$data['category_ids'],
				$data['tag_ids']
			);
		}

		$query = "INSERT INTO {$wpdb->prefix}wcar_product_stats
			(date_created, product_id, variation_id, product_name, sku, quantity_sold,
			gross_revenue, net_revenue, total_discount, total_tax, total_shipping,
			total_refunds, total_refunded_quantity, orders_count, stock_quantity,
			stock_status, category_ids, tag_ids)
			VALUES " . implode( ', ', $place_holders );

		$result = $wpdb->query( $wpdb->prepare( $query, $values ) ); // phpcs:ignore

		// Clear related caches
		wp_cache_flush();

		return $result;
	}

	/**
	 * Insert or update customer stats
	 *
	 * @param array $data Customer stats data
	 * @return bool Success or failure
	 */
	public static function upsert_customer_stats( $data ) {
		global $wpdb;

		$customer_id = $data['customer_id'];

		// Check if customer exists
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}wcar_customer_stats WHERE customer_id = %d",
				$customer_id
			)
		);

		if ( $exists ) {
			// Update existing
			$result = $wpdb->update(
				$wpdb->prefix . 'wcar_customer_stats',
				$data,
				array( 'customer_id' => $customer_id )
			);
		} else {
			// Insert new
			$result = $wpdb->insert(
				$wpdb->prefix . 'wcar_customer_stats',
				$data
			);
		}

		if ( false !== $result ) {
			wp_cache_delete( 'customer_stats_' . $customer_id, 'wcar' );
			return true;
		}

		return false;
	}

	/**
	 * Get customer stats
	 *
	 * @param int $customer_id Customer ID
	 * @return object|null Customer stats object or null
	 */
	public static function get_customer_stats( $customer_id ) {
		global $wpdb;

		$cache_key = 'customer_stats_' . $customer_id;
		$stats = wp_cache_get( $cache_key, 'wcar' );

		if ( false === $stats ) {
			$stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}wcar_customer_stats WHERE customer_id = %d",
					$customer_id
				)
			);

			if ( $stats ) {
				wp_cache_set( $cache_key, $stats, 'wcar', 3600 );
			}
		}

		return $stats;
	}

	/**
	 * Update customer RFM scores
	 *
	 * @param int   $customer_id Customer ID
	 * @param array $rfm_data    RFM data
	 * @return bool Success or failure
	 */
	public static function update_customer_rfm( $customer_id, $rfm_data ) {
		global $wpdb;

		$result = $wpdb->update(
			$wpdb->prefix . 'wcar_customer_stats',
			array(
				'rfm_recency'      => $rfm_data['recency'],
				'rfm_frequency'    => $rfm_data['frequency'],
				'rfm_monetary'     => $rfm_data['monetary'],
				'rfm_score'        => $rfm_data['score'],
				'customer_segment' => $rfm_data['segment'],
			),
			array( 'customer_id' => $customer_id ),
			array( '%d', '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);

		if ( false !== $result ) {
			wp_cache_delete( 'customer_stats_' . $customer_id, 'wcar' );
			return true;
		}

		return false;
	}

	/**
	 * Insert product cost
	 *
	 * @param array $data Product cost data
	 * @return int|false Insert ID or false on failure
	 */
	public static function insert_product_cost( $data ) {
		global $wpdb;

		$defaults = array(
			'variation_id'   => 0,
			'cost_type'      => 'unit_cost',
			'cost_amount'    => 0,
			'currency'       => get_woocommerce_currency(),
			'effective_date' => current_time( 'mysql' ),
			'created_by'     => get_current_user_id(),
		);

		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$wpdb->prefix . 'wcar_product_costs',
			$data
		);

		if ( $result ) {
			self::clear_product_cache( $data['product_id'] );
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Get product cost
	 *
	 * @param int    $product_id Product ID
	 * @param string $date       Date to get cost for
	 * @return float Product cost
	 */
	public static function get_product_cost( $product_id, $date = null ) {
		global $wpdb;

		if ( ! $date ) {
			$date = current_time( 'mysql' );
		}

		$cache_key = 'product_cost_' . $product_id . '_' . $date;
		$cost = wp_cache_get( $cache_key, 'wcar' );

		if ( false === $cost ) {
			$cost = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT cost_amount FROM {$wpdb->prefix}wcar_product_costs
					WHERE product_id = %d
					AND effective_date <= %s
					AND (end_date IS NULL OR end_date >= %s)
					ORDER BY effective_date DESC
					LIMIT 1",
					$product_id,
					$date,
					$date
				)
			);

			if ( null !== $cost ) {
				wp_cache_set( $cache_key, $cost, 'wcar', 3600 );
			}
		}

		return (float) $cost;
	}

	/**
	 * Save report cache
	 *
	 * @param string $cache_key    Cache key
	 * @param string $report_type  Report type
	 * @param array  $data         Report data
	 * @param int    $expire_hours Hours until expiration
	 * @return bool Success or failure
	 */
	public static function save_report_cache( $cache_key, $report_type, $data, $expire_hours = 24 ) {
		global $wpdb;

		$expire_date = date( 'Y-m-d H:i:s', strtotime( "+{$expire_hours} hours" ) );

		// Check if cache exists
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}wcar_report_cache WHERE cache_key = %s",
				$cache_key
			)
		);

		if ( $exists ) {
			// Update existing
			$result = $wpdb->update(
				$wpdb->prefix . 'wcar_report_cache',
				array(
					'data'         => maybe_serialize( $data ),
					'expire_date'  => $expire_date,
					'hit_count'    => 0,
					'created_date' => current_time( 'mysql' ),
				),
				array( 'cache_key' => $cache_key )
			);
		} else {
			// Insert new
			$result = $wpdb->insert(
				$wpdb->prefix . 'wcar_report_cache',
				array(
					'cache_key'    => $cache_key,
					'report_type'  => $report_type,
					'data'         => maybe_serialize( $data ),
					'expire_date'  => $expire_date,
					'created_date' => current_time( 'mysql' ),
				)
			);
		}

		return false !== $result;
	}

	/**
	 * Get report cache
	 *
	 * @param string $cache_key Cache key
	 * @return mixed Report data or false
	 */
	public static function get_report_cache( $cache_key ) {
		global $wpdb;

		$cache = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}wcar_report_cache
				WHERE cache_key = %s
				AND expire_date > NOW()",
				$cache_key
			)
		);

		if ( $cache ) {
			// Update hit count and last accessed
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}wcar_report_cache
					SET hit_count = hit_count + 1, last_accessed = NOW()
					WHERE cache_key = %s",
					$cache_key
				)
			);

			return maybe_unserialize( $cache->data );
		}

		return false;
	}

	/**
	 * Clear report cache
	 *
	 * @param string $report_type Report type to clear (optional)
	 * @return int Number of rows deleted
	 */
	public static function clear_report_cache( $report_type = null ) {
		global $wpdb;

		if ( $report_type ) {
			return $wpdb->delete(
				$wpdb->prefix . 'wcar_report_cache',
				array( 'report_type' => $report_type ),
				array( '%s' )
			);
		} else {
			return $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wcar_report_cache" );
		}
	}

	/**
	 * Insert scheduled report
	 *
	 * @param array $data Scheduled report data
	 * @return int|false Insert ID or false on failure
	 */
	public static function insert_scheduled_report( $data ) {
		global $wpdb;

		$defaults = array(
			'schedule_time'   => '09:00',
			'date_range'      => 'last_30_days',
			'export_format'   => 'pdf',
			'include_charts'  => 1,
			'status'          => 'active',
			'created_by'      => get_current_user_id(),
		);

		$data = wp_parse_args( $data, $defaults );

		// Serialize complex data
		if ( isset( $data['filters'] ) && is_array( $data['filters'] ) ) {
			$data['filters'] = maybe_serialize( $data['filters'] );
		}

		if ( isset( $data['recipients'] ) && is_array( $data['recipients'] ) ) {
			$data['recipients'] = maybe_serialize( $data['recipients'] );
		}

		$result = $wpdb->insert(
			$wpdb->prefix . 'wcar_scheduled_reports',
			$data
		);

		if ( $result ) {
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Get scheduled reports
	 *
	 * @param string $status Status filter
	 * @return array Scheduled reports
	 */
	public static function get_scheduled_reports( $status = 'active' ) {
		global $wpdb;

		$reports = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}wcar_scheduled_reports WHERE status = %s",
				$status
			)
		);

		// Unserialize complex data
		foreach ( $reports as &$report ) {
			$report->filters = maybe_unserialize( $report->filters );
			$report->recipients = maybe_unserialize( $report->recipients );
		}

		return $reports;
	}

	/**
	 * Update scheduled report
	 *
	 * @param int   $report_id Report ID
	 * @param array $data      Data to update
	 * @return bool Success or failure
	 */
	public static function update_scheduled_report( $report_id, $data ) {
		global $wpdb;

		// Serialize complex data
		if ( isset( $data['filters'] ) && is_array( $data['filters'] ) ) {
			$data['filters'] = maybe_serialize( $data['filters'] );
		}

		if ( isset( $data['recipients'] ) && is_array( $data['recipients'] ) ) {
			$data['recipients'] = maybe_serialize( $data['recipients'] );
		}

		$result = $wpdb->update(
			$wpdb->prefix . 'wcar_scheduled_reports',
			$data,
			array( 'id' => $report_id ),
			null,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Clear product cache
	 *
	 * @param int $product_id Product ID
	 */
	private static function clear_product_cache( $product_id ) {
		wp_cache_delete( 'product_stats_' . $product_id, 'wcar' );
		wp_cache_delete( 'product_cost_' . $product_id, 'wcar' );
	}

	/**
	 * Get table counts
	 *
	 * @return array Table row counts
	 */
	public static function get_table_counts() {
		global $wpdb;

		$tables = array(
			'order_stats',
			'product_stats',
			'customer_stats',
			'product_costs',
			'report_cache',
			'scheduled_reports',
		);

		$counts = array();

		foreach ( $tables as $table ) {
			$counts[ $table ] = $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->prefix}wcar_{$table}"
			);
		}

		return $counts;
	}
}