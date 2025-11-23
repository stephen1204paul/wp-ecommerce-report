<?php
/**
 * Cache Management Class
 *
 * Handles caching for reports and queries
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Cache
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCAR_Cache class
 */
class WCAR_Cache {

	/**
	 * Cache group
	 *
	 * @var string
	 */
	private static $cache_group = 'wcar';

	/**
	 * Use persistent cache
	 *
	 * @var bool
	 */
	private static $use_persistent_cache = null;

	/**
	 * Cache statistics
	 *
	 * @var array
	 */
	private static $stats = array(
		'hits'   => 0,
		'misses' => 0,
		'sets'   => 0,
		'deletes' => 0,
	);

	/**
	 * Initialize cache system
	 */
	public static function init() {
		// Check if persistent object cache is available
		self::$use_persistent_cache = wp_using_ext_object_cache();

		// Schedule cache cleanup
		if ( ! wp_next_scheduled( 'wcar_cache_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'wcar_cache_cleanup' );
		}

		// Hook cache cleanup
		add_action( 'wcar_cache_cleanup', array( __CLASS__, 'cleanup' ) );

		// Hook cache invalidation
		add_action( 'woocommerce_new_order', array( __CLASS__, 'invalidate_order_cache' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'invalidate_order_cache' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'invalidate_order_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'invalidate_product_cache' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'invalidate_product_cache' ) );
		add_action( 'woocommerce_new_customer', array( __CLASS__, 'invalidate_customer_cache' ) );
		add_action( 'woocommerce_update_customer', array( __CLASS__, 'invalidate_customer_cache' ) );
		add_action( 'profile_update', array( __CLASS__, 'invalidate_customer_cache' ) );

		// Hook for cache warming
		add_action( 'wcar_warm_cache', array( __CLASS__, 'warm_cache' ) );

		// Admin bar cache stats
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_menu' ), 999 );
	}

	/**
	 * Get cached value
	 *
	 * @param string $key Cache key
	 * @return mixed Cached value or false
	 */
	public static function get( $key ) {
		$full_key = self::get_cache_key( $key );

		if ( self::$use_persistent_cache ) {
			$value = wp_cache_get( $full_key, self::$cache_group );
		} else {
			$value = get_transient( $full_key );
		}

		if ( false !== $value ) {
			self::$stats['hits']++;
			self::log_cache_access( $key, 'hit' );
		} else {
			self::$stats['misses']++;
			self::log_cache_access( $key, 'miss' );
		}

		return $value;
	}

	/**
	 * Set cache value
	 *
	 * @param string $key    Cache key
	 * @param mixed  $value  Value to cache
	 * @param int    $expire Expiration time in seconds
	 * @return bool Success or failure
	 */
	public static function set( $key, $value, $expire = 3600 ) {
		$full_key = self::get_cache_key( $key );

		if ( self::$use_persistent_cache ) {
			$result = wp_cache_set( $full_key, $value, self::$cache_group, $expire );
		} else {
			$result = set_transient( $full_key, $value, $expire );
		}

		if ( $result ) {
			self::$stats['sets']++;
			self::log_cache_access( $key, 'set' );

			// Also save to database cache if enabled
			if ( self::should_use_db_cache( $key ) ) {
				self::save_to_db_cache( $key, $value, $expire );
			}
		}

		return $result;
	}

	/**
	 * Delete cached value
	 *
	 * @param string $key Cache key
	 * @return bool Success or failure
	 */
	public static function delete( $key ) {
		$full_key = self::get_cache_key( $key );

		if ( self::$use_persistent_cache ) {
			$result = wp_cache_delete( $full_key, self::$cache_group );
		} else {
			$result = delete_transient( $full_key );
		}

		if ( $result ) {
			self::$stats['deletes']++;
			self::log_cache_access( $key, 'delete' );

			// Also delete from database cache
			self::delete_from_db_cache( $key );
		}

		return $result;
	}

	/**
	 * Flush all cache
	 *
	 * @return bool Success or failure
	 */
	public static function flush() {
		if ( self::$use_persistent_cache ) {
			wp_cache_flush();
		}

		// Delete all transients
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE '_transient_wcar_%'
			OR option_name LIKE '_transient_timeout_wcar_%'"
		);

		// Clear database cache
		WCAR_Data_Store::clear_report_cache();

		self::log_cache_access( 'all', 'flush' );

		return true;
	}

	/**
	 * Delete cache by pattern
	 *
	 * @param string $pattern Cache key pattern
	 * @return int Number of items deleted
	 */
	public static function delete_by_pattern( $pattern ) {
		global $wpdb;

		$count = 0;

		if ( ! self::$use_persistent_cache ) {
			// Delete transients matching pattern
			$transients = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options}
					WHERE option_name LIKE %s",
					'_transient_wcar_' . $pattern . '%'
				)
			);

			foreach ( $transients as $transient ) {
				$key = str_replace( '_transient_', '', $transient );
				if ( delete_transient( $key ) ) {
					$count++;
				}
			}
		}

