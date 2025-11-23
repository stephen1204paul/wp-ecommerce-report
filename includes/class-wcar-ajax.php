<?php
/**
 * AJAX handler class for WC Advanced Reporting.
 *
 * @package WC_Advanced_Reporting
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handler class.
 *
 * @class WCAR_Ajax
 * @since 1.0.0
 */
class WCAR_Ajax {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Register AJAX handlers.
		$this->register_ajax_handlers();

		/**
		 * Fires after AJAX class is constructed.
		 *
		 * @since 1.0.0
		 * @param WCAR_Ajax $ajax AJAX instance.
		 */
		do_action( 'wcar_ajax_init', $this );
	}

	/**
	 * Register AJAX handlers.
	 *
	 * @since 1.0.0
	 */
	private function register_ajax_handlers() {
		$ajax_events = array(
			// Dashboard data.
			'get_dashboard_data'      => true,
			'refresh_dashboard_widget' => true,
			'get_dashboard_chart'     => true,

			// Report data.
			'get_report_data'         => true,
			'get_report_chart'        => true,
			'get_report_table'        => true,
			'filter_report_data'      => true,

			// Export handlers.
			'export_report'           => true,
			'generate_pdf_report'     => true,
			'schedule_report'         => true,

			// Settings.
			'save_settings'           => true,
			'clear_cache'             => true,
			'reset_settings'          => true,
			'optimize_database'       => true,

			// Live search.
			'search_products'         => true,
			'search_customers'        => true,
			'search_orders'           => true,

			// Real-time updates.
			'get_live_sales'          => true,
			'get_notifications'       => true,
		);

		foreach ( $ajax_events as $ajax_event => $priv ) {
			add_action( 'wp_ajax_wcar_' . $ajax_event, array( $this, $ajax_event ) );

			// Add nopriv actions if needed.
			if ( ! $priv ) {
				add_action( 'wp_ajax_nopriv_wcar_' . $ajax_event, array( $this, $ajax_event ) );
			}
		}

		/**
		 * Register additional AJAX handlers.
		 *
		 * @since 1.0.0
		 * @param array $ajax_events AJAX event handlers.
		 */
		do_action( 'wcar_register_ajax_handlers', $ajax_events );
	}

	/**
	 * Verify AJAX nonce.
	 *
	 * @since 1.0.0
	 * @param string $action Nonce action.
	 * @return bool
	 */
	private function verify_nonce( $action = 'wcar_ajax_nonce' ) {
		if ( ! isset( $_REQUEST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ), $action ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'wc-advanced-reporting' ),
				),
				403
			);
			return false;
		}

		return true;
	}

	/**
	 * Check user capability.
	 *
	 * @since 1.0.0
	 * @param string $capability Required capability.
	 * @return bool
	 */
	private function check_capability( $capability = 'manage_woocommerce' ) {
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have sufficient permissions to perform this action.', 'wc-advanced-reporting' ),
				),
				403
			);
			return false;
		}

		return true;
	}

	/**
	 * Get dashboard data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_dashboard_data() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		// Get parameters.
		$date_range = isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : '30days';
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

		// Process date range.
		$dates = $this->process_date_range( $date_range, $start_date, $end_date );

		// Get dashboard data.
		$data = array(
			'kpi' => $this->get_kpi_data( $dates ),
			'charts' => $this->get_chart_data( $dates ),
			'recent_orders' => $this->get_recent_orders( 10 ),
			'top_products' => $this->get_top_products( $dates, 5 ),
			'top_customers' => $this->get_top_customers( $dates, 5 ),
		);

		/**
		 * Filter dashboard data before sending.
		 *
		 * @since 1.0.0
		 * @param array $data Dashboard data.
		 * @param array $dates Date range.
		 */
		$data = apply_filters( 'wcar_ajax_dashboard_data', $data, $dates );

		wp_send_json_success( $data );
	}

	/**
	 * Refresh dashboard widget via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function refresh_dashboard_widget() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$widget_id = isset( $_POST['widget_id'] ) ? sanitize_text_field( wp_unslash( $_POST['widget_id'] ) ) : '';

		if ( empty( $widget_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid widget ID.', 'wc-advanced-reporting' ) ) );
			return;
		}

		$html = '';

		switch ( $widget_id ) {
			case 'sales':
				$html = $this->render_sales_widget();
				break;
			case 'products':
				$html = $this->render_products_widget();
				break;
			case 'customers':
				$html = $this->render_customers_widget();
				break;
			default:
				/**
				 * Render custom dashboard widget.
				 *
				 * @since 1.0.0
				 * @param string $html      Widget HTML.
				 * @param string $widget_id Widget ID.
				 */
				$html = apply_filters( 'wcar_render_dashboard_widget', $html, $widget_id );
				break;
		}

		if ( empty( $html ) ) {
			wp_send_json_error( array( 'message' => __( 'Widget not found.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Get dashboard chart data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_dashboard_chart() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$chart_type = isset( $_POST['chart_type'] ) ? sanitize_text_field( wp_unslash( $_POST['chart_type'] ) ) : 'sales';
		$date_range = isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : '30days';
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

		// Process date range.
		$dates = $this->process_date_range( $date_range, $start_date, $end_date );

		// Get chart data based on type.
		$chart_data = array();

		switch ( $chart_type ) {
			case 'sales':
				$chart_data = $this->get_sales_chart_data( $dates );
				break;
			case 'orders':
				$chart_data = $this->get_orders_chart_data( $dates );
				break;
			case 'customers':
				$chart_data = $this->get_customers_chart_data( $dates );
				break;
			case 'products':
				$chart_data = $this->get_products_chart_data( $dates );
				break;
			default:
				/**
				 * Get custom chart data.
				 *
				 * @since 1.0.0
				 * @param array  $chart_data Chart data.
				 * @param string $chart_type Chart type.
				 * @param array  $dates      Date range.
				 */
				$chart_data = apply_filters( 'wcar_get_chart_data', $chart_data, $chart_type, $dates );
				break;
		}

		if ( empty( $chart_data ) ) {
			wp_send_json_error( array( 'message' => __( 'No data available for the selected period.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( $chart_data );
	}

	/**
	 * Get report data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_report_data() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$tab         = isset( $_POST['tab'] ) ? sanitize_text_field( wp_unslash( $_POST['tab'] ) ) : '';
		$date_range  = isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : '30days';
		$start_date  = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date    = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$filters     = isset( $_POST['filters'] ) ? wp_unslash( $_POST['filters'] ) : array();

		// Validate report type.
		$valid_reports = array( 'sales', 'customers', 'inventory', 'profits', 'marketing' );
		if ( ! in_array( $report_type, $valid_reports, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid report type.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Process date range.
		$dates = $this->process_date_range( $date_range, $start_date, $end_date );

		// Sanitize filters.
		$filters = $this->sanitize_filters( $filters );

		// Get report data.
		$report_data = $this->generate_report_data( $report_type, $tab, $dates, $filters );

		if ( empty( $report_data ) ) {
			wp_send_json_error( array( 'message' => __( 'No data available for the selected criteria.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( $report_data );
	}

	/**
	 * Get report chart data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_report_chart() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$chart_id    = isset( $_POST['chart_id'] ) ? sanitize_text_field( wp_unslash( $_POST['chart_id'] ) ) : '';
		$date_range  = isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : '30days';
		$start_date  = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date    = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

		// Process date range.
		$dates = $this->process_date_range( $date_range, $start_date, $end_date );

		// Get chart data.
		$chart_data = $this->generate_chart_data( $report_type, $chart_id, $dates );

		if ( empty( $chart_data ) ) {
			wp_send_json_error( array( 'message' => __( 'Chart data not available.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( $chart_data );
	}

	/**
	 * Get report table data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_report_table() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$table_id    = isset( $_POST['table_id'] ) ? sanitize_text_field( wp_unslash( $_POST['table_id'] ) ) : '';
		$page        = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$per_page    = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
		$order_by    = isset( $_POST['order_by'] ) ? sanitize_text_field( wp_unslash( $_POST['order_by'] ) ) : '';
		$order       = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : 'DESC';

		// Validate parameters.
		$per_page = min( max( $per_page, 10 ), 100 );
		$order = in_array( strtoupper( $order ), array( 'ASC', 'DESC' ), true ) ? strtoupper( $order ) : 'DESC';

		// Get table data.
		$table_data = $this->generate_table_data( $report_type, $table_id, $page, $per_page, $order_by, $order );

		if ( empty( $table_data['data'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No data found.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( $table_data );
	}

	/**
	 * Filter report data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function filter_report_data() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$filters     = isset( $_POST['filters'] ) ? wp_unslash( $_POST['filters'] ) : array();

		// Sanitize filters.
		$filters = $this->sanitize_filters( $filters );

		// Apply filters and get data.
		$filtered_data = $this->apply_report_filters( $report_type, $filters );

		wp_send_json_success( $filtered_data );
	}

	/**
	 * Export report via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function export_report() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$format      = isset( $_POST['format'] ) ? sanitize_text_field( wp_unslash( $_POST['format'] ) ) : 'csv';
		$date_range  = isset( $_POST['date_range'] ) ? sanitize_text_field( wp_unslash( $_POST['date_range'] ) ) : '30days';
		$start_date  = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date    = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$filters     = isset( $_POST['filters'] ) ? wp_unslash( $_POST['filters'] ) : array();

		// Validate format.
		$valid_formats = array( 'csv', 'xlsx', 'pdf' );
		if ( ! in_array( $format, $valid_formats, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid export format.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Process date range.
		$dates = $this->process_date_range( $date_range, $start_date, $end_date );

		// Sanitize filters.
		$filters = $this->sanitize_filters( $filters );

		// Generate export file.
		$file_url = $this->generate_export_file( $report_type, $format, $dates, $filters );

		if ( ! $file_url ) {
			wp_send_json_error( array( 'message' => __( 'Failed to generate export file.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success(
			array(
				'download_url' => $file_url,
				'filename'     => basename( $file_url ),
			)
		);
	}

	/**
	 * Generate PDF report via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function generate_pdf_report() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$template    = isset( $_POST['template'] ) ? sanitize_text_field( wp_unslash( $_POST['template'] ) ) : 'default';

		// Generate PDF.
		$pdf_url = $this->generate_pdf( $report_type, $template );

		if ( ! $pdf_url ) {
			wp_send_json_error( array( 'message' => __( 'Failed to generate PDF report.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success(
			array(
				'pdf_url'  => $pdf_url,
				'filename' => basename( $pdf_url ),
			)
		);
	}

	/**
	 * Schedule report via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function schedule_report() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$report_type = isset( $_POST['report_type'] ) ? sanitize_text_field( wp_unslash( $_POST['report_type'] ) ) : '';
		$frequency   = isset( $_POST['frequency'] ) ? sanitize_text_field( wp_unslash( $_POST['frequency'] ) ) : 'weekly';
		$recipients  = isset( $_POST['recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['recipients'] ) ) : '';

		// Validate frequency.
		$valid_frequencies = array( 'daily', 'weekly', 'monthly' );
		if ( ! in_array( $frequency, $valid_frequencies, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid frequency.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Validate recipients.
		$emails = array_map( 'trim', explode( ',', $recipients ) );
		$valid_emails = array_filter( $emails, 'is_email' );

		if ( empty( $valid_emails ) ) {
			wp_send_json_error( array( 'message' => __( 'Please provide valid email addresses.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Schedule the report.
		$scheduled = $this->schedule_email_report( $report_type, $frequency, $valid_emails );

		if ( ! $scheduled ) {
			wp_send_json_error( array( 'message' => __( 'Failed to schedule report.', 'wc-advanced-reporting' ) ) );
			return;
		}

		wp_send_json_success( array( 'message' => __( 'Report scheduled successfully.', 'wc-advanced-reporting' ) ) );
	}

	/**
	 * Save settings via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function save_settings() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability( 'manage_options' ) ) {
			return;
		}

		$settings_tab = isset( $_POST['settings_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['settings_tab'] ) ) : '';
		$settings     = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();

		// Validate settings tab.
		$valid_tabs = array( 'general', 'costs', 'email', 'advanced' );
		if ( ! in_array( $settings_tab, $valid_tabs, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings tab.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Get settings instance.
		$settings_instance = WC_Advanced_Reporting::get_instance()->settings;

		// Sanitize and save settings.
		switch ( $settings_tab ) {
			case 'general':
				$sanitized = $settings_instance->sanitize_general_settings( $settings );
				update_option( 'wcar_general_settings', $sanitized );
				break;

			case 'costs':
				$sanitized = $settings_instance->sanitize_cost_settings( $settings );
				update_option( 'wcar_cost_settings', $sanitized );
				break;

			case 'email':
				$sanitized = $settings_instance->sanitize_email_settings( $settings );
				update_option( 'wcar_email_settings', $sanitized );
				break;

			case 'advanced':
				$sanitized = $settings_instance->sanitize_advanced_settings( $settings );
				update_option( 'wcar_advanced_settings', $sanitized );
				break;
		}

		/**
		 * Fires after settings are saved via AJAX.
		 *
		 * @since 1.0.0
		 * @param string $settings_tab Settings tab.
		 * @param array  $sanitized    Sanitized settings.
		 */
		do_action( 'wcar_ajax_settings_saved', $settings_tab, $sanitized );

		wp_send_json_success( array( 'message' => __( 'Settings saved successfully.', 'wc-advanced-reporting' ) ) );
	}

	/**
	 * Clear cache via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function clear_cache() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability( 'manage_options' ) ) {
			return;
		}

		// Clear all caches.
		$this->clear_all_caches();

		wp_send_json_success( array( 'message' => __( 'Cache cleared successfully.', 'wc-advanced-reporting' ) ) );
	}

	/**
	 * Reset settings via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function reset_settings() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability( 'manage_options' ) ) {
			return;
		}

		// Confirm action.
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';

		if ( 'yes' !== $confirm ) {
			wp_send_json_error( array( 'message' => __( 'Please confirm the reset action.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Reset all settings to defaults.
		delete_option( 'wcar_general_settings' );
		delete_option( 'wcar_cost_settings' );
		delete_option( 'wcar_email_settings' );
		delete_option( 'wcar_advanced_settings' );

		// Re-initialize default settings.
		wcar_set_default_options();

		wp_send_json_success( array( 'message' => __( 'Settings reset to defaults.', 'wc-advanced-reporting' ) ) );
	}

	/**
	 * Optimize database via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function optimize_database() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability( 'manage_options' ) ) {
			return;
		}

		global $wpdb;

		// Optimize plugin tables.
		$tables = array(
			$wpdb->prefix . 'wcar_reports_cache',
		);

		foreach ( $tables as $table ) {
			$wpdb->query( $wpdb->prepare( 'OPTIMIZE TABLE %s', $table ) );
		}

		// Clear old cache entries.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}wcar_reports_cache WHERE expires_at < %s",
				current_time( 'mysql' )
			)
		);

		wp_send_json_success( array( 'message' => __( 'Database optimized successfully.', 'wc-advanced-reporting' ) ) );
	}

	/**
	 * Search products via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function search_products() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$search_term = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$limit       = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 10;

		if ( strlen( $search_term ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Search term too short.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Search products.
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			's'              => $search_term,
			'posts_per_page' => $limit,
		);

		$products = get_posts( $args );
		$results = array();

		foreach ( $products as $product ) {
			$product_obj = wc_get_product( $product->ID );
			$results[] = array(
				'id'    => $product->ID,
				'title' => $product->post_title,
				'sku'   => $product_obj->get_sku(),
				'price' => $product_obj->get_price(),
				'stock' => $product_obj->get_stock_quantity(),
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * Search customers via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function search_customers() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$search_term = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$limit       = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 10;

		if ( strlen( $search_term ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Search term too short.', 'wc-advanced-reporting' ) ) );
			return;
		}

		// Search customers.
		$args = array(
			'search'         => '*' . $search_term . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'number'         => $limit,
			'role__in'       => array( 'customer', 'subscriber' ),
		);

		$user_query = new WP_User_Query( $args );
		$customers = $user_query->get_results();
		$results = array();

		foreach ( $customers as $customer ) {
			$results[] = array(
				'id'           => $customer->ID,
				'display_name' => $customer->display_name,
				'email'        => $customer->user_email,
				'orders'       => wc_get_customer_order_count( $customer->ID ),
				'total_spent'  => wc_get_customer_total_spent( $customer->ID ),
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * Search orders via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function search_orders() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$search_term = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$limit       = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 10;

		// Search by order ID or customer.
		$args = array(
			'limit'  => $limit,
			'type'   => 'shop_order',
			'status' => array_keys( wc_get_order_statuses() ),
		);

		if ( is_numeric( $search_term ) ) {
			$args['include'] = array( absint( $search_term ) );
		} else {
			$args['customer'] = $search_term;
		}

		$orders = wc_get_orders( $args );
		$results = array();

		foreach ( $orders as $order ) {
			$results[] = array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'date'     => $order->get_date_created()->format( 'Y-m-d H:i:s' ),
				'customer' => $order->get_formatted_billing_full_name(),
				'total'    => $order->get_total(),
				'status'   => $order->get_status(),
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * Get live sales data via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_live_sales() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		// Get live sales data for the last hour.
		$live_data = array(
			'sales_today'    => $this->get_today_sales(),
			'orders_today'   => $this->get_today_orders(),
			'recent_orders'  => $this->get_recent_orders( 5 ),
			'active_carts'   => $this->get_active_carts_count(),
			'online_visitors' => $this->get_online_visitors_count(),
		);

		wp_send_json_success( $live_data );
	}

	/**
	 * Get notifications via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function get_notifications() {
		// Verify nonce and capability.
		if ( ! $this->verify_nonce() || ! $this->check_capability() ) {
			return;
		}

		$notifications = array();

		// Check for low stock products.
		$low_stock = $this->get_low_stock_products();
		if ( ! empty( $low_stock ) ) {
			$notifications[] = array(
				'type'    => 'warning',
				'message' => sprintf(
					/* translators: %d: Number of products */
					_n( '%d product is low in stock', '%d products are low in stock', count( $low_stock ), 'wc-advanced-reporting' ),
					count( $low_stock )
				),
				'action'  => admin_url( 'admin.php?page=wcar-inventory' ),
			);
		}

		// Check for pending orders.
		$pending_orders = $this->get_pending_orders_count();
		if ( $pending_orders > 0 ) {
			$notifications[] = array(
				'type'    => 'info',
				'message' => sprintf(
					/* translators: %d: Number of orders */
					_n( '%d order pending review', '%d orders pending review', $pending_orders, 'wc-advanced-reporting' ),
					$pending_orders
				),
				'action'  => admin_url( 'edit.php?post_type=shop_order' ),
			);
		}

		/**
		 * Filter notifications.
		 *
		 * @since 1.0.0
		 * @param array $notifications Notifications array.
		 */
		$notifications = apply_filters( 'wcar_ajax_notifications', $notifications );

		wp_send_json_success( $notifications );
	}

	/**
	 * Process date range.
	 *
	 * @since 1.0.0
	 * @param string $preset     Date range preset.
	 * @param string $start_date Start date.
	 * @param string $end_date   End date.
	 * @return array
	 */
	private function process_date_range( $preset, $start_date = '', $end_date = '' ) {
		if ( 'custom' === $preset ) {
			return array(
				'start_date' => sanitize_text_field( $start_date ),
				'end_date'   => sanitize_text_field( $end_date ),
			);
		}

		$end = gmdate( 'Y-m-d' );
		$start = gmdate( 'Y-m-d' );

		switch ( $preset ) {
			case 'today':
				// Both dates are today.
				break;
			case 'yesterday':
				$start = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
				$end = $start;
				break;
			case '7days':
				$start = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
				break;
			case '30days':
				$start = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
				break;
			case 'this_month':
				$start = gmdate( 'Y-m-01' );
				break;
			case 'last_month':
				$start = gmdate( 'Y-m-01', strtotime( 'first day of last month' ) );
				$end = gmdate( 'Y-m-t', strtotime( 'last day of last month' ) );
				break;
			case 'this_year':
				$start = gmdate( 'Y-01-01' );
				break;
		}

		return array(
			'start_date' => $start,
			'end_date'   => $end,
		);
	}

	/**
	 * Sanitize filter values.
	 *
	 * @since 1.0.0
	 * @param array $filters Raw filter values.
	 * @return array
	 */
	private function sanitize_filters( $filters ) {
		$sanitized = array();

		foreach ( $filters as $key => $value ) {
			$key = sanitize_key( $key );

			if ( is_array( $value ) ) {
				$sanitized[ $key ] = array_map( 'sanitize_text_field', $value );
			} else {
				$sanitized[ $key ] = sanitize_text_field( $value );
			}
		}

		return $sanitized;
	}

	/**
	 * Get KPI data.
	 *
	 * @since 1.0.0
	 * @param array $dates Date range.
	 * @return array
	 */
	private function get_kpi_data( $dates ) {
		// This would normally query the database.
		// For now, return sample data.
		return array(
			'revenue'          => 25750.50,
			'orders'           => 187,
			'avg_order_value'  => 137.70,
			'new_customers'    => 62,
			'returning_customers' => 125,
			'conversion_rate'  => 3.2,
		);
	}

	/**
	 * Get chart data.
	 *
	 * @since 1.0.0
	 * @param array $dates Date range.
	 * @return array
	 */
	private function get_chart_data( $dates ) {
		// Sample chart data.
		return array(
			'sales' => array(
				'labels' => array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ),
				'data'   => array( 2100, 2400, 1800, 2900, 3200, 2600, 3100 ),
			),
			'orders' => array(
				'labels' => array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ),
				'data'   => array( 18, 22, 15, 28, 31, 25, 29 ),
			),
		);
	}

	/**
	 * Get recent orders.
	 *
	 * @since 1.0.0
	 * @param int $limit Number of orders.
	 * @return array
	 */
	private function get_recent_orders( $limit = 10 ) {
		$orders = wc_get_orders(
			array(
				'limit'   => $limit,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		$result = array();

		foreach ( $orders as $order ) {
			$result[] = array(
				'id'       => $order->get_id(),
				'date'     => $order->get_date_created()->format( 'Y-m-d H:i:s' ),
				'customer' => $order->get_formatted_billing_full_name(),
				'total'    => $order->get_total(),
				'status'   => $order->get_status(),
			);
		}

		return $result;
	}

	/**
	 * Get top products.
	 *
	 * @since 1.0.0
	 * @param array $dates Date range.
	 * @param int   $limit Number of products.
	 * @return array
	 */
	private function get_top_products( $dates, $limit = 5 ) {
		// Sample data - replace with actual queries.
		return array(
			array( 'name' => 'Product A', 'sales' => 145, 'revenue' => 4350.00 ),
			array( 'name' => 'Product B', 'sales' => 98, 'revenue' => 2940.00 ),
			array( 'name' => 'Product C', 'sales' => 87, 'revenue' => 2610.00 ),
			array( 'name' => 'Product D', 'sales' => 76, 'revenue' => 2280.00 ),
			array( 'name' => 'Product E', 'sales' => 54, 'revenue' => 1620.00 ),
		);
	}

	/**
	 * Get top customers.
	 *
	 * @since 1.0.0
	 * @param array $dates Date range.
	 * @param int   $limit Number of customers.
	 * @return array
	 */
	private function get_top_customers( $dates, $limit = 5 ) {
		// Sample data - replace with actual queries.
		return array(
			array( 'name' => 'John Doe', 'orders' => 8, 'total_spent' => 1240.00 ),
			array( 'name' => 'Jane Smith', 'orders' => 6, 'total_spent' => 980.00 ),
			array( 'name' => 'Bob Johnson', 'orders' => 5, 'total_spent' => 750.00 ),
			array( 'name' => 'Alice Brown', 'orders' => 4, 'total_spent' => 620.00 ),
			array( 'name' => 'Charlie Davis', 'orders' => 3, 'total_spent' => 450.00 ),
		);
	}

	/**
	 * Clear all caches.
	 *
	 * @since 1.0.0
	 */
	private function clear_all_caches() {
		global $wpdb;

		// Clear database cache.
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wcar_reports_cache" );

		// Clear transients.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wcar_%'" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_wcar_%'" );

		/**
		 * Fires when cache is cleared.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_cache_cleared' );
	}

	/**
	 * Additional helper methods would go here...
	 * These are placeholder methods that would be implemented with actual logic.
	 */

	private function render_sales_widget() {
		return '<div>Sales Widget Content</div>';
	}

	private function render_products_widget() {
		return '<div>Products Widget Content</div>';
	}

	private function render_customers_widget() {
		return '<div>Customers Widget Content</div>';
	}

	private function get_sales_chart_data( $dates ) {
		return array( 'labels' => array(), 'data' => array() );
	}

	private function get_orders_chart_data( $dates ) {
		return array( 'labels' => array(), 'data' => array() );
	}

	private function get_customers_chart_data( $dates ) {
		return array( 'labels' => array(), 'data' => array() );
	}

	private function get_products_chart_data( $dates ) {
		return array( 'labels' => array(), 'data' => array() );
	}

	private function generate_report_data( $type, $tab, $dates, $filters ) {
		return array( 'data' => array() );
	}

	private function generate_chart_data( $type, $id, $dates ) {
		return array( 'labels' => array(), 'data' => array() );
	}

	private function generate_table_data( $type, $id, $page, $per_page, $order_by, $order ) {
		return array( 'data' => array(), 'total' => 0 );
	}

	private function apply_report_filters( $type, $filters ) {
		return array( 'data' => array() );
	}

	private function generate_export_file( $type, $format, $dates, $filters ) {
		return '';
	}

	private function generate_pdf( $type, $template ) {
		return '';
	}

	private function schedule_email_report( $type, $frequency, $emails ) {
		return true;
	}

	private function get_today_sales() {
		return 3450.00;
	}

	private function get_today_orders() {
		return 28;
	}

	private function get_active_carts_count() {
		return 12;
	}

	private function get_online_visitors_count() {
		return 45;
	}

	private function get_low_stock_products() {
		return array();
	}

	private function get_pending_orders_count() {
		return 0;
	}
}