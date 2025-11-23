<?php
/**
 * Main plugin class for WC Advanced Reporting.
 *
 * @package WC_Advanced_Reporting
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main WC Advanced Reporting Class.
 *
 * @class WC_Advanced_Reporting
 * @since 1.0.0
 */
final class WC_Advanced_Reporting {

	/**
	 * The single instance of the class.
	 *
	 * @var WC_Advanced_Reporting
	 * @since 1.0.0
	 */
	private static $instance = null;

	/**
	 * Admin module instance.
	 *
	 * @var WCAR_Admin
	 * @since 1.0.0
	 */
	public $admin = null;

	/**
	 * Settings module instance.
	 *
	 * @var WCAR_Settings
	 * @since 1.0.0
	 */
	public $settings = null;

	/**
	 * AJAX module instance.
	 *
	 * @var WCAR_Ajax
	 * @since 1.0.0
	 */
	public $ajax = null;

	/**
	 * Reports module instance.
	 *
	 * @var WCAR_Reports
	 * @since 1.0.0
	 */
	public $reports = null;

	/**
	 * Cron module instance.
	 *
	 * @var WCAR_Cron
	 * @since 1.0.0
	 */
	public $cron = null;

	/**
	 * Main WC_Advanced_Reporting Instance.
	 *
	 * Ensures only one instance of WC_Advanced_Reporting is loaded or can be loaded.
	 *
	 * @since 1.0.0
	 * @static
	 * @return WC_Advanced_Reporting Main instance.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		// Initialize hooks.
		$this->init_hooks();

		// Load modules.
		$this->load_modules();

		// Initialize modules.
		$this->init_modules();

		/**
		 * Fires after the main plugin class is initialized.
		 *
		 * @since 1.0.0
		 * @param WC_Advanced_Reporting $instance The main plugin instance.
		 */
		do_action( 'wcar_init', $this );
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __clone() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cloning is forbidden.', 'wc-advanced-reporting' ), '1.0.0' );
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Unserializing instances of this class is forbidden.', 'wc-advanced-reporting' ), '1.0.0' );
	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 */
	private function init_hooks() {
		// Load text domain.
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Enqueue scripts and styles.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );

		// Add admin body class.
		add_filter( 'admin_body_class', array( $this, 'add_admin_body_class' ) );

		// Register widgets.
		add_action( 'widgets_init', array( $this, 'register_widgets' ) );

		// Add custom cron schedules.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		// Handle plugin updates.
		add_action( 'init', array( $this, 'check_version' ) );

		// Integration with other plugins.
		add_action( 'init', array( $this, 'init_integrations' ) );

		/**
		 * Fires after hooks are initialized.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_hooks_initialized' );
	}

	/**
	 * Load required modules.
	 *
	 * @since 1.0.0
	 */
	private function load_modules() {
		// Core modules - already included in main plugin file.

		// Additional modules.
		$modules = array(
			'includes/class-wcar-reports.php',
			'includes/class-wcar-cron.php',
			'includes/class-wcar-export.php',
			'includes/class-wcar-cache.php',
			'includes/class-wcar-database.php',
			'includes/class-wcar-api.php',
		);

		foreach ( $modules as $module ) {
			$file_path = WCAR_PLUGIN_DIR . $module;
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			}
		}

		// Load helper functions.
		if ( file_exists( WCAR_PLUGIN_DIR . 'includes/functions.php' ) ) {
			require_once WCAR_PLUGIN_DIR . 'includes/functions.php';
		}

		/**
		 * Fires after modules are loaded.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_modules_loaded' );
	}

	/**
	 * Initialize modules.
	 *
	 * @since 1.0.0
	 */
	private function init_modules() {
		// Initialize admin module.
		if ( is_admin() ) {
			$this->admin = new WCAR_Admin();
		}

		// Initialize settings module.
		$this->settings = new WCAR_Settings();

		// Initialize AJAX module.
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			$this->ajax = new WCAR_Ajax();
		}

		// Initialize reports module if class exists.
		if ( class_exists( 'WCAR_Reports' ) ) {
			$this->reports = new WCAR_Reports();
		}

		// Initialize cron module if class exists.
		if ( class_exists( 'WCAR_Cron' ) ) {
			$this->cron = new WCAR_Cron();
		}

		/**
		 * Fires after modules are initialized.
		 *
		 * @since 1.0.0
		 * @param WC_Advanced_Reporting $instance The main plugin instance.
		 */
		do_action( 'wcar_modules_initialized', $this );
	}

	/**
	 * Load plugin text domain.
	 *
	 * @since 1.0.0
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'wc-advanced-reporting',
			false,
			dirname( WCAR_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		// Only load on our admin pages.
		if ( ! $this->is_plugin_admin_page( $hook_suffix ) ) {
			return;
		}

		// Register scripts.
		wp_register_script(
			'wcar-admin',
			WCAR_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-util', 'jquery-ui-datepicker', 'jquery-ui-tabs' ),
			WCAR_VERSION,
			true
		);

		wp_register_script(
			'wcar-charts',
			WCAR_PLUGIN_URL . 'assets/js/charts.js',
			array( 'jquery' ),
			WCAR_VERSION,
			true
		);

		// Enqueue scripts.
		wp_enqueue_script( 'wcar-admin' );

		// Load charts on dashboard and report pages.
		if ( $this->is_report_page( $hook_suffix ) ) {
			wp_enqueue_script( 'wcar-charts' );
		}

		// Localize script.
		wp_localize_script(
			'wcar-admin',
			'wcar_admin',
			array(
				'ajax_url'           => admin_url( 'admin-ajax.php' ),
				'nonce'              => wp_create_nonce( 'wcar_ajax_nonce' ),
				'currency'           => get_woocommerce_currency_symbol(),
				'date_format'        => get_option( 'date_format' ),
				'time_format'        => get_option( 'time_format' ),
				'decimal_separator'  => wc_get_price_decimal_separator(),
				'thousand_separator' => wc_get_price_thousand_separator(),
				'decimals'           => wc_get_price_decimals(),
				'i18n'               => array(
					'loading'         => __( 'Loading...', 'wc-advanced-reporting' ),
					'error'           => __( 'An error occurred. Please try again.', 'wc-advanced-reporting' ),
					'confirm_export'  => __( 'Are you sure you want to export this report?', 'wc-advanced-reporting' ),
					'confirm_delete'  => __( 'Are you sure you want to delete this item?', 'wc-advanced-reporting' ),
					'saved'           => __( 'Settings saved successfully.', 'wc-advanced-reporting' ),
					'no_data'         => __( 'No data available for the selected period.', 'wc-advanced-reporting' ),
				),
			)
		);

		/**
		 * Fires after admin scripts are enqueued.
		 *
		 * @since 1.0.0
		 * @param string $hook_suffix The current admin page hook suffix.
		 */
		do_action( 'wcar_admin_scripts_enqueued', $hook_suffix );
	}

	/**
	 * Enqueue admin styles.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_admin_styles( $hook_suffix ) {
		// Only load on our admin pages.
		if ( ! $this->is_plugin_admin_page( $hook_suffix ) ) {
			return;
		}

		// Register styles.
		wp_register_style(
			'wcar-admin',
			WCAR_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			WCAR_VERSION
		);

		wp_register_style(
			'wcar-reports',
			WCAR_PLUGIN_URL . 'assets/css/reports.css',
			array( 'wcar-admin' ),
			WCAR_VERSION
		);

		// Enqueue styles.
		wp_enqueue_style( 'wcar-admin' );

		// Load report styles on report pages.
		if ( $this->is_report_page( $hook_suffix ) ) {
			wp_enqueue_style( 'wcar-reports' );
		}

		// Enqueue jQuery UI styles for datepicker and tabs.
		wp_enqueue_style( 'jquery-ui-style', WCAR_PLUGIN_URL . 'assets/css/jquery-ui.min.css', array(), '1.13.2' );

		/**
		 * Fires after admin styles are enqueued.
		 *
		 * @since 1.0.0
		 * @param string $hook_suffix The current admin page hook suffix.
		 */
		do_action( 'wcar_admin_styles_enqueued', $hook_suffix );
	}

	/**
	 * Check if current page is a plugin admin page.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return bool
	 */
	private function is_plugin_admin_page( $hook_suffix ) {
		$plugin_pages = array(
			'toplevel_page_wc-advanced-reporting',
			'wc-advanced-reporting_page_wcar-sales',
			'wc-advanced-reporting_page_wcar-customers',
			'wc-advanced-reporting_page_wcar-inventory',
			'wc-advanced-reporting_page_wcar-profits',
			'wc-advanced-reporting_page_wcar-marketing',
			'wc-advanced-reporting_page_wcar-settings',
		);

		/**
		 * Filter plugin admin pages.
		 *
		 * @since 1.0.0
		 * @param array  $plugin_pages Plugin admin page hooks.
		 * @param string $hook_suffix  Current admin page hook suffix.
		 */
		$plugin_pages = apply_filters( 'wcar_admin_pages', $plugin_pages, $hook_suffix );

		return in_array( $hook_suffix, $plugin_pages, true );
	}

	/**
	 * Check if current page is a report page.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return bool
	 */
	private function is_report_page( $hook_suffix ) {
		$report_pages = array(
			'toplevel_page_wc-advanced-reporting',
			'wc-advanced-reporting_page_wcar-sales',
			'wc-advanced-reporting_page_wcar-customers',
			'wc-advanced-reporting_page_wcar-inventory',
			'wc-advanced-reporting_page_wcar-profits',
			'wc-advanced-reporting_page_wcar-marketing',
		);

		return in_array( $hook_suffix, $report_pages, true );
	}

	/**
	 * Add admin body class.
	 *
	 * @since 1.0.0
	 * @param string $classes Admin body classes.
	 * @return string
	 */
	public function add_admin_body_class( $classes ) {
		$screen = get_current_screen();

		if ( $screen && strpos( $screen->id, 'wc-advanced-reporting' ) !== false ) {
			$classes .= ' wcar-admin-page';

			// Add specific class for each page.
			if ( isset( $_GET['page'] ) ) {
				$page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
				$classes .= ' wcar-page-' . str_replace( 'wcar-', '', $page );
			}
		}

		return $classes;
	}

	/**
	 * Register widgets.
	 *
	 * @since 1.0.0
	 */
	public function register_widgets() {
		// Register dashboard widgets if needed.
		if ( apply_filters( 'wcar_enable_dashboard_widgets', true ) ) {
			// Include widget files if they exist.
			$widget_dir = WCAR_PLUGIN_DIR . 'includes/widgets/';
			if ( is_dir( $widget_dir ) ) {
				foreach ( glob( $widget_dir . '*.php' ) as $widget_file ) {
					require_once $widget_file;
				}
			}
		}

		/**
		 * Fires after widgets are registered.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_widgets_registered' );
	}

	/**
	 * Add custom cron schedules.
	 *
	 * @since 1.0.0
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		$schedules['wcar_every_30_minutes'] = array(
			'interval' => 1800,
			'display'  => __( 'Every 30 Minutes', 'wc-advanced-reporting' ),
		);

		$schedules['wcar_every_15_minutes'] = array(
			'interval' => 900,
			'display'  => __( 'Every 15 Minutes', 'wc-advanced-reporting' ),
		);

		/**
		 * Filter custom cron schedules.
		 *
		 * @since 1.0.0
		 * @param array $schedules Cron schedules.
		 */
		return apply_filters( 'wcar_cron_schedules', $schedules );
	}

	/**
	 * Check plugin version and run updates if needed.
	 *
	 * @since 1.0.0
	 */
	public function check_version() {
		$current_version = get_option( 'wcar_version', '0.0.0' );

		if ( version_compare( $current_version, WCAR_VERSION, '<' ) ) {
			$this->run_updates( $current_version );
			update_option( 'wcar_version', WCAR_VERSION );
		}
	}

	/**
	 * Run plugin updates.
	 *
	 * @since 1.0.0
	 * @param string $current_version Current plugin version.
	 */
	private function run_updates( $current_version ) {
		// Update database schema if needed.
		if ( version_compare( $current_version, '1.0.0', '<' ) ) {
			wcar_create_tables();
		}

		/**
		 * Fires when plugin is updated.
		 *
		 * @since 1.0.0
		 * @param string $current_version Previous plugin version.
		 * @param string $new_version     New plugin version.
		 */
		do_action( 'wcar_updated', $current_version, WCAR_VERSION );
	}

	/**
	 * Initialize integrations with other plugins.
	 *
	 * @since 1.0.0
	 */
	public function init_integrations() {
		// WooCommerce Subscriptions integration.
		if ( class_exists( 'WC_Subscriptions' ) ) {
			if ( file_exists( WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-subscriptions.php' ) ) {
				require_once WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-subscriptions.php';
			}
		}

		// WooCommerce Bookings integration.
		if ( class_exists( 'WC_Bookings' ) ) {
			if ( file_exists( WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-bookings.php' ) ) {
				require_once WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-bookings.php';
			}
		}

		// WooCommerce Memberships integration.
		if ( class_exists( 'WC_Memberships' ) ) {
			if ( file_exists( WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-memberships.php' ) ) {
				require_once WCAR_PLUGIN_DIR . 'includes/integrations/class-wcar-memberships.php';
			}
		}

		/**
		 * Fires after integrations are initialized.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_integrations_initialized' );
	}

	/**
	 * Get plugin settings.
	 *
	 * @since 1.0.0
	 * @param string $setting Setting name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( $setting, $default = false ) {
		return $this->settings ? $this->settings->get_setting( $setting, $default ) : $default;
	}

	/**
	 * Log debug message.
	 *
	 * @since 1.0.0
	 * @param string $message Debug message.
	 * @param string $level   Log level (info, warning, error).
	 */
	public function log( $message, $level = 'info' ) {
		if ( 'yes' !== $this->get_setting( 'enable_debug', 'no' ) ) {
			return;
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$context = array( 'source' => 'wc-advanced-reporting' );

			switch ( $level ) {
				case 'error':
					$logger->error( $message, $context );
					break;
				case 'warning':
					$logger->warning( $message, $context );
					break;
				default:
					$logger->info( $message, $context );
					break;
			}
		}
	}
}