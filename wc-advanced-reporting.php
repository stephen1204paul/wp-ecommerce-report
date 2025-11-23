<?php
/**
 * Plugin Name: WC Advanced Reporting
 * Plugin URI: https://example.com/wc-advanced-reporting
 * Description: Advanced reporting and analytics plugin for WooCommerce with comprehensive insights into sales, customers, inventory, and profits.
 * Version: 1.0.0
 * Author: Your Company
 * Author URI: https://example.com
 * Text Domain: wc-advanced-reporting
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 8.3
 * License: GPL v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package WC_Advanced_Reporting
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'WCAR_VERSION', '1.0.0' );
define( 'WCAR_PLUGIN_FILE', __FILE__ );
define( 'WCAR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCAR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WCAR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WCAR_MIN_WP_VERSION', '5.8' );
define( 'WCAR_MIN_WC_VERSION', '6.0' );
define( 'WCAR_MIN_PHP_VERSION', '7.4' );

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
function wcar_is_woocommerce_active() {
	$active_plugins = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$active_plugins = array_merge( $active_plugins, get_site_option( 'active_sitewide_plugins', array() ) );
	}

	return in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) || array_key_exists( 'woocommerce/woocommerce.php', $active_plugins );
}

/**
 * Display admin notice for missing dependencies.
 */
function wcar_missing_dependencies_notice() {
	$class   = 'notice notice-error';
	$message = '';

	// Check PHP version.
	if ( version_compare( PHP_VERSION, WCAR_MIN_PHP_VERSION, '<' ) ) {
		$message = sprintf(
			/* translators: 1: Plugin name 2: Required PHP version 3: Current PHP version */
			__( '%1$s requires PHP version %2$s or higher. You are running version %3$s.', 'wc-advanced-reporting' ),
			'<strong>WC Advanced Reporting</strong>',
			WCAR_MIN_PHP_VERSION,
			PHP_VERSION
		);
	}

	// Check WordPress version.
	elseif ( version_compare( get_bloginfo( 'version' ), WCAR_MIN_WP_VERSION, '<' ) ) {
		$message = sprintf(
			/* translators: 1: Plugin name 2: Required WordPress version */
			__( '%1$s requires WordPress version %2$s or higher.', 'wc-advanced-reporting' ),
			'<strong>WC Advanced Reporting</strong>',
			WCAR_MIN_WP_VERSION
		);
	}

	// Check if WooCommerce is active.
	elseif ( ! wcar_is_woocommerce_active() ) {
		$message = sprintf(
			/* translators: %s: Plugin name */
			__( '%s requires WooCommerce to be installed and activated.', 'wc-advanced-reporting' ),
			'<strong>WC Advanced Reporting</strong>'
		);
	}

	// Check WooCommerce version.
	elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, WCAR_MIN_WC_VERSION, '<' ) ) {
		$message = sprintf(
			/* translators: 1: Plugin name 2: Required WooCommerce version */
			__( '%1$s requires WooCommerce version %2$s or higher.', 'wc-advanced-reporting' ),
			'<strong>WC Advanced Reporting</strong>',
			WCAR_MIN_WC_VERSION
		);
	}

	if ( ! empty( $message ) ) {
		printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), wp_kses_post( $message ) );
	}
}

/**
 * Check dependencies before loading plugin.
 *
 * @return bool
 */
function wcar_check_dependencies() {
	// Check PHP version.
	if ( version_compare( PHP_VERSION, WCAR_MIN_PHP_VERSION, '<' ) ) {
		add_action( 'admin_notices', 'wcar_missing_dependencies_notice' );
		return false;
	}

	// Check WordPress version.
	if ( version_compare( get_bloginfo( 'version' ), WCAR_MIN_WP_VERSION, '<' ) ) {
		add_action( 'admin_notices', 'wcar_missing_dependencies_notice' );
		return false;
	}

	// Check if WooCommerce is active.
	if ( ! wcar_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'wcar_missing_dependencies_notice' );
		return false;
	}

	// Defer WooCommerce version check until WooCommerce is loaded.
	add_action( 'woocommerce_loaded', 'wcar_check_woocommerce_version' );

	return true;
}

/**
 * Check WooCommerce version after it's loaded.
 */
function wcar_check_woocommerce_version() {
	if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, WCAR_MIN_WC_VERSION, '<' ) ) {
		add_action( 'admin_notices', 'wcar_missing_dependencies_notice' );
		return;
	}

	// Load main plugin class if all checks pass.
	wcar_load_plugin();
}

/**
 * Load the main plugin class.
 */
function wcar_load_plugin() {
	// Load text domain.
	load_plugin_textdomain(
		'wc-advanced-reporting',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);

	// Include required files.
	require_once WCAR_PLUGIN_DIR . 'includes/class-wc-advanced-reporting.php';
	require_once WCAR_PLUGIN_DIR . 'includes/class-wcar-admin.php';
	require_once WCAR_PLUGIN_DIR . 'includes/class-wcar-settings.php';
	require_once WCAR_PLUGIN_DIR . 'includes/class-wcar-ajax.php';

	// Initialize main plugin class.
	WC_Advanced_Reporting::get_instance();

	/**
	 * Fires after WC Advanced Reporting has been loaded.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_loaded' );
}

/**
 * Plugin activation hook.
 */
function wcar_activate() {
	// Check dependencies.
	if ( ! wcar_is_woocommerce_active() ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'WC Advanced Reporting requires WooCommerce to be installed and activated.', 'wc-advanced-reporting' ),
			esc_html__( 'Plugin Activation Error', 'wc-advanced-reporting' ),
			array( 'response' => 200, 'back_link' => true )
		);
	}

	// Create database tables if needed.
	wcar_create_tables();

	// Set default options.
	wcar_set_default_options();

	// Schedule cron events.
	wcar_schedule_cron_events();

	// Clear rewrite rules.
	flush_rewrite_rules();

	/**
	 * Fires on plugin activation.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_activated' );
}

/**
 * Plugin deactivation hook.
 */