		// Delete from database cache
		$db_pattern = 'wcar_' . $pattern . '%';
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_report_cache
				WHERE cache_key LIKE %s",
				$db_pattern
			)
		);

		$count += $deleted;

		return $count;
	}

	/**
	 * Generate cache key
	 *
	 * @param string $key Original key
	 * @return string Full cache key
	 */
	private static function get_cache_key( $key ) {
		// Limit key length for database storage
		if ( strlen( $key ) > 150 ) {
			$key = md5( $key );
		}

		return 'wcar_' . $key;
	}

	/**
	 * Should use database cache for this key
	 *
	 * @param string $key Cache key
	 * @return bool
	 */
	private static function should_use_db_cache( $key ) {
		// Use database cache for important report data
		$patterns = array(
			'sales_data_',
			'product_performance_',
			'customer_analytics_',
			'comparison_data_',
			'top_',
		);

		foreach ( $patterns as $pattern ) {
			if ( strpos( $key, $pattern ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Save to database cache
	 *
	 * @param string $key    Cache key
	 * @param mixed  $value  Value to cache
	 * @param int    $expire Expiration time in seconds
	 */
	private static function save_to_db_cache( $key, $value, $expire ) {
		$cache_key = self::get_cache_key( $key );
		$report_type = self::get_report_type_from_key( $key );
		$expire_hours = intval( $expire / HOUR_IN_SECONDS );

		WCAR_Data_Store::save_report_cache( $cache_key, $report_type, $value, $expire_hours );
	}

	/**
	 * Delete from database cache
	 *
	 * @param string $key Cache key
	 */
	private static function delete_from_db_cache( $key ) {
		global $wpdb;

		$cache_key = self::get_cache_key( $key );

		$wpdb->delete(
			$wpdb->prefix . 'wcar_report_cache',
			array( 'cache_key' => $cache_key ),
			array( '%s' )
		);
	}

	/**
	 * Get report type from cache key
	 *
	 * @param string $key Cache key
	 * @return string Report type
	 */
	private static function get_report_type_from_key( $key ) {
		if ( strpos( $key, 'sales_data' ) !== false ) {
			return 'sales';
		} elseif ( strpos( $key, 'product_performance' ) !== false ) {
			return 'products';
		} elseif ( strpos( $key, 'customer_analytics' ) !== false ) {
			return 'customers';
		} elseif ( strpos( $key, 'inventory' ) !== false ) {
			return 'inventory';
		} elseif ( strpos( $key, 'comparison' ) !== false ) {
			return 'comparison';
		} elseif ( strpos( $key, 'top_' ) !== false ) {
			return 'top_performers';
		} else {
			return 'general';
		}
	}

	/**
	 * Invalidate order-related cache
	 *
	 * @param int $order_id Order ID
	 */
	public static function invalidate_order_cache( $order_id = null ) {
		self::delete_by_pattern( 'sales_data' );
		self::delete_by_pattern( 'comparison_data' );
		self::delete_by_pattern( 'top_' );
	}

	/**
	 * Invalidate product-related cache
	 *
	 * @param object $product Product object
	 */
	public static function invalidate_product_cache( $product = null ) {
		self::delete_by_pattern( 'product_performance' );
		self::delete_by_pattern( 'inventory' );
		self::delete_by_pattern( 'top_products' );

		if ( $product ) {
			$product_id = is_object( $product ) ? $product->get_id() : $product;
			self::delete( 'product_stats_' . $product_id );
		}
	}

	/**
	 * Invalidate customer-related cache
	 *
	 * @param int $customer_id Customer ID
	 */
	public static function invalidate_customer_cache( $customer_id = null ) {
		self::delete_by_pattern( 'customer_analytics' );
		self::delete_by_pattern( 'top_customers' );

		if ( $customer_id ) {
			self::delete( 'customer_stats_' . $customer_id );
		}
	}

	/**
	 * Warm cache with common queries
	 */
	public static function warm_cache() {
		// Warm sales data cache
		$periods = array(
			array( 'date_from' => date( 'Y-m-d', strtotime( '-7 days' ) ), 'date_to' => date( 'Y-m-d' ) ),
			array( 'date_from' => date( 'Y-m-d', strtotime( '-30 days' ) ), 'date_to' => date( 'Y-m-d' ) ),
			array( 'date_from' => date( 'Y-m-d', strtotime( '-90 days' ) ), 'date_to' => date( 'Y-m-d' ) ),
		);

		foreach ( $periods as $period ) {
			// Sales data
			WCAR_Query::get_sales_data( $period );

			// Product performance
			WCAR_Query::get_product_performance( array_merge( $period, array( 'limit' => 20 ) ) );

			// Top performers
			WCAR_Query::get_top_performers( 'products', $period );
			WCAR_Query::get_top_performers( 'customers', $period );
		}

		// Customer analytics
		WCAR_Query::get_customer_analytics( array( 'limit' => 100 ) );

		// Inventory analytics
		WCAR_Query::get_inventory_analytics( array( 'limit' => 100 ) );
	}

	/**
	 * Clean up old cache entries
	 */
	public static function cleanup() {
		global $wpdb;

		// Clean expired database cache
		$wpdb->query(
			"DELETE FROM {$wpdb->prefix}wcar_report_cache
			WHERE expire_date < NOW()"
		);

		// Clean old cache not accessed in 7 days
		$wpdb->query(
			"DELETE FROM {$wpdb->prefix}wcar_report_cache
			WHERE last_accessed < DATE_SUB(NOW(), INTERVAL 7 DAY)"
		);

		// Optimize cache table
		$wpdb->query( "OPTIMIZE TABLE {$wpdb->prefix}wcar_report_cache" );

		// Clean up expired transients
		$wpdb->query(
			"DELETE a, b FROM {$wpdb->options} a, {$wpdb->options} b
			WHERE a.option_name LIKE '_transient_%'
			AND a.option_name NOT LIKE '_transient_timeout_%'
			AND b.option_name = CONCAT('_transient_timeout_', SUBSTRING(a.option_name, 12))
			AND b.option_value < UNIX_TIMESTAMP()"
		);
	}

	/**
	 * Log cache access for debugging
	 *
	 * @param string $key    Cache key
	 * @param string $action Action performed
	 */
	private static function log_cache_access( $key, $action ) {
		if ( ! defined( 'WCAR_DEBUG' ) || ! WCAR_DEBUG ) {
			return;
		}

		$log_entry = sprintf(
			'[%s] Cache %s: %s',
			current_time( 'Y-m-d H:i:s' ),
			$action,
			$key
		);

		error_log( $log_entry );
	}

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics
	 */
	public static function get_stats() {
		global $wpdb;

		// Get database cache stats
		$db_stats = $wpdb->get_row(
			"SELECT
				COUNT(*) as total_entries,
				SUM(hit_count) as total_hits,
				AVG(hit_count) as avg_hits,
				MAX(hit_count) as max_hits
			FROM {$wpdb->prefix}wcar_report_cache"
		);

		// Get cache size
		$cache_size = $wpdb->get_var(
			"SELECT
				ROUND(SUM(LENGTH(data)) / 1024 / 1024, 2)
			FROM {$wpdb->prefix}wcar_report_cache"
		);

		return array(
			'runtime' => self::$stats,
			'database' => array(
				'entries' => $db_stats->total_entries,
				'hits'    => $db_stats->total_hits,
				'avg_hits' => round( $db_stats->avg_hits, 2 ),
				'max_hits' => $db_stats->max_hits,
				'size_mb' => $cache_size,
			),
			'hit_rate' => self::$stats['hits'] > 0 ?
				round( ( self::$stats['hits'] / ( self::$stats['hits'] + self::$stats['misses'] ) ) * 100, 2 ) : 0,
		);
	}

	/**
	 * Add cache stats to admin bar
	 *
	 * @param object $admin_bar Admin bar object
	 */
	public static function admin_bar_menu( $admin_bar ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$stats = self::get_stats();

		$admin_bar->add_node(
			array(
				'id'    => 'wcar-cache-stats',
				'title' => sprintf(
					'WCAR Cache: %d%% hit rate',
					$stats['hit_rate']
				),
				'href'  => admin_url( 'admin.php?page=wc-reports&tab=advanced&section=cache' ),
				'meta'  => array(
					'title' => sprintf(
						'Hits: %d | Misses: %d | DB Entries: %d',
						self::$stats['hits'],
						self::$stats['misses'],
						$stats['database']['entries']
					),
				),
			)
		);
	}

	/**
	 * Preload cache for specific date range
	 *
	 * @param string $date_from Start date
	 * @param string $date_to   End date
	 * @return array Preload results
	 */
	public static function preload_cache( $date_from, $date_to ) {
		$results = array(
			'sales'     => false,
			'products'  => false,
			'customers' => false,
			'inventory' => false,
		);

		// Preload sales data
		$sales_data = WCAR_Query::get_sales_data(
			array(
				'date_from' => $date_from,
				'date_to'   => $date_to,
				'group_by'  => 'day',
			)
		);
		$results['sales'] = ! empty( $sales_data );

		// Preload product performance
		$product_data = WCAR_Query::get_product_performance(
			array(
				'date_from' => $date_from,
				'date_to'   => $date_to,
				'limit'     => 100,
			)
		);
		$results['products'] = ! empty( $product_data );

		// Preload customer analytics
		$customer_data = WCAR_Query::get_customer_analytics(
			array(
				'limit' => 100,
			)
		);
		$results['customers'] = ! empty( $customer_data );

		// Preload inventory analytics
		$inventory_data = WCAR_Query::get_inventory_analytics(
			array(
				'limit' => 100,
			)
		);
		$results['inventory'] = ! empty( $inventory_data );

		return $results;
	}

	/**
	 * Get cache keys by pattern
	 *
	 * @param string $pattern Pattern to match
	 * @return array Cache keys
	 */
	public static function get_keys_by_pattern( $pattern ) {
		global $wpdb;

		$keys = array();

		// Get from database cache
		$db_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT cache_key FROM {$wpdb->prefix}wcar_report_cache
				WHERE cache_key LIKE %s",
				'%' . $pattern . '%'
			)
		);

		$keys = array_merge( $keys, $db_keys );

		// Get from transients
		if ( ! self::$use_persistent_cache ) {
			$transient_keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options}
					WHERE option_name LIKE %s",
					'_transient_wcar_%' . $pattern . '%'
				)
			);

			foreach ( $transient_keys as $key ) {
				$keys[] = str_replace( '_transient_', '', $key );
			}
		}

		return array_unique( $keys );
	}

	/**
	 * Calculate cache efficiency
	 *
	 * @return array Efficiency metrics
	 */
	public static function calculate_efficiency() {
		global $wpdb;

		// Get cache usage over last 24 hours
		$usage = $wpdb->get_results(
			"SELECT
				DATE_FORMAT(last_accessed, '%Y-%m-%d %H:00:00') as hour,
				COUNT(*) as accesses,
				AVG(hit_count) as avg_hits
			FROM {$wpdb->prefix}wcar_report_cache
			WHERE last_accessed > DATE_SUB(NOW(), INTERVAL 24 HOUR)
			GROUP BY hour
			ORDER BY hour DESC"
		);

		// Get most used cache entries
		$most_used = $wpdb->get_results(
			"SELECT
				cache_key,
				report_type,
				hit_count,
				created_date,
				expire_date
			FROM {$wpdb->prefix}wcar_report_cache
			ORDER BY hit_count DESC
			LIMIT 10"
		);

		// Get least used cache entries
		$least_used = $wpdb->get_results(
			"SELECT
				cache_key,
				report_type,
				hit_count,
				created_date,
				last_accessed
			FROM {$wpdb->prefix}wcar_report_cache
			WHERE hit_count < 5
			AND created_date < DATE_SUB(NOW(), INTERVAL 1 DAY)
			ORDER BY hit_count ASC
			LIMIT 10"
		);

		return array(
			'hourly_usage' => $usage,
			'most_used'    => $most_used,
			'least_used'   => $least_used,
		);
	}
}

// Initialize
WCAR_Cache::init();