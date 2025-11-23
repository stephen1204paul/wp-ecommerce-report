<?php
/**
 * Data Aggregation Class
 *
 * Handles data aggregation and background processing
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Aggregator
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCAR_Aggregator class
 */
class WCAR_Aggregator {

	/**
	 * Batch size for processing
	 *
	 * @var int
	 */
	private static $batch_size = 100;

	/**
	 * Initialize aggregator
	 */
	public static function init() {
		// Schedule cron events
		add_action( 'init', array( __CLASS__, 'schedule_events' ) );

		// Hook into cron events
		add_action( 'wcar_daily_aggregation', array( __CLASS__, 'run_daily_aggregation' ) );
		add_action( 'wcar_hourly_aggregation', array( __CLASS__, 'run_hourly_aggregation' ) );

		// Hook into order events
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 10, 4 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'on_new_order' ), 10, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_order_refunded' ), 10, 2 );

		// Hook into product events
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_product_stock_changed' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_product_stock_changed' ) );

		// Background processing hooks
		add_action( 'wcar_process_order_batch', array( __CLASS__, 'process_order_batch' ), 10, 2 );
		add_action( 'wcar_process_customer_batch', array( __CLASS__, 'process_customer_batch' ), 10, 2 );
		add_action( 'wcar_process_product_batch', array( __CLASS__, 'process_product_batch' ), 10, 2 );
	}

	/**
	 * Schedule cron events
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( 'wcar_daily_aggregation' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 2:00am' ), 'daily', 'wcar_daily_aggregation' );
		}

		if ( ! wp_next_scheduled( 'wcar_hourly_aggregation' ) ) {
			wp_schedule_event( time(), 'hourly', 'wcar_hourly_aggregation' );
		}
	}

	/**
	 * Run daily aggregation
	 */
	public static function run_daily_aggregation() {
		self::aggregate_order_stats( 'yesterday' );
		self::aggregate_product_stats( 'yesterday' );
		self::aggregate_customer_stats();
		self::calculate_rfm_scores();
		self::cleanup_old_cache();
	}

	/**
	 * Run hourly aggregation
	 */
	public static function run_hourly_aggregation() {
		self::aggregate_order_stats( 'today' );
		self::aggregate_product_stats( 'today' );
		self::process_pending_aggregations();
	}

	/**
	 * Aggregate order statistics
	 *
	 * @param string $date_range Date range to aggregate
	 */
	public static function aggregate_order_stats( $date_range = 'yesterday' ) {
		global $wpdb;

		$date_query = self::get_date_query( $date_range );

		// Get orders to process
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-refunded' ),
				'date_created' => $date_query,
				'return'       => 'ids',
			)
		);

		if ( empty( $orders ) ) {
			return;
		}

		// Process in batches
		$batches = array_chunk( $orders, self::$batch_size );

		foreach ( $batches as $index => $batch ) {
			if ( self::use_action_scheduler() ) {
				as_enqueue_async_action( 'wcar_process_order_batch', array( $batch, $date_range ) );
			} else {
				wp_schedule_single_event( time() + ( $index * 10 ), 'wcar_process_order_batch', array( $batch, $date_range ) );
			}
		}
	}

	/**
	 * Process order batch
	 *
	 * @param array  $order_ids   Order IDs to process
	 * @param string $date_range  Date range
	 */
	public static function process_order_batch( $order_ids, $date_range ) {
		$stats_data = array();

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				continue;
			}

			// Check if stats already exist
			$existing = WCAR_Data_Store::get_order_stats( $order_id );
			if ( $existing ) {
				continue;
			}

			$customer = $order->get_user();
			$customer_type = $customer ? 'registered' : 'guest';

			// Calculate order totals
			$order_total = $order->get_total();
			$order_subtotal = $order->get_subtotal();
			$order_tax = $order->get_total_tax();
			$order_shipping = $order->get_shipping_total();
			$order_discount = $order->get_discount_total();
			$order_refund = $order->get_total_refunded();
			$order_net = $order_total - $order_refund;

			$stats_data[] = array(
				'date_created'    => $order->get_date_created()->date( 'Y-m-d' ),
				'order_id'        => $order_id,
				'order_total'     => $order_total,
				'order_subtotal'  => $order_subtotal,
				'order_tax'       => $order_tax,
				'order_shipping'  => $order_shipping,
				'order_discount'  => $order_discount,
				'order_refund'    => $order_refund,
				'order_net'       => $order_net,
				'order_status'    => $order->get_status(),
				'customer_id'     => $order->get_customer_id(),
				'customer_type'   => $customer_type,
				'payment_method'  => $order->get_payment_method(),
				'shipping_method' => $order->get_shipping_method(),
				'billing_country' => $order->get_billing_country(),
				'billing_state'   => $order->get_billing_state(),
				'items_count'     => $order->get_item_count(),
				'created_via'     => $order->get_created_via(),
				'parent_order_id' => $order->get_parent_id(),
				'date_completed'  => $order->get_date_completed() ? $order->get_date_completed()->date( 'Y-m-d H:i:s' ) : null,
				'date_paid'       => $order->get_date_paid() ? $order->get_date_paid()->date( 'Y-m-d H:i:s' ) : null,
			);
		}

		// Bulk insert
		if ( ! empty( $stats_data ) ) {
			WCAR_Data_Store::bulk_insert_order_stats( $stats_data );
		}

		// Update last processed marker
		update_option( 'wcar_last_order_aggregation', current_time( 'mysql' ) );
	}

	/**
	 * Aggregate product statistics
	 *
	 * @param string $date_range Date range to aggregate
	 */
	public static function aggregate_product_stats( $date_range = 'yesterday' ) {
		global $wpdb;

		$date_query = self::get_date_query( $date_range );

		// Get orders with products
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-refunded' ),
				'date_created' => $date_query,
				'return'       => 'ids',
			)
		);

		if ( empty( $orders ) ) {
			return;
		}

		$product_stats = array();

		foreach ( $orders as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				continue;
			}

			$date_created = $order->get_date_created()->date( 'Y-m-d' );

			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_product_id();
				$variation_id = $item->get_variation_id();
				$product = $item->get_product();

				if ( ! $product ) {
					continue;
				}

				$key = $date_created . '_' . $product_id . '_' . $variation_id;

				if ( ! isset( $product_stats[ $key ] ) ) {
					$product_stats[ $key ] = array(
						'date_created'            => $date_created,
						'product_id'              => $product_id,
						'variation_id'            => $variation_id,
						'product_name'            => $product->get_name(),
						'sku'                     => $product->get_sku(),
						'quantity_sold'           => 0,
						'gross_revenue'           => 0,
						'net_revenue'             => 0,
						'total_discount'          => 0,
						'total_tax'               => 0,
						'total_shipping'          => 0,
						'total_refunds'           => 0,
						'total_refunded_quantity' => 0,
						'orders_count'            => 0,
						'stock_quantity'          => $product->get_stock_quantity(),
						'stock_status'            => $product->get_stock_status(),
						'category_ids'            => implode( ',', $product->get_category_ids() ),
						'tag_ids'                 => implode( ',', $product->get_tag_ids() ),
					);
				}

				// Aggregate stats
				$product_stats[ $key ]['quantity_sold'] += $item->get_quantity();
				$product_stats[ $key ]['gross_revenue'] += $item->get_total() + $item->get_total_tax();
				$product_stats[ $key ]['net_revenue'] += $item->get_total();
				$product_stats[ $key ]['total_tax'] += $item->get_total_tax();
				$product_stats[ $key ]['orders_count']++;

				// Get refunds for this item
				$refunded = $order->get_qty_refunded_for_item( $item->get_id() );
				if ( $refunded ) {
					$product_stats[ $key ]['total_refunded_quantity'] += abs( $refunded );
					$product_stats[ $key ]['total_refunds'] += $order->get_total_refunded_for_item( $item->get_id() );
				}
			}
		}

		// Bulk insert product stats
		if ( ! empty( $product_stats ) ) {
			WCAR_Data_Store::bulk_insert_product_stats( array_values( $product_stats ) );
		}

		// Update last processed marker
		update_option( 'wcar_last_product_aggregation', current_time( 'mysql' ) );
	}

	/**
	 * Aggregate customer statistics
	 */
	public static function aggregate_customer_stats() {
		global $wpdb;

		// Get all customers with orders
		$customers = $wpdb->get_results(
			"SELECT DISTINCT
				customer_id,
				customer_email,
				billing_country,
				billing_state,
				CONCAT(billing_first_name, ' ', billing_last_name) as customer_name
			FROM {$wpdb->prefix}wc_order_stats
			WHERE customer_id > 0
			AND status IN ('wc-completed', 'wc-processing')"
		);

		foreach ( $customers as $customer ) {
			self::calculate_customer_stats( $customer->customer_id );
		}

		// Process guest customers
		$guest_customers = $wpdb->get_results(
			"SELECT DISTINCT
				customer_email,
				billing_country,
				billing_state,
				CONCAT(billing_first_name, ' ', billing_last_name) as customer_name
			FROM {$wpdb->prefix}wc_order_stats
			WHERE customer_id = 0
			AND customer_email != ''
			AND status IN ('wc-completed', 'wc-processing')"
		);

		foreach ( $guest_customers as $customer ) {
			self::calculate_guest_customer_stats( $customer->customer_email );
		}
	}

	/**
	 * Calculate customer statistics
	 *
	 * @param int $customer_id Customer ID
	 */
	public static function calculate_customer_stats( $customer_id ) {
		global $wpdb;

		// Get customer orders
		$orders = wc_get_orders(
			array(
				'customer' => $customer_id,
				'status'   => array( 'wc-completed', 'wc-processing' ),
				'limit'    => -1,
				'orderby'  => 'date',
				'order'    => 'ASC',
			)
		);

		if ( empty( $orders ) ) {
			return;
		}

		$first_order = reset( $orders );
		$last_order = end( $orders );

		$total_spent = 0;
		$total_refunded = 0;

		foreach ( $orders as $order ) {
			$total_spent += $order->get_total();
			$total_refunded += $order->get_total_refunded();
		}

		$order_count = count( $orders );
		$average_order_value = $order_count > 0 ? $total_spent / $order_count : 0;
		$lifetime_value = $total_spent - $total_refunded;

		// Calculate days since last order
		$last_order_date = $last_order->get_date_created();
		$days_since_last = $last_order_date ? ( time() - $last_order_date->getTimestamp() ) / DAY_IN_SECONDS : 0;

		// Calculate average days between orders
		$first_order_date = $first_order->get_date_created();
		$days_between = 0;
		if ( $order_count > 1 && $first_order_date && $last_order_date ) {
			$total_days = ( $last_order_date->getTimestamp() - $first_order_date->getTimestamp() ) / DAY_IN_SECONDS;
			$days_between = $total_days / ( $order_count - 1 );
		}

		// Get customer data
		$customer = new WC_Customer( $customer_id );

		$customer_stats = array(
			'customer_id'          => $customer_id,
			'customer_email'       => $customer->get_email(),
			'customer_name'        => $customer->get_display_name(),
			'customer_type'        => 'registered',
			'first_order_date'     => $first_order->get_date_created()->date( 'Y-m-d H:i:s' ),
			'last_order_date'      => $last_order->get_date_created()->date( 'Y-m-d H:i:s' ),
			'total_orders'         => $order_count,
			'total_spent'          => $total_spent,
			'average_order_value'  => $average_order_value,
			'total_refunded'       => $total_refunded,
			'lifetime_value'       => $lifetime_value,
			'days_since_last_order' => intval( $days_since_last ),
			'days_between_orders'  => $days_between,
			'billing_country'      => $customer->get_billing_country(),
			'billing_state'        => $customer->get_billing_state(),
			'billing_city'         => $customer->get_billing_city(),
		);

		WCAR_Data_Store::upsert_customer_stats( $customer_stats );
	}

	/**
	 * Calculate guest customer statistics
	 *
	 * @param string $email Guest email
	 */
	public static function calculate_guest_customer_stats( $email ) {
		global $wpdb;

		// Get guest orders
		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'customer'      => 0,
				'status'        => array( 'wc-completed', 'wc-processing' ),
				'limit'         => -1,
				'orderby'       => 'date',
				'order'         => 'ASC',
			)
		);

		if ( empty( $orders ) ) {
			return;
		}

		$first_order = reset( $orders );
		$last_order = end( $orders );

		$total_spent = 0;
		$total_refunded = 0;

		foreach ( $orders as $order ) {
			$total_spent += $order->get_total();
			$total_refunded += $order->get_total_refunded();
		}

		$order_count = count( $orders );
		$average_order_value = $order_count > 0 ? $total_spent / $order_count : 0;
		$lifetime_value = $total_spent - $total_refunded;

		// Calculate days since last order
		$last_order_date = $last_order->get_date_created();
		$days_since_last = $last_order_date ? ( time() - $last_order_date->getTimestamp() ) / DAY_IN_SECONDS : 0;

		// Generate a unique customer ID for guest (negative hash of email)
		$customer_id = 0 - abs( crc32( $email ) );

		$customer_stats = array(
			'customer_id'          => $customer_id,
			'customer_email'       => $email,
			'customer_name'        => $first_order->get_billing_first_name() . ' ' . $first_order->get_billing_last_name(),
			'customer_type'        => 'guest',
			'first_order_date'     => $first_order->get_date_created()->date( 'Y-m-d H:i:s' ),
			'last_order_date'      => $last_order->get_date_created()->date( 'Y-m-d H:i:s' ),
			'total_orders'         => $order_count,
			'total_spent'          => $total_spent,
			'average_order_value'  => $average_order_value,
			'total_refunded'       => $total_refunded,
			'lifetime_value'       => $lifetime_value,
			'days_since_last_order' => intval( $days_since_last ),
			'billing_country'      => $first_order->get_billing_country(),
			'billing_state'        => $first_order->get_billing_state(),
			'billing_city'         => $first_order->get_billing_city(),
		);

		WCAR_Data_Store::upsert_customer_stats( $customer_stats );
	}

	/**
	 * Calculate RFM scores for all customers
	 */
	public static function calculate_rfm_scores() {
		global $wpdb;

		// Get all customers
		$customers = $wpdb->get_results(
			"SELECT
				customer_id,
				days_since_last_order as recency,
				total_orders as frequency,
				lifetime_value as monetary
			FROM {$wpdb->prefix}wcar_customer_stats"
		);

		if ( empty( $customers ) ) {
			return;
		}

		// Calculate quintiles
		$recencies = array_column( $customers, 'recency' );
		$frequencies = array_column( $customers, 'frequency' );
		$monetaries = array_column( $customers, 'monetary' );

		sort( $recencies );
		sort( $frequencies );
		sort( $monetaries );

		$r_quintiles = self::calculate_quintiles( $recencies );
		$f_quintiles = self::calculate_quintiles( $frequencies );
		$m_quintiles = self::calculate_quintiles( $monetaries );

		// Assign RFM scores
		foreach ( $customers as $customer ) {
			$r_score = self::get_rfm_score( $customer->recency, $r_quintiles, true ); // Reverse for recency
			$f_score = self::get_rfm_score( $customer->frequency, $f_quintiles );
			$m_score = self::get_rfm_score( $customer->monetary, $m_quintiles );

			$rfm_score = $r_score . $f_score . $m_score;
			$segment = self::get_customer_segment( $r_score, $f_score, $m_score );

			WCAR_Data_Store::update_customer_rfm(
				$customer->customer_id,
				array(
					'recency'   => $r_score,
					'frequency' => $f_score,
					'monetary'  => $m_score,
					'score'     => $rfm_score,
					'segment'   => $segment,
				)
			);
		}
	}

	/**
	 * Calculate quintiles for RFM scoring
	 *
	 * @param array $values Values to calculate quintiles for
	 * @return array Quintile boundaries
	 */
	private static function calculate_quintiles( $values ) {
		$count = count( $values );
		if ( $count === 0 ) {
			return array();
		}

		return array(
			$values[ intval( $count * 0.2 ) ],
			$values[ intval( $count * 0.4 ) ],
			$values[ intval( $count * 0.6 ) ],
			$values[ intval( $count * 0.8 ) ],
		);
	}

	/**
	 * Get RFM score for a value
	 *
	 * @param float $value     Value to score
	 * @param array $quintiles Quintile boundaries
	 * @param bool  $reverse   Whether to reverse scoring
	 * @return int RFM score (1-5)
	 */
	private static function get_rfm_score( $value, $quintiles, $reverse = false ) {
		if ( empty( $quintiles ) ) {
			return 3;
		}

		$score = 1;
		foreach ( $quintiles as $boundary ) {
			if ( $value > $boundary ) {
				$score++;
			}
		}

		if ( $reverse ) {
			$score = 6 - $score;
		}

		return min( 5, max( 1, $score ) );
	}

	/**
	 * Get customer segment based on RFM scores
	 *
	 * @param int $r_score Recency score
	 * @param int $f_score Frequency score
	 * @param int $m_score Monetary score
	 * @return string Customer segment
	 */
	private static function get_customer_segment( $r_score, $f_score, $m_score ) {
		$avg_score = ( $r_score + $f_score + $m_score ) / 3;

		if ( $r_score >= 4 && $f_score >= 4 && $m_score >= 4 ) {
			return 'Champions';
		} elseif ( $r_score >= 3 && $f_score >= 4 && $m_score >= 4 ) {
			return 'Loyal Customers';
		} elseif ( $r_score >= 4 && $f_score <= 2 && $m_score <= 2 ) {
			return 'New Customers';
		} elseif ( $r_score >= 3 && $f_score >= 3 && $m_score >= 3 ) {
			return 'Potential Loyalists';
		} elseif ( $r_score <= 2 && $f_score >= 4 && $m_score >= 4 ) {
			return 'At Risk';
		} elseif ( $r_score <= 2 && $f_score <= 2 && $m_score >= 3 ) {
			return 'Cant Lose Them';
		} elseif ( $r_score <= 2 && $f_score <= 2 && $m_score <= 2 ) {
			return 'Lost';
		} else {
			return 'Regular';
		}
	}

	/**
	 * Process historical data on activation
	 *
	 * @param int $days_back Days to process back
	 */
	public static function process_historical_data( $days_back = 365 ) {
		$start_date = date( 'Y-m-d', strtotime( "-{$days_back} days" ) );
		$end_date = date( 'Y-m-d' );

		// Process day by day
		$current_date = $start_date;
		while ( strtotime( $current_date ) <= strtotime( $end_date ) ) {
			self::aggregate_order_stats( $current_date );
			self::aggregate_product_stats( $current_date );

			$current_date = date( 'Y-m-d', strtotime( $current_date . ' +1 day' ) );
		}

		// Process customer stats
		self::aggregate_customer_stats();
		self::calculate_rfm_scores();
	}

	/**
	 * Handle order status change
	 *
	 * @param int    $order_id   Order ID
	 * @param string $old_status Old status
	 * @param string $new_status New status
	 * @param object $order      Order object
	 */
	public static function on_order_status_changed( $order_id, $old_status, $new_status, $order ) {
		// Queue for processing
		self::queue_order_for_aggregation( $order_id );

		// Update customer stats if completed
		if ( in_array( $new_status, array( 'completed', 'processing' ), true ) ) {
			$customer_id = $order->get_customer_id();
			if ( $customer_id ) {
				self::calculate_customer_stats( $customer_id );
			}
		}
	}

	/**
	 * Handle new order
	 *
	 * @param int $order_id Order ID
	 */
	public static function on_new_order( $order_id ) {
		self::queue_order_for_aggregation( $order_id );
	}

	/**
	 * Handle order refund
	 *
	 * @param int $order_id Order ID
	 * @param int $refund_id Refund ID
	 */
	public static function on_order_refunded( $order_id, $refund_id ) {
		self::queue_order_for_aggregation( $order_id );
	}

	/**
	 * Handle product stock change
	 *
	 * @param object $product Product object
	 */
	public static function on_product_stock_changed( $product ) {
		// Update product stats with new stock levels
		$product_id = $product->get_id();
		$stock_quantity = $product->get_stock_quantity();
		$stock_status = $product->get_stock_status();

		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'wcar_product_stats',
			array(
				'stock_quantity' => $stock_quantity,
				'stock_status'   => $stock_status,
			),
			array( 'product_id' => $product_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Queue order for aggregation
	 *
	 * @param int $order_id Order ID
	 */
	private static function queue_order_for_aggregation( $order_id ) {
		// Store in transient for batch processing
		$pending = get_transient( 'wcar_pending_order_aggregation' ) ?: array();
		$pending[] = $order_id;
		$pending = array_unique( $pending );
		set_transient( 'wcar_pending_order_aggregation', $pending, HOUR_IN_SECONDS );
	}

	/**
	 * Process pending aggregations
	 */
	private static function process_pending_aggregations() {
		$pending = get_transient( 'wcar_pending_order_aggregation' );

		if ( ! empty( $pending ) ) {
			$batches = array_chunk( $pending, self::$batch_size );
			foreach ( $batches as $batch ) {
				self::process_order_batch( $batch, 'current' );
			}
			delete_transient( 'wcar_pending_order_aggregation' );
		}
	}

	/**
	 * Get date query based on range
	 *
	 * @param string $range Date range
	 * @return string Date query
	 */
	private static function get_date_query( $range ) {
		switch ( $range ) {
			case 'today':
				return '>=' . date( 'Y-m-d' );
			case 'yesterday':
				return date( 'Y-m-d', strtotime( 'yesterday' ) ) . '...' . date( 'Y-m-d', strtotime( 'yesterday 23:59:59' ) );
			case 'last_7_days':
				return '>=' . date( 'Y-m-d', strtotime( '-7 days' ) );
			case 'last_30_days':
				return '>=' . date( 'Y-m-d', strtotime( '-30 days' ) );
			default:
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $range ) ) {
					return $range . '...' . $range . ' 23:59:59';
				}
				return '>=' . date( 'Y-m-d' );
		}
	}

	/**
	 * Check if Action Scheduler is available
	 *
	 * @return bool
	 */
	private static function use_action_scheduler() {
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Cleanup old cache
	 */
	private static function cleanup_old_cache() {
		global $wpdb;

		// Delete expired cache entries
		$wpdb->query(
			"DELETE FROM {$wpdb->prefix}wcar_report_cache
			WHERE expire_date < NOW()"
		);

		// Delete old cache entries not accessed in 30 days
		$wpdb->query(
			"DELETE FROM {$wpdb->prefix}wcar_report_cache
			WHERE last_accessed < DATE_SUB(NOW(), INTERVAL 30 DAY)"
		);
	}
}