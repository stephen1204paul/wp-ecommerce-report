<?php
/**
 * Admin class for WC Advanced Reporting.
 *
 * @package WC_Advanced_Reporting
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 *
 * @class WCAR_Admin
 * @since 1.0.0
 */
class WCAR_Admin {

	/**
	 * Admin menu pages.
	 *
	 * @var array
	 * @since 1.0.0
	 */
	private $menu_pages = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Add admin menu.
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 55 );

		// Handle admin notices.
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );

		// Save settings.
		add_action( 'admin_post_wcar_save_settings', array( $this, 'save_settings' ) );

		// Add dashboard widgets.
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widgets' ) );

		// Handle CSV exports.
		add_action( 'admin_init', array( $this, 'handle_csv_export' ) );

		// Add help tabs.
		add_action( 'current_screen', array( $this, 'add_help_tabs' ) );

		// Handle admin redirects.
		add_action( 'admin_init', array( $this, 'handle_redirects' ) );

		/**
		 * Fires after admin class is constructed.
		 *
		 * @since 1.0.0
		 * @param WCAR_Admin $admin Admin instance.
		 */
		do_action( 'wcar_admin_init', $this );
	}

	/**
	 * Add admin menu.
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		// Check if WooCommerce menu exists.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Add main menu under WooCommerce.
		$main_page = add_submenu_page(
			'woocommerce',
			__( 'Advanced Reporting', 'wc-advanced-reporting' ),
			__( 'Advanced Reports', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wc-advanced-reporting',
			array( $this, 'render_dashboard_page' ),
			2
		);

		// Store main page for later reference.
		$this->menu_pages['dashboard'] = $main_page;

		// Add dashboard as first submenu (duplicate to rename).
		add_submenu_page(
			'wc-advanced-reporting',
			__( 'Dashboard', 'wc-advanced-reporting' ),
			__( 'Dashboard', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wc-advanced-reporting',
			array( $this, 'render_dashboard_page' )
		);

		// Add Sales submenu.
		$this->menu_pages['sales'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Sales Reports', 'wc-advanced-reporting' ),
			__( 'Sales', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-sales',
			array( $this, 'render_sales_page' )
		);

		// Add Customers submenu.
		$this->menu_pages['customers'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Customer Reports', 'wc-advanced-reporting' ),
			__( 'Customers', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-customers',
			array( $this, 'render_customers_page' )
		);

		// Add Inventory submenu.
		$this->menu_pages['inventory'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Inventory Reports', 'wc-advanced-reporting' ),
			__( 'Inventory', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-inventory',
			array( $this, 'render_inventory_page' )
		);

		// Add Profits submenu.
		$this->menu_pages['profits'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Profit Reports', 'wc-advanced-reporting' ),
			__( 'Profits', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-profits',
			array( $this, 'render_profits_page' )
		);

		// Add Marketing submenu.
		$this->menu_pages['marketing'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Marketing Reports', 'wc-advanced-reporting' ),
			__( 'Marketing', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-marketing',
			array( $this, 'render_marketing_page' )
		);

		// Add Settings submenu.
		$this->menu_pages['settings'] = add_submenu_page(
			'wc-advanced-reporting',
			__( 'Settings', 'wc-advanced-reporting' ),
			__( 'Settings', 'wc-advanced-reporting' ),
			'manage_woocommerce',
			'wcar-settings',
			array( $this, 'render_settings_page' )
		);

		// Remove duplicate main menu.
		remove_submenu_page( 'wc-advanced-reporting', 'wc-advanced-reporting' );

		/**
		 * Fires after admin menu is added.
		 *
		 * @since 1.0.0
		 * @param array $menu_pages Array of menu page hooks.
		 */
		do_action( 'wcar_admin_menu_added', $this->menu_pages );
	}

	/**
	 * Render dashboard page.
	 *
	 * @since 1.0.0
	 */
	public function render_dashboard_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		// Get date range.
		$date_range = $this->get_date_range();

		// Get dashboard data.
		$dashboard_data = $this->get_dashboard_data( $date_range );

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php
			/**
			 * Fires before dashboard content.
			 *
			 * @since 1.0.0
			 */
			do_action( 'wcar_before_dashboard_content' );
			?>

			<div class="wcar-dashboard">
				<!-- Date Range Selector -->
				<div class="wcar-date-range-selector">
					<form method="get" action="">
						<input type="hidden" name="page" value="wc-advanced-reporting" />
						<label for="wcar-date-range"><?php esc_html_e( 'Date Range:', 'wc-advanced-reporting' ); ?></label>
						<select name="date_range" id="wcar-date-range">
							<option value="today" <?php selected( $date_range['preset'], 'today' ); ?>><?php esc_html_e( 'Today', 'wc-advanced-reporting' ); ?></option>
							<option value="yesterday" <?php selected( $date_range['preset'], 'yesterday' ); ?>><?php esc_html_e( 'Yesterday', 'wc-advanced-reporting' ); ?></option>
							<option value="7days" <?php selected( $date_range['preset'], '7days' ); ?>><?php esc_html_e( 'Last 7 Days', 'wc-advanced-reporting' ); ?></option>
							<option value="30days" <?php selected( $date_range['preset'], '30days' ); ?>><?php esc_html_e( 'Last 30 Days', 'wc-advanced-reporting' ); ?></option>
							<option value="this_month" <?php selected( $date_range['preset'], 'this_month' ); ?>><?php esc_html_e( 'This Month', 'wc-advanced-reporting' ); ?></option>
							<option value="last_month" <?php selected( $date_range['preset'], 'last_month' ); ?>><?php esc_html_e( 'Last Month', 'wc-advanced-reporting' ); ?></option>
							<option value="this_year" <?php selected( $date_range['preset'], 'this_year' ); ?>><?php esc_html_e( 'This Year', 'wc-advanced-reporting' ); ?></option>
							<option value="custom" <?php selected( $date_range['preset'], 'custom' ); ?>><?php esc_html_e( 'Custom Range', 'wc-advanced-reporting' ); ?></option>
						</select>

						<span class="wcar-custom-date-range" <?php echo 'custom' !== $date_range['preset'] ? 'style="display:none;"' : ''; ?>>
							<input type="text" name="start_date" value="<?php echo esc_attr( $date_range['start_date'] ); ?>" class="wcar-datepicker" placeholder="<?php esc_attr_e( 'Start Date', 'wc-advanced-reporting' ); ?>" />
							<span><?php esc_html_e( 'to', 'wc-advanced-reporting' ); ?></span>
							<input type="text" name="end_date" value="<?php echo esc_attr( $date_range['end_date'] ); ?>" class="wcar-datepicker" placeholder="<?php esc_attr_e( 'End Date', 'wc-advanced-reporting' ); ?>" />
						</span>

						<button type="submit" class="button button-primary"><?php esc_html_e( 'Update', 'wc-advanced-reporting' ); ?></button>
						<button type="button" class="button wcar-export-dashboard" data-export-type="dashboard"><?php esc_html_e( 'Export', 'wc-advanced-reporting' ); ?></button>
					</form>
				</div>

				<!-- KPI Cards -->
				<div class="wcar-kpi-cards">
					<div class="wcar-kpi-card">
						<h3><?php esc_html_e( 'Total Revenue', 'wc-advanced-reporting' ); ?></h3>
						<div class="wcar-kpi-value"><?php echo wp_kses_post( wc_price( $dashboard_data['total_revenue'] ) ); ?></div>
						<div class="wcar-kpi-change <?php echo $dashboard_data['revenue_change'] >= 0 ? 'positive' : 'negative'; ?>">
							<?php echo esc_html( number_format( $dashboard_data['revenue_change'], 1 ) . '%' ); ?>
						</div>
					</div>

					<div class="wcar-kpi-card">
						<h3><?php esc_html_e( 'Total Orders', 'wc-advanced-reporting' ); ?></h3>
						<div class="wcar-kpi-value"><?php echo esc_html( number_format( $dashboard_data['total_orders'] ) ); ?></div>
						<div class="wcar-kpi-change <?php echo $dashboard_data['orders_change'] >= 0 ? 'positive' : 'negative'; ?>">
							<?php echo esc_html( number_format( $dashboard_data['orders_change'], 1 ) . '%' ); ?>
						</div>
					</div>

					<div class="wcar-kpi-card">
						<h3><?php esc_html_e( 'Average Order Value', 'wc-advanced-reporting' ); ?></h3>
						<div class="wcar-kpi-value"><?php echo wp_kses_post( wc_price( $dashboard_data['avg_order_value'] ) ); ?></div>
						<div class="wcar-kpi-change <?php echo $dashboard_data['aov_change'] >= 0 ? 'positive' : 'negative'; ?>">
							<?php echo esc_html( number_format( $dashboard_data['aov_change'], 1 ) . '%' ); ?>
						</div>
					</div>

					<div class="wcar-kpi-card">
						<h3><?php esc_html_e( 'New Customers', 'wc-advanced-reporting' ); ?></h3>
						<div class="wcar-kpi-value"><?php echo esc_html( number_format( $dashboard_data['new_customers'] ) ); ?></div>
						<div class="wcar-kpi-change <?php echo $dashboard_data['customers_change'] >= 0 ? 'positive' : 'negative'; ?>">
							<?php echo esc_html( number_format( $dashboard_data['customers_change'], 1 ) . '%' ); ?>
						</div>
					</div>
				</div>

				<!-- Charts Section -->
				<div class="wcar-charts-section">
					<div class="wcar-chart-container">
						<h2><?php esc_html_e( 'Sales Trend', 'wc-advanced-reporting' ); ?></h2>
						<canvas id="wcar-sales-chart"></canvas>
					</div>

					<div class="wcar-chart-container">
						<h2><?php esc_html_e( 'Top Products', 'wc-advanced-reporting' ); ?></h2>
						<canvas id="wcar-products-chart"></canvas>
					</div>
				</div>

				<!-- Recent Orders Table -->
				<div class="wcar-recent-orders">
					<h2><?php esc_html_e( 'Recent Orders', 'wc-advanced-reporting' ); ?></h2>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Order', 'wc-advanced-reporting' ); ?></th>
								<th><?php esc_html_e( 'Date', 'wc-advanced-reporting' ); ?></th>
								<th><?php esc_html_e( 'Customer', 'wc-advanced-reporting' ); ?></th>
								<th><?php esc_html_e( 'Status', 'wc-advanced-reporting' ); ?></th>
								<th><?php esc_html_e( 'Total', 'wc-advanced-reporting' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $dashboard_data['recent_orders'] as $order ) : ?>
								<tr>
									<td>
										<a href="<?php echo esc_url( $order['edit_url'] ); ?>">
											#<?php echo esc_html( $order['id'] ); ?>
										</a>
									</td>
									<td><?php echo esc_html( $order['date'] ); ?></td>
									<td><?php echo esc_html( $order['customer'] ); ?></td>
									<td><mark class="order-status status-<?php echo esc_attr( $order['status'] ); ?>"><?php echo esc_html( $order['status_label'] ); ?></mark></td>
									<td><?php echo wp_kses_post( wc_price( $order['total'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<?php
			/**
			 * Fires after dashboard content.
			 *
			 * @since 1.0.0
			 */
			do_action( 'wcar_after_dashboard_content' );
			?>
		</div>
		<?php
	}

	/**
	 * Render sales page.
	 *
	 * @since 1.0.0
	 */
	public function render_sales_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wcar-sales-reports">
				<div class="nav-tab-wrapper">
					<a href="#overview" class="nav-tab nav-tab-active"><?php esc_html_e( 'Overview', 'wc-advanced-reporting' ); ?></a>
					<a href="#by-date" class="nav-tab"><?php esc_html_e( 'By Date', 'wc-advanced-reporting' ); ?></a>
					<a href="#by-product" class="nav-tab"><?php esc_html_e( 'By Product', 'wc-advanced-reporting' ); ?></a>
					<a href="#by-category" class="nav-tab"><?php esc_html_e( 'By Category', 'wc-advanced-reporting' ); ?></a>
					<a href="#by-coupon" class="nav-tab"><?php esc_html_e( 'By Coupon', 'wc-advanced-reporting' ); ?></a>
				</div>

				<div class="wcar-tab-content">
					<!-- Tab content will be loaded via AJAX -->
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render customers page.
	 *
	 * @since 1.0.0
	 */
	public function render_customers_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wcar-customer-reports">
				<div class="nav-tab-wrapper">
					<a href="#overview" class="nav-tab nav-tab-active"><?php esc_html_e( 'Overview', 'wc-advanced-reporting' ); ?></a>
					<a href="#new-vs-returning" class="nav-tab"><?php esc_html_e( 'New vs Returning', 'wc-advanced-reporting' ); ?></a>
					<a href="#lifetime-value" class="nav-tab"><?php esc_html_e( 'Lifetime Value', 'wc-advanced-reporting' ); ?></a>
					<a href="#geographic" class="nav-tab"><?php esc_html_e( 'Geographic', 'wc-advanced-reporting' ); ?></a>
					<a href="#segments" class="nav-tab"><?php esc_html_e( 'Segments', 'wc-advanced-reporting' ); ?></a>
				</div>

				<div class="wcar-tab-content">
					<!-- Tab content will be loaded via AJAX -->
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render inventory page.
	 *
	 * @since 1.0.0
	 */
	public function render_inventory_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wcar-inventory-reports">
				<div class="nav-tab-wrapper">
					<a href="#stock-levels" class="nav-tab nav-tab-active"><?php esc_html_e( 'Stock Levels', 'wc-advanced-reporting' ); ?></a>
					<a href="#low-stock" class="nav-tab"><?php esc_html_e( 'Low Stock', 'wc-advanced-reporting' ); ?></a>
					<a href="#out-of-stock" class="nav-tab"><?php esc_html_e( 'Out of Stock', 'wc-advanced-reporting' ); ?></a>
					<a href="#stock-value" class="nav-tab"><?php esc_html_e( 'Stock Value', 'wc-advanced-reporting' ); ?></a>
					<a href="#turnover" class="nav-tab"><?php esc_html_e( 'Inventory Turnover', 'wc-advanced-reporting' ); ?></a>
				</div>

				<div class="wcar-tab-content">
					<!-- Tab content will be loaded via AJAX -->
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render profits page.
	 *
	 * @since 1.0.0
	 */
	public function render_profits_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wcar-profit-reports">
				<div class="nav-tab-wrapper">
					<a href="#overview" class="nav-tab nav-tab-active"><?php esc_html_e( 'Overview', 'wc-advanced-reporting' ); ?></a>
					<a href="#gross-profit" class="nav-tab"><?php esc_html_e( 'Gross Profit', 'wc-advanced-reporting' ); ?></a>
					<a href="#net-profit" class="nav-tab"><?php esc_html_e( 'Net Profit', 'wc-advanced-reporting' ); ?></a>
					<a href="#margins" class="nav-tab"><?php esc_html_e( 'Profit Margins', 'wc-advanced-reporting' ); ?></a>
					<a href="#costs" class="nav-tab"><?php esc_html_e( 'Cost Analysis', 'wc-advanced-reporting' ); ?></a>
				</div>

				<div class="wcar-tab-content">
					<!-- Tab content will be loaded via AJAX -->
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render marketing page.
	 *
	 * @since 1.0.0
	 */
	public function render_marketing_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		?>
		<div class="wrap wcar-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wcar-marketing-reports">
				<div class="nav-tab-wrapper">
					<a href="#conversion" class="nav-tab nav-tab-active"><?php esc_html_e( 'Conversion Rates', 'wc-advanced-reporting' ); ?></a>
					<a href="#campaigns" class="nav-tab"><?php esc_html_e( 'Campaigns', 'wc-advanced-reporting' ); ?></a>
					<a href="#channels" class="nav-tab"><?php esc_html_e( 'Traffic Channels', 'wc-advanced-reporting' ); ?></a>
					<a href="#abandoned" class="nav-tab"><?php esc_html_e( 'Abandoned Carts', 'wc-advanced-reporting' ); ?></a>
					<a href="#roi" class="nav-tab"><?php esc_html_e( 'ROI Analysis', 'wc-advanced-reporting' ); ?></a>
				</div>

				<div class="wcar-tab-content">
					<!-- Tab content will be loaded via AJAX -->
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render settings page.
	 *
	 * @since 1.0.0
	 */
	public function render_settings_page() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-advanced-reporting' ) );
		}

		// Get settings instance.
		$settings = WC_Advanced_Reporting::get_instance()->settings;

		// Render settings page.
		$settings->render_settings_page();
	}

	/**
	 * Save settings.
	 *
	 * @since 1.0.0
	 */
	public function save_settings() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'wc-advanced-reporting' ) );
		}

		// Verify nonce.
		if ( ! isset( $_POST['wcar_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wcar_settings_nonce'] ) ), 'wcar_save_settings' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'wc-advanced-reporting' ) );
		}

		// Get active tab.
		$active_tab = isset( $_POST['wcar_active_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['wcar_active_tab'] ) ) : 'general';

		// Save settings based on active tab.
		$settings = WC_Advanced_Reporting::get_instance()->settings;
		$settings->save_settings( $active_tab );

		// Redirect back to settings page.
		$redirect_url = add_query_arg(
			array(
				'page'    => 'wcar-settings',
				'tab'     => $active_tab,
				'updated' => 'true',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Display admin notices.
	 *
	 * @since 1.0.0
	 */
	public function admin_notices() {
		// Display settings saved notice.
		if ( isset( $_GET['page'] ) && 'wcar-settings' === $_GET['page'] && isset( $_GET['updated'] ) && 'true' === $_GET['updated'] ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Settings saved successfully.', 'wc-advanced-reporting' ); ?></p>
			</div>
			<?php
		}

		/**
		 * Fires when displaying admin notices.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_admin_notices' );
	}

	/**
	 * Add dashboard widgets.
	 *
	 * @since 1.0.0
	 */
	public function add_dashboard_widgets() {
		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Add sales widget.
		wp_add_dashboard_widget(
			'wcar_dashboard_sales',
			__( 'WooCommerce Sales Overview', 'wc-advanced-reporting' ),
			array( $this, 'render_dashboard_sales_widget' )
		);

		// Add top products widget.
		wp_add_dashboard_widget(
			'wcar_dashboard_products',
			__( 'Top Products', 'wc-advanced-reporting' ),
			array( $this, 'render_dashboard_products_widget' )
		);

		/**
		 * Fires after dashboard widgets are added.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wcar_dashboard_widgets_added' );
	}

	/**
	 * Render dashboard sales widget.
	 *
	 * @since 1.0.0
	 */
	public function render_dashboard_sales_widget() {
		$sales_data = $this->get_quick_sales_data();

		?>
		<div class="wcar-dashboard-widget">
			<ul>
				<li>
					<strong><?php esc_html_e( 'Today:', 'wc-advanced-reporting' ); ?></strong>
					<?php echo wp_kses_post( wc_price( $sales_data['today'] ) ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'This Week:', 'wc-advanced-reporting' ); ?></strong>
					<?php echo wp_kses_post( wc_price( $sales_data['this_week'] ) ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'This Month:', 'wc-advanced-reporting' ); ?></strong>
					<?php echo wp_kses_post( wc_price( $sales_data['this_month'] ) ); ?>
				</li>
			</ul>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-advanced-reporting' ) ); ?>" class="button">
					<?php esc_html_e( 'View Full Report', 'wc-advanced-reporting' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render dashboard products widget.
	 *
	 * @since 1.0.0
	 */
	public function render_dashboard_products_widget() {
		$products = $this->get_top_products( 5 );

		?>
		<div class="wcar-dashboard-widget">
			<ol>
				<?php foreach ( $products as $product ) : ?>
					<li>
						<a href="<?php echo esc_url( get_edit_post_link( $product['id'] ) ); ?>">
							<?php echo esc_html( $product['name'] ); ?>
						</a>
						(<?php echo esc_html( $product['quantity'] ); ?> sold)
					</li>
				<?php endforeach; ?>
			</ol>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wcar-sales' ) ); ?>" class="button">
					<?php esc_html_e( 'View All Products', 'wc-advanced-reporting' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handle CSV export.
	 *
	 * @since 1.0.0
	 */
	public function handle_csv_export() {
		if ( ! isset( $_GET['wcar_export'] ) ) {
			return;
		}

		// Check permission.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to export reports.', 'wc-advanced-reporting' ) );
		}

		// Verify nonce.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wcar_export' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'wc-advanced-reporting' ) );
		}

		$export_type = sanitize_text_field( wp_unslash( $_GET['wcar_export'] ) );
		$date_range  = $this->get_date_range();

		// Generate export data based on type.
		$export_data = $this->generate_export_data( $export_type, $date_range );

		// Set headers for CSV download.
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=wcar-' . $export_type . '-' . gmdate( 'Y-m-d' ) . '.csv' );

		// Output CSV data.
		$output = fopen( 'php://output', 'w' );

		// Add BOM for Excel UTF-8 compatibility.
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		// Write headers.
		fputcsv( $output, $export_data['headers'] );

		// Write data.
		foreach ( $export_data['data'] as $row ) {
			fputcsv( $output, $row );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Add help tabs.
	 *
	 * @since 1.0.0
	 */
	public function add_help_tabs() {
		$screen = get_current_screen();

		if ( ! $screen || strpos( $screen->id, 'wc-advanced-reporting' ) === false ) {
			return;
		}

		// Add overview tab.
		$screen->add_help_tab(
			array(
				'id'      => 'wcar_overview',
				'title'   => __( 'Overview', 'wc-advanced-reporting' ),
				'content' => '<p>' . __( 'WC Advanced Reporting provides comprehensive analytics and insights for your WooCommerce store.', 'wc-advanced-reporting' ) . '</p>',
			)
		);

		// Add navigation tab.
		$screen->add_help_tab(
			array(
				'id'      => 'wcar_navigation',
				'title'   => __( 'Navigation', 'wc-advanced-reporting' ),
				'content' => '<p>' . __( 'Use the menu on the left to navigate between different report types. Each report type has multiple views available via tabs.', 'wc-advanced-reporting' ) . '</p>',
			)
		);

		// Add export tab.
		$screen->add_help_tab(
			array(
				'id'      => 'wcar_export',
				'title'   => __( 'Exporting Data', 'wc-advanced-reporting' ),
				'content' => '<p>' . __( 'You can export any report to CSV format by clicking the Export button. The exported data will respect your current filters and date range.', 'wc-advanced-reporting' ) . '</p>',
			)
		);

		// Set help sidebar.
		$screen->set_help_sidebar(
			'<p><strong>' . __( 'For more information:', 'wc-advanced-reporting' ) . '</strong></p>' .
			'<p><a href="https://example.com/docs" target="_blank">' . __( 'Documentation', 'wc-advanced-reporting' ) . '</a></p>' .
			'<p><a href="https://example.com/support" target="_blank">' . __( 'Support Forum', 'wc-advanced-reporting' ) . '</a></p>'
		);
	}

	/**
	 * Handle admin redirects.
	 *
	 * @since 1.0.0
	 */
	public function handle_redirects() {
		// Handle activation redirect.
		if ( get_option( 'wcar_activation_redirect', false ) ) {
			delete_option( 'wcar_activation_redirect' );

			if ( ! isset( $_GET['activate-multi'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=wc-advanced-reporting' ) );
				exit;
			}
		}
	}

	/**
	 * Get date range from request.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	private function get_date_range() {
		$preset = isset( $_GET['date_range'] ) ? sanitize_text_field( wp_unslash( $_GET['date_range'] ) ) : '30days';
		$start_date = '';
		$end_date = '';

		if ( 'custom' === $preset ) {
			$start_date = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '';
			$end_date = isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '';
		} else {
			// Calculate dates based on preset.
			$end_date = gmdate( 'Y-m-d' );

			switch ( $preset ) {
				case 'today':
					$start_date = gmdate( 'Y-m-d' );
					break;
				case 'yesterday':
					$start_date = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
					$end_date = $start_date;
					break;
				case '7days':
					$start_date = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
					break;
				case '30days':
					$start_date = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
					break;
				case 'this_month':
					$start_date = gmdate( 'Y-m-01' );
					break;
				case 'last_month':
					$start_date = gmdate( 'Y-m-01', strtotime( 'first day of last month' ) );
					$end_date = gmdate( 'Y-m-t', strtotime( 'last day of last month' ) );
					break;
				case 'this_year':
					$start_date = gmdate( 'Y-01-01' );
					break;
			}
		}

		return array(
			'preset'     => $preset,
			'start_date' => $start_date,
			'end_date'   => $end_date,
		);
	}

	/**
	 * Get dashboard data.
	 *
	 * @since 1.0.0
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_dashboard_data( $date_range ) {
		// This would normally query the database.
		// For now, return sample data.
		return array(
			'total_revenue'     => 15750.50,
			'revenue_change'    => 12.5,
			'total_orders'      => 125,
			'orders_change'     => 8.3,
			'avg_order_value'   => 126.00,
			'aov_change'        => 3.7,
			'new_customers'     => 45,
			'customers_change'  => -2.1,
			'recent_orders'     => $this->get_recent_orders( 5 ),
			'sales_chart_data'  => $this->get_sales_chart_data( $date_range ),
			'products_chart_data' => $this->get_products_chart_data( $date_range ),
		);
	}

	/**
	 * Get recent orders.
	 *
	 * @since 1.0.0
	 * @param int $limit Number of orders to retrieve.
	 * @return array
	 */
	private function get_recent_orders( $limit = 5 ) {
		$orders = array();

		// Sample data - replace with actual WC_Order queries.
		for ( $i = 1; $i <= $limit; $i++ ) {
			$orders[] = array(
				'id'           => 1000 + $i,
				'edit_url'     => admin_url( 'post.php?post=' . ( 1000 + $i ) . '&action=edit' ),
				'date'         => gmdate( 'Y-m-d H:i', strtotime( '-' . $i . ' hours' ) ),
				'customer'     => 'Customer ' . $i,
				'status'       => 'processing',
				'status_label' => __( 'Processing', 'wc-advanced-reporting' ),
				'total'        => 150.00 * $i,
			);
		}

		return $orders;
	}

	/**
	 * Get sales chart data.
	 *
	 * @since 1.0.0
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_sales_chart_data( $date_range ) {
		// Sample data - replace with actual data queries.
		return array(
			'labels' => array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ),
			'data'   => array( 1200, 1900, 1500, 2100, 2400, 1800, 2200 ),
		);
	}

	/**
	 * Get products chart data.
	 *
	 * @since 1.0.0
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_products_chart_data( $date_range ) {
		// Sample data - replace with actual data queries.
		return array(
			'labels' => array( 'Product A', 'Product B', 'Product C', 'Product D', 'Product E' ),
			'data'   => array( 45, 30, 25, 20, 15 ),
		);
	}

	/**
	 * Get quick sales data for widget.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	private function get_quick_sales_data() {
		// Sample data - replace with actual queries.
		return array(
			'today'      => 850.00,
			'this_week'  => 5200.00,
			'this_month' => 18500.00,
		);
	}

	/**
	 * Get top products.
	 *
	 * @since 1.0.0
	 * @param int $limit Number of products.
	 * @return array
	 */
	private function get_top_products( $limit = 5 ) {
		// Sample data - replace with actual queries.
		$products = array();

		for ( $i = 1; $i <= $limit; $i++ ) {
			$products[] = array(
				'id'       => 100 + $i,
				'name'     => 'Product ' . $i,
				'quantity' => 50 - ( $i * 5 ),
			);
		}

		return $products;
	}

	/**
	 * Generate export data.
	 *
	 * @since 1.0.0
	 * @param string $type Export type.
	 * @param array  $date_range Date range.
	 * @return array
	 */
	private function generate_export_data( $type, $date_range ) {
		// Sample export data structure.
		$headers = array();
		$data = array();

		switch ( $type ) {
			case 'dashboard':
				$headers = array( 'Metric', 'Value', 'Change %' );
				$data = array(
					array( 'Total Revenue', '15750.50', '12.5' ),
					array( 'Total Orders', '125', '8.3' ),
					array( 'Average Order Value', '126.00', '3.7' ),
					array( 'New Customers', '45', '-2.1' ),
				);
				break;

			case 'sales':
				$headers = array( 'Date', 'Orders', 'Revenue', 'Average Order Value' );
				// Add sample sales data.
				break;

			case 'customers':
				$headers = array( 'Customer', 'Email', 'Orders', 'Total Spent', 'Date Registered' );
				// Add sample customer data.
				break;

			default:
				$headers = array( 'ID', 'Data' );
				$data = array( array( '1', 'Sample Data' ) );
				break;
		}

		/**
		 * Filter export data.
		 *
		 * @since 1.0.0
		 * @param array  $export_data Export data array.
		 * @param string $type        Export type.
		 * @param array  $date_range  Date range.
		 */
		return apply_filters(
			'wcar_export_data',
			array(
				'headers' => $headers,
				'data'    => $data,
			),
			$type,
			$date_range
		);
	}
}