function wcar_deactivate() {
	// Unschedule cron events.
	wcar_unschedule_cron_events();

	// Clear any cached data.
	wcar_clear_cache();

	// Clear rewrite rules.
	flush_rewrite_rules();

	/**
	 * Fires on plugin deactivation.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_deactivated' );
}

/**
 * Create database tables.
 */
function wcar_create_tables() {
	global $wpdb;

	$charset_collate = $wpdb->get_charset_collate();

	// Reports cache table.
	$table_name = $wpdb->prefix . 'wcar_reports_cache';
	$sql = "CREATE TABLE IF NOT EXISTS $table_name (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		report_type varchar(50) NOT NULL,
		cache_key varchar(255) NOT NULL,
		cache_data longtext NOT NULL,
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		expires_at datetime DEFAULT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY cache_key (cache_key),
		KEY report_type (report_type),
		KEY expires_at (expires_at)
	) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	/**
	 * Fires after database tables are created.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_tables_created' );
}

/**
 * Set default plugin options.
 */
function wcar_set_default_options() {
	$default_options = array(
		'wcar_general_settings' => array(
			'currency'        => get_woocommerce_currency(),
			'fiscal_year'     => 'calendar',
			'timezone'        => wp_timezone_string(),
			'date_range'      => '30days',
			'data_retention'  => '365',
		),
		'wcar_cost_settings' => array(
			'default_margin'     => '30',
			'cogs_method'        => 'manual',
			'include_shipping'   => 'yes',
			'include_gateway'    => 'yes',
		),
		'wcar_email_settings' => array(
			'enable_reports'    => 'no',
			'report_frequency'  => 'weekly',
			'report_recipients' => get_option( 'admin_email' ),
			'report_template'   => 'default',
		),
		'wcar_advanced_settings' => array(
			'enable_caching'    => 'yes',
			'cache_duration'    => '3600',
			'enable_debug'      => 'no',
			'maintenance_mode'  => 'no',
		),
	);

	foreach ( $default_options as $option_name => $option_value ) {
		if ( false === get_option( $option_name ) ) {
			add_option( $option_name, $option_value );
		}
	}

	// Set plugin version.
	update_option( 'wcar_version', WCAR_VERSION );

	/**
	 * Filter default plugin options.
	 *
	 * @since 1.0.0
	 * @param array $default_options Default options array.
	 */
	$default_options = apply_filters( 'wcar_default_options', $default_options );
}

/**
 * Schedule cron events.
 */
function wcar_schedule_cron_events() {
	// Schedule daily report generation.
	if ( ! wp_next_scheduled( 'wcar_daily_report_generation' ) ) {
		wp_schedule_event( time(), 'daily', 'wcar_daily_report_generation' );
	}

	// Schedule weekly email reports.
	if ( ! wp_next_scheduled( 'wcar_weekly_email_report' ) ) {
		wp_schedule_event( time(), 'weekly', 'wcar_weekly_email_report' );
	}

	// Schedule cache cleanup.
	if ( ! wp_next_scheduled( 'wcar_cache_cleanup' ) ) {
		wp_schedule_event( time(), 'hourly', 'wcar_cache_cleanup' );
	}

	/**
	 * Fires after cron events are scheduled.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_cron_events_scheduled' );
}

/**
 * Unschedule cron events.
 */
function wcar_unschedule_cron_events() {
	wp_clear_scheduled_hook( 'wcar_daily_report_generation' );
	wp_clear_scheduled_hook( 'wcar_weekly_email_report' );
	wp_clear_scheduled_hook( 'wcar_cache_cleanup' );

	/**
	 * Fires after cron events are unscheduled.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_cron_events_unscheduled' );
}

/**
 * Clear plugin cache.
 */
function wcar_clear_cache() {
	global $wpdb;

	// Clear database cache.
	$wpdb->query( "DELETE FROM {$wpdb->prefix}wcar_reports_cache" );

	// Clear transients.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wcar_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_wcar_%'" );

	/**
	 * Fires after cache is cleared.
	 *
	 * @since 1.0.0
	 */
	do_action( 'wcar_cache_cleared' );
}

// Register activation and deactivation hooks.
register_activation_hook( __FILE__, 'wcar_activate' );
register_deactivation_hook( __FILE__, 'wcar_deactivate' );

// Check dependencies and initialize plugin.
add_action( 'plugins_loaded', 'wcar_check_dependencies' );

/**
 * Add plugin action links.
 *
 * @param array $links Plugin action links.
 * @return array Modified action links.
 */
function wcar_plugin_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		admin_url( 'admin.php?page=wcar-settings' ),
		__( 'Settings', 'wc-advanced-reporting' )
	);

	array_unshift( $links, $settings_link );

	/**
	 * Filter plugin action links.
	 *
	 * @since 1.0.0
	 * @param array $links Plugin action links.
	 */
	return apply_filters( 'wcar_plugin_action_links', $links );
}
add_filter( 'plugin_action_links_' . WCAR_PLUGIN_BASENAME, 'wcar_plugin_action_links' );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );