<?php
/**
 * Database Management Class
 *
 * Handles database table creation, upgrades, and maintenance
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Database
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCAR_Database class
 */
class WCAR_Database {

	/**
	 * Database version
	 *
	 * @var string
	 */
	private static $db_version = '1.0.0';

	/**
	 * Initialize database
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'check_db_version' ) );
	}

	/**
	 * Check database version and run upgrades if needed
	 */
	public static function check_db_version() {
		$current_db_version = get_option( 'wcar_db_version', '0' );

		if ( version_compare( $current_db_version, self::$db_version, '<' ) ) {
			self::create_tables();
			update_option( 'wcar_db_version', self::$db_version );
		}
	}

	/**
	 * Create database tables
	 */
	public static function create_tables() {
		global $wpdb;

		$wpdb->hide_errors();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();

		$tables = self::get_schema( $collate );

		foreach ( $tables as $table_name => $table_sql ) {
			dbDelta( $table_sql );
		}
	}

	/**
	 * Get table schema
	 *
	 * @param string $collate Database collation
	 * @return array Table schemas
	 */
	private static function get_schema( $collate ) {
		global $wpdb;

		$tables = array();

		// Order stats table
		$tables['wcar_order_stats'] = "CREATE TABLE {$wpdb->prefix}wcar_order_stats (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date_created date NOT NULL,
			order_id bigint(20) unsigned NOT NULL,
			order_total decimal(20,6) NOT NULL DEFAULT 0,
			order_subtotal decimal(20,6) NOT NULL DEFAULT 0,
			order_tax decimal(20,6) NOT NULL DEFAULT 0,
			order_shipping decimal(20,6) NOT NULL DEFAULT 0,
			order_discount decimal(20,6) NOT NULL DEFAULT 0,
			order_refund decimal(20,6) NOT NULL DEFAULT 0,
			order_net decimal(20,6) NOT NULL DEFAULT 0,
			order_status varchar(50) NOT NULL,
			customer_id bigint(20) unsigned DEFAULT 0,
			customer_type varchar(20) DEFAULT 'guest',
			payment_method varchar(50) DEFAULT '',
			shipping_method varchar(50) DEFAULT '',
			billing_country varchar(2) DEFAULT '',
			billing_state varchar(50) DEFAULT '',
			items_count int(11) NOT NULL DEFAULT 0,
			created_via varchar(50) DEFAULT '',
			parent_order_id bigint(20) unsigned DEFAULT 0,
			date_completed datetime DEFAULT NULL,
			date_paid datetime DEFAULT NULL,
			PRIMARY KEY (id),
			KEY date_created (date_created),
			KEY order_id (order_id),
			KEY customer_id (customer_id),
			KEY order_status (order_status),
			KEY date_status (date_created, order_status),
			KEY date_customer (date_created, customer_id),
			KEY payment_method (payment_method),
			KEY billing_country (billing_country)
		) $collate;";

		// Product stats table
		$tables['wcar_product_stats'] = "CREATE TABLE {$wpdb->prefix}wcar_product_stats (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			date_created date NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned DEFAULT 0,
			product_name varchar(255) NOT NULL,
			sku varchar(100) DEFAULT '',
			quantity_sold int(11) NOT NULL DEFAULT 0,
			gross_revenue decimal(20,6) NOT NULL DEFAULT 0,
			net_revenue decimal(20,6) NOT NULL DEFAULT 0,
			total_discount decimal(20,6) NOT NULL DEFAULT 0,
			total_tax decimal(20,6) NOT NULL DEFAULT 0,
			total_shipping decimal(20,6) NOT NULL DEFAULT 0,
			total_refunds decimal(20,6) NOT NULL DEFAULT 0,
			total_refunded_quantity int(11) NOT NULL DEFAULT 0,
			orders_count int(11) NOT NULL DEFAULT 0,
			stock_quantity int(11) DEFAULT NULL,
			stock_status varchar(20) DEFAULT 'instock',
			category_ids text,
			tag_ids text,
			PRIMARY KEY (id),
			KEY date_created (date_created),
			KEY product_id (product_id),
			KEY variation_id (variation_id),
			KEY date_product (date_created, product_id),
			KEY sku (sku),
			KEY quantity_sold (quantity_sold),
			KEY gross_revenue (gross_revenue)
		) $collate;";

		// Customer stats table
		$tables['wcar_customer_stats'] = "CREATE TABLE {$wpdb->prefix}wcar_customer_stats (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			customer_email varchar(100) NOT NULL,
			customer_name varchar(255) DEFAULT '',
			customer_type varchar(20) DEFAULT 'guest',
			first_order_date datetime DEFAULT NULL,
			last_order_date datetime DEFAULT NULL,
			total_orders int(11) NOT NULL DEFAULT 0,
			total_spent decimal(20,6) NOT NULL DEFAULT 0,
			average_order_value decimal(20,6) NOT NULL DEFAULT 0,
			total_refunded decimal(20,6) NOT NULL DEFAULT 0,
			lifetime_value decimal(20,6) NOT NULL DEFAULT 0,
			days_since_last_order int(11) DEFAULT 0,
			days_between_orders decimal(10,2) DEFAULT 0,
			rfm_recency int(1) DEFAULT 0,
			rfm_frequency int(1) DEFAULT 0,
			rfm_monetary int(1) DEFAULT 0,
			rfm_score varchar(3) DEFAULT '',
			customer_segment varchar(50) DEFAULT '',
			billing_country varchar(2) DEFAULT '',
			billing_state varchar(50) DEFAULT '',
			billing_city varchar(100) DEFAULT '',
			last_updated datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY customer_id (customer_id),
			KEY customer_email (customer_email),
			KEY total_spent (total_spent),
			KEY lifetime_value (lifetime_value),
			KEY rfm_score (rfm_score),
			KEY customer_segment (customer_segment),
			KEY last_order_date (last_order_date),
			KEY billing_country (billing_country)
		) $collate;";

		// Product costs table
		$tables['wcar_product_costs'] = "CREATE TABLE {$wpdb->prefix}wcar_product_costs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned DEFAULT 0,
			cost_type varchar(50) NOT NULL DEFAULT 'unit_cost',
			cost_amount decimal(20,6) NOT NULL DEFAULT 0,
			currency varchar(3) DEFAULT 'USD',
			effective_date date NOT NULL,
			end_date date DEFAULT NULL,
			supplier_id bigint(20) unsigned DEFAULT 0,
			supplier_name varchar(255) DEFAULT '',
			notes text,
			created_by bigint(20) unsigned DEFAULT 0,
			created_date datetime DEFAULT CURRENT_TIMESTAMP,
			modified_date datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY product_id (product_id),
			KEY variation_id (variation_id),
			KEY effective_date (effective_date),
			KEY product_date (product_id, effective_date),
			KEY cost_type (cost_type)
		) $collate;";

		// Report cache table
		$tables['wcar_report_cache'] = "CREATE TABLE {$wpdb->prefix}wcar_report_cache (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cache_key varchar(255) NOT NULL,
			report_type varchar(50) NOT NULL,
			date_range varchar(50) DEFAULT '',
			filters text,
			data longtext,
			created_date datetime DEFAULT CURRENT_TIMESTAMP,
			expire_date datetime DEFAULT NULL,
			hit_count int(11) DEFAULT 0,
			last_accessed datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY cache_key (cache_key),
			KEY report_type (report_type),
			KEY expire_date (expire_date),
			KEY created_date (created_date)
		) $collate;";

		// Scheduled reports table
		$tables['wcar_scheduled_reports'] = "CREATE TABLE {$wpdb->prefix}wcar_scheduled_reports (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			report_name varchar(255) NOT NULL,
			report_type varchar(50) NOT NULL,
			schedule_frequency varchar(20) NOT NULL,
			schedule_time varchar(10) DEFAULT '09:00',
			schedule_day varchar(20) DEFAULT '',
			date_range varchar(50) DEFAULT 'last_30_days',
			filters text,
			recipients text,
			email_subject varchar(255) DEFAULT '',
			email_message text,
			export_format varchar(20) DEFAULT 'pdf',
			include_charts tinyint(1) DEFAULT 1,
			status varchar(20) DEFAULT 'active',
			last_run datetime DEFAULT NULL,
			next_run datetime DEFAULT NULL,
			run_count int(11) DEFAULT 0,
			created_by bigint(20) unsigned DEFAULT 0,
			created_date datetime DEFAULT CURRENT_TIMESTAMP,
			modified_date datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY status (status),
			KEY next_run (next_run),
			KEY schedule_frequency (schedule_frequency)
		) $collate;";

		return $tables;
	}

	/**
	 * Drop all custom tables
	 */
	public static function drop_tables() {
		global $wpdb;

		$tables = array(
			'wcar_order_stats',
			'wcar_product_stats',
			'wcar_customer_stats',
			'wcar_product_costs',
			'wcar_report_cache',
			'wcar_scheduled_reports',
		);

		foreach ( $tables as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore
		}

		delete_option( 'wcar_db_version' );
	}

	/**
	 * Cleanup old data
	 *
	 * @param int $days_to_keep Number of days of data to keep
	 */
	public static function cleanup_old_data( $days_to_keep = 365 ) {
		global $wpdb;

		$cutoff_date = date( 'Y-m-d', strtotime( "-{$days_to_keep} days" ) );

		// Archive order stats
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_order_stats WHERE date_created < %s",
				$cutoff_date
			)
		);

		// Archive product stats
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_product_stats WHERE date_created < %s",
				$cutoff_date
			)
		);

		// Clear expired cache
		$wpdb->query(
			"DELETE FROM {$wpdb->prefix}wcar_report_cache WHERE expire_date < NOW()"
		);

		// Optimize tables
		self::optimize_tables();
	}

	/**
	 * Archive data to separate tables
	 *
	 * @param int $days_to_archive Days before archiving
	 */
	public static function archive_data( $days_to_archive = 90 ) {
		global $wpdb;

		$archive_date = date( 'Y-m-d', strtotime( "-{$days_to_archive} days" ) );

		// Create archive tables if they don't exist
		self::create_archive_tables();

		// Archive order stats
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}wcar_order_stats_archive
				SELECT * FROM {$wpdb->prefix}wcar_order_stats
				WHERE date_created < %s",
				$archive_date
			)
		);

		// Archive product stats
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}wcar_product_stats_archive
				SELECT * FROM {$wpdb->prefix}wcar_product_stats
				WHERE date_created < %s",
				$archive_date
			)
		);

		// Delete archived data from main tables
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_order_stats WHERE date_created < %s",
				$archive_date
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_product_stats WHERE date_created < %s",
				$archive_date
			)
		);
	}

	/**
	 * Create archive tables
	 */
	private static function create_archive_tables() {
		global $wpdb;

		$collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// Order stats archive
		$sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}wcar_order_stats_archive LIKE {$wpdb->prefix}wcar_order_stats";
		$wpdb->query( $sql ); // phpcs:ignore

		// Product stats archive
		$sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}wcar_product_stats_archive LIKE {$wpdb->prefix}wcar_product_stats";
		$wpdb->query( $sql ); // phpcs:ignore
	}

	/**
	 * Optimize database tables
	 */
	public static function optimize_tables() {
		global $wpdb;

		$tables = array(
			'wcar_order_stats',
			'wcar_product_stats',
			'wcar_customer_stats',
			'wcar_product_costs',
			'wcar_report_cache',
			'wcar_scheduled_reports',
		);

		foreach ( $tables as $table ) {
			$wpdb->query( "OPTIMIZE TABLE {$wpdb->prefix}{$table}" ); // phpcs:ignore
		}
	}

	/**
	 * Get table sizes
	 *
	 * @return array Table sizes
	 */
	public static function get_table_sizes() {
		global $wpdb;

		$tables = array(
			'wcar_order_stats',
			'wcar_product_stats',
			'wcar_customer_stats',
			'wcar_product_costs',
			'wcar_report_cache',
			'wcar_scheduled_reports',
		);

		$sizes = array();

		foreach ( $tables as $table ) {
			$result = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT
						COUNT(*) as row_count,
						ROUND(((data_length + index_length) / 1024 / 1024), 2) as size_mb
					FROM information_schema.TABLES
					WHERE table_schema = %s
					AND table_name = %s",
					DB_NAME,
					$wpdb->prefix . $table
				)
			);

			if ( $result ) {
				$sizes[ $table ] = array(
					'rows' => $result->row_count,
					'size' => $result->size_mb . ' MB',
				);
			}
		}

		return $sizes;
	}

	/**
	 * Run database upgrades
	 */
	public static function upgrade() {
		$current_db_version = get_option( 'wcar_db_version', '0' );

		// Version 1.0.1 upgrades
		if ( version_compare( $current_db_version, '1.0.1', '<' ) ) {
			self::upgrade_to_1_0_1();
		}

		// Version 1.1.0 upgrades
		if ( version_compare( $current_db_version, '1.1.0', '<' ) ) {
			self::upgrade_to_1_1_0();
		}

		// Update database version
		update_option( 'wcar_db_version', self::$db_version );
	}

	/**
	 * Upgrade to version 1.0.1
	 */
	private static function upgrade_to_1_0_1() {
		global $wpdb;

		// Add new columns or indexes as needed
		$wpdb->query(
			"ALTER TABLE {$wpdb->prefix}wcar_customer_stats
			ADD COLUMN IF NOT EXISTS churn_risk_score decimal(5,2) DEFAULT 0"
		);
	}

	/**
	 * Upgrade to version 1.1.0
	 */
	private static function upgrade_to_1_1_0() {
		global $wpdb;

		// Add new columns or indexes as needed
		$wpdb->query(
			"ALTER TABLE {$wpdb->prefix}wcar_product_stats
			ADD INDEX IF NOT EXISTS idx_category_revenue (category_ids(100), net_revenue)"
		);
	}

	/**
	 * Check if tables exist
	 *
	 * @return bool
	 */
	public static function tables_exist() {
		global $wpdb;

		$table = $wpdb->prefix . 'wcar_order_stats';
		$result = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );

		return $result === $table;
	}

	/**
	 * Get table prefix
	 *
	 * @return string
	 */
	public static function get_table_prefix() {
		global $wpdb;
		return $wpdb->prefix . 'wcar_';
	}
}

// Initialize
WCAR_Database::init();