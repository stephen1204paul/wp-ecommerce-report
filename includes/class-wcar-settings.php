<?php
/**
 * Settings class for WC Advanced Reporting.
 *
 * @package WC_Advanced_Reporting
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings class.
 *
 * @class WCAR_Settings
 * @since 1.0.0
 */
class WCAR_Settings {

	/**
	 * Settings tabs.
	 *
	 * @var array
	 * @since 1.0.0
	 */
	private $tabs = array();

	/**
	 * Current settings values.
	 *
	 * @var array
	 * @since 1.0.0
	 */
	private $settings = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Initialize settings tabs.
		$this->init_tabs();

		// Load current settings.
		$this->load_settings();

		// Register settings.
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		// Add settings link to plugins page.
		add_filter( 'plugin_action_links_' . WCAR_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );

		/**
		 * Fires after settings class is constructed.
		 *
		 * @since 1.0.0
		 * @param WCAR_Settings $settings Settings instance.
		 */
		do_action( 'wcar_settings_init', $this );
	}

	/**
	 * Initialize settings tabs.
	 *
	 * @since 1.0.0
	 */
	private function init_tabs() {
		$this->tabs = array(
			'general'  => __( 'General', 'wc-advanced-reporting' ),
			'costs'    => __( 'Costs & Margins', 'wc-advanced-reporting' ),
			'email'    => __( 'Email Reports', 'wc-advanced-reporting' ),
			'advanced' => __( 'Advanced', 'wc-advanced-reporting' ),
		);

		/**
		 * Filter settings tabs.
		 *
		 * @since 1.0.0
		 * @param array $tabs Settings tabs.
		 */
		$this->tabs = apply_filters( 'wcar_settings_tabs', $this->tabs );
	}

	/**
	 * Load current settings.
	 *
	 * @since 1.0.0
	 */
	private function load_settings() {
		$this->settings = array(
			'general'  => get_option( 'wcar_general_settings', $this->get_default_settings( 'general' ) ),
			'costs'    => get_option( 'wcar_cost_settings', $this->get_default_settings( 'costs' ) ),
			'email'    => get_option( 'wcar_email_settings', $this->get_default_settings( 'email' ) ),
			'advanced' => get_option( 'wcar_advanced_settings', $this->get_default_settings( 'advanced' ) ),
		);
	}

	/**
	 * Register settings with WordPress Settings API.
	 *
	 * @since 1.0.0
	 */
	public function register_settings() {
		// Register general settings.
		register_setting(
			'wcar_general_settings',
			'wcar_general_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_general_settings' ),
			)
		);

		// Register cost settings.
		register_setting(
			'wcar_cost_settings',
			'wcar_cost_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_cost_settings' ),
			)
		);

		// Register email settings.
		register_setting(
			'wcar_email_settings',
			'wcar_email_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_email_settings' ),
			)
		);

		// Register advanced settings.
		register_setting(
			'wcar_advanced_settings',
			'wcar_advanced_settings',
			array(
				'sanitize_callback' => array( $this, 'sanitize_advanced_settings' ),
			)
		);
	}

	/**
	 * Render settings page.
	 *
	 * @since 1.0.0
	 */
	public function render_settings_page() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';

		if ( ! array_key_exists( $active_tab, $this->tabs ) ) {
			$active_tab = 'general';
		}

		?>
		<div class="wrap wcar-settings-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $this->tabs as $tab_key => $tab_label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $tab_key ) ); ?>"
					   class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wcar_save_settings" />
				<input type="hidden" name="wcar_active_tab" value="<?php echo esc_attr( $active_tab ); ?>" />
				<?php wp_nonce_field( 'wcar_save_settings', 'wcar_settings_nonce' ); ?>

				<div class="wcar-settings-content">
					<?php
					switch ( $active_tab ) {
						case 'general':
							$this->render_general_settings();
							break;
						case 'costs':
							$this->render_cost_settings();
							break;
						case 'email':
							$this->render_email_settings();
							break;
						case 'advanced':
							$this->render_advanced_settings();
							break;
						default:
							/**
							 * Render custom settings tab content.
							 *
							 * @since 1.0.0
							 * @param string $active_tab Active tab key.
							 */
							do_action( 'wcar_render_settings_tab_' . $active_tab, $active_tab );
							break;
					}
					?>
				</div>

				<?php submit_button( __( 'Save Settings', 'wc-advanced-reporting' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render general settings.
	 *
	 * @since 1.0.0
	 */
	private function render_general_settings() {
		$settings = $this->settings['general'];
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wcar_currency"><?php esc_html_e( 'Report Currency', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_general_settings[currency]" id="wcar_currency">
						<?php foreach ( get_woocommerce_currencies() as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['currency'], $code ); ?>>
								<?php echo esc_html( $name . ' (' . get_woocommerce_currency_symbol( $code ) . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'Select the currency for displaying report values.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_fiscal_year"><?php esc_html_e( 'Fiscal Year Start', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_general_settings[fiscal_year]" id="wcar_fiscal_year">
						<option value="calendar" <?php selected( $settings['fiscal_year'], 'calendar' ); ?>>
							<?php esc_html_e( 'Calendar Year (January 1)', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="april" <?php selected( $settings['fiscal_year'], 'april' ); ?>>
							<?php esc_html_e( 'April 1', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="july" <?php selected( $settings['fiscal_year'], 'july' ); ?>>
							<?php esc_html_e( 'July 1', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="october" <?php selected( $settings['fiscal_year'], 'october' ); ?>>
							<?php esc_html_e( 'October 1', 'wc-advanced-reporting' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Define when your fiscal year begins for annual reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_timezone"><?php esc_html_e( 'Report Timezone', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_general_settings[timezone]" id="wcar_timezone">
						<?php echo wp_kses( wp_timezone_choice( $settings['timezone'] ), array( 'option' => array( 'value' => array(), 'selected' => array() ), 'optgroup' => array( 'label' => array() ) ) ); ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'Choose the timezone for report calculations and display.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_default_date_range"><?php esc_html_e( 'Default Date Range', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_general_settings[date_range]" id="wcar_default_date_range">
						<option value="today" <?php selected( $settings['date_range'], 'today' ); ?>><?php esc_html_e( 'Today', 'wc-advanced-reporting' ); ?></option>
						<option value="yesterday" <?php selected( $settings['date_range'], 'yesterday' ); ?>><?php esc_html_e( 'Yesterday', 'wc-advanced-reporting' ); ?></option>
						<option value="7days" <?php selected( $settings['date_range'], '7days' ); ?>><?php esc_html_e( 'Last 7 Days', 'wc-advanced-reporting' ); ?></option>
						<option value="30days" <?php selected( $settings['date_range'], '30days' ); ?>><?php esc_html_e( 'Last 30 Days', 'wc-advanced-reporting' ); ?></option>
						<option value="this_month" <?php selected( $settings['date_range'], 'this_month' ); ?>><?php esc_html_e( 'This Month', 'wc-advanced-reporting' ); ?></option>
						<option value="last_month" <?php selected( $settings['date_range'], 'last_month' ); ?>><?php esc_html_e( 'Last Month', 'wc-advanced-reporting' ); ?></option>
						<option value="this_year" <?php selected( $settings['date_range'], 'this_year' ); ?>><?php esc_html_e( 'This Year', 'wc-advanced-reporting' ); ?></option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Set the default date range for reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_data_retention"><?php esc_html_e( 'Data Retention', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<input type="number" name="wcar_general_settings[data_retention]" id="wcar_data_retention"
					       value="<?php echo esc_attr( $settings['data_retention'] ); ?>" min="30" max="3650" />
					<span><?php esc_html_e( 'days', 'wc-advanced-reporting' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'How long to keep cached report data (30-3650 days).', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<?php
			/**
			 * Add custom general settings fields.
			 *
			 * @since 1.0.0
			 * @param array $settings Current general settings.
			 */
			do_action( 'wcar_general_settings_fields', $settings );
			?>
		</table>
		<?php
	}

	/**
	 * Render cost settings.
	 *
	 * @since 1.0.0
	 */
	private function render_cost_settings() {
		$settings = $this->settings['costs'];
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wcar_default_margin"><?php esc_html_e( 'Default Profit Margin', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<input type="number" name="wcar_cost_settings[default_margin]" id="wcar_default_margin"
					       value="<?php echo esc_attr( $settings['default_margin'] ); ?>" min="0" max="100" step="0.01" />
					<span>%</span>
					<p class="description">
						<?php esc_html_e( 'Default profit margin percentage for products without specific cost data.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_cogs_method"><?php esc_html_e( 'Cost of Goods Sold Method', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_cost_settings[cogs_method]" id="wcar_cogs_method">
						<option value="manual" <?php selected( $settings['cogs_method'], 'manual' ); ?>>
							<?php esc_html_e( 'Manual Entry', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="average" <?php selected( $settings['cogs_method'], 'average' ); ?>>
							<?php esc_html_e( 'Average Cost', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="fifo" <?php selected( $settings['cogs_method'], 'fifo' ); ?>>
							<?php esc_html_e( 'FIFO (First In, First Out)', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="lifo" <?php selected( $settings['cogs_method'], 'lifo' ); ?>>
							<?php esc_html_e( 'LIFO (Last In, First Out)', 'wc-advanced-reporting' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Method for calculating cost of goods sold.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_include_shipping"><?php esc_html_e( 'Include Shipping Costs', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_cost_settings[include_shipping]" id="wcar_include_shipping"
						       value="yes" <?php checked( $settings['include_shipping'], 'yes' ); ?> />
						<?php esc_html_e( 'Include shipping costs in profit calculations', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Factor in shipping costs when calculating net profit.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_include_gateway"><?php esc_html_e( 'Include Gateway Fees', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_cost_settings[include_gateway]" id="wcar_include_gateway"
						       value="yes" <?php checked( $settings['include_gateway'], 'yes' ); ?> />
						<?php esc_html_e( 'Include payment gateway fees in profit calculations', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Factor in payment processing fees when calculating net profit.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Gateway Fee Rates', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<fieldset>
						<label>
							<?php esc_html_e( 'PayPal:', 'wc-advanced-reporting' ); ?>
							<input type="number" name="wcar_cost_settings[paypal_rate]"
							       value="<?php echo esc_attr( isset( $settings['paypal_rate'] ) ? $settings['paypal_rate'] : '2.9' ); ?>"
							       min="0" max="10" step="0.01" style="width: 80px;" />%
							+ <input type="number" name="wcar_cost_settings[paypal_fixed]"
							         value="<?php echo esc_attr( isset( $settings['paypal_fixed'] ) ? $settings['paypal_fixed'] : '0.30' ); ?>"
							         min="0" max="5" step="0.01" style="width: 80px;" />
						</label><br />

						<label>
							<?php esc_html_e( 'Stripe:', 'wc-advanced-reporting' ); ?>
							<input type="number" name="wcar_cost_settings[stripe_rate]"
							       value="<?php echo esc_attr( isset( $settings['stripe_rate'] ) ? $settings['stripe_rate'] : '2.9' ); ?>"
							       min="0" max="10" step="0.01" style="width: 80px;" />%
							+ <input type="number" name="wcar_cost_settings[stripe_fixed]"
							         value="<?php echo esc_attr( isset( $settings['stripe_fixed'] ) ? $settings['stripe_fixed'] : '0.30' ); ?>"
							         min="0" max="5" step="0.01" style="width: 80px;" />
						</label>
					</fieldset>
					<p class="description">
						<?php esc_html_e( 'Set payment gateway fee rates (percentage + fixed fee).', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<?php
			/**
			 * Add custom cost settings fields.
			 *
			 * @since 1.0.0
			 * @param array $settings Current cost settings.
			 */
			do_action( 'wcar_cost_settings_fields', $settings );
			?>
		</table>
		<?php
	}

	/**
	 * Render email settings.
	 *
	 * @since 1.0.0
	 */
	private function render_email_settings() {
		$settings = $this->settings['email'];
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wcar_enable_reports"><?php esc_html_e( 'Enable Email Reports', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_email_settings[enable_reports]" id="wcar_enable_reports"
						       value="yes" <?php checked( $settings['enable_reports'], 'yes' ); ?> />
						<?php esc_html_e( 'Send automated email reports', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Enable scheduled email reports to be sent automatically.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_report_frequency"><?php esc_html_e( 'Report Frequency', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_email_settings[report_frequency]" id="wcar_report_frequency">
						<option value="daily" <?php selected( $settings['report_frequency'], 'daily' ); ?>>
							<?php esc_html_e( 'Daily', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="weekly" <?php selected( $settings['report_frequency'], 'weekly' ); ?>>
							<?php esc_html_e( 'Weekly', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="monthly" <?php selected( $settings['report_frequency'], 'monthly' ); ?>>
							<?php esc_html_e( 'Monthly', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="quarterly" <?php selected( $settings['report_frequency'], 'quarterly' ); ?>>
							<?php esc_html_e( 'Quarterly', 'wc-advanced-reporting' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'How often to send email reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_report_recipients"><?php esc_html_e( 'Report Recipients', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<textarea name="wcar_email_settings[report_recipients]" id="wcar_report_recipients"
					          rows="3" cols="50"><?php echo esc_textarea( $settings['report_recipients'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Email addresses to receive reports (one per line).', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_report_template"><?php esc_html_e( 'Email Template', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<select name="wcar_email_settings[report_template]" id="wcar_report_template">
						<option value="default" <?php selected( $settings['report_template'], 'default' ); ?>>
							<?php esc_html_e( 'Default', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="detailed" <?php selected( $settings['report_template'], 'detailed' ); ?>>
							<?php esc_html_e( 'Detailed', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="summary" <?php selected( $settings['report_template'], 'summary' ); ?>>
							<?php esc_html_e( 'Summary', 'wc-advanced-reporting' ); ?>
						</option>
						<option value="custom" <?php selected( $settings['report_template'], 'custom' ); ?>>
							<?php esc_html_e( 'Custom', 'wc-advanced-reporting' ); ?>
						</option>
					</select>
					<p class="description">
						<?php esc_html_e( 'Choose the email template for reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Report Contents', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<fieldset>
						<label>
							<input type="checkbox" name="wcar_email_settings[include_sales]"
							       value="yes" <?php checked( isset( $settings['include_sales'] ) ? $settings['include_sales'] : 'yes', 'yes' ); ?> />
							<?php esc_html_e( 'Sales Summary', 'wc-advanced-reporting' ); ?>
						</label><br />

						<label>
							<input type="checkbox" name="wcar_email_settings[include_products]"
							       value="yes" <?php checked( isset( $settings['include_products'] ) ? $settings['include_products'] : 'yes', 'yes' ); ?> />
							<?php esc_html_e( 'Top Products', 'wc-advanced-reporting' ); ?>
						</label><br />

						<label>
							<input type="checkbox" name="wcar_email_settings[include_customers]"
							       value="yes" <?php checked( isset( $settings['include_customers'] ) ? $settings['include_customers'] : 'yes', 'yes' ); ?> />
							<?php esc_html_e( 'Customer Metrics', 'wc-advanced-reporting' ); ?>
						</label><br />

						<label>
							<input type="checkbox" name="wcar_email_settings[include_inventory]"
							       value="yes" <?php checked( isset( $settings['include_inventory'] ) ? $settings['include_inventory'] : 'no', 'yes' ); ?> />
							<?php esc_html_e( 'Inventory Status', 'wc-advanced-reporting' ); ?>
						</label>
					</fieldset>
					<p class="description">
						<?php esc_html_e( 'Select which sections to include in email reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<?php
			/**
			 * Add custom email settings fields.
			 *
			 * @since 1.0.0
			 * @param array $settings Current email settings.
			 */
			do_action( 'wcar_email_settings_fields', $settings );
			?>
		</table>
		<?php
	}

	/**
	 * Render advanced settings.
	 *
	 * @since 1.0.0
	 */
	private function render_advanced_settings() {
		$settings = $this->settings['advanced'];
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="wcar_enable_caching"><?php esc_html_e( 'Enable Caching', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_advanced_settings[enable_caching]" id="wcar_enable_caching"
						       value="yes" <?php checked( $settings['enable_caching'], 'yes' ); ?> />
						<?php esc_html_e( 'Enable report data caching for better performance', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Cache report data to improve loading times. Recommended for large stores.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_cache_duration"><?php esc_html_e( 'Cache Duration', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<input type="number" name="wcar_advanced_settings[cache_duration]" id="wcar_cache_duration"
					       value="<?php echo esc_attr( $settings['cache_duration'] ); ?>" min="300" max="86400" step="300" />
					<span><?php esc_html_e( 'seconds', 'wc-advanced-reporting' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'How long to cache report data (300-86400 seconds).', 'wc-advanced-reporting' ); ?>
					</p>
					<button type="button" class="button" id="wcar-clear-cache">
						<?php esc_html_e( 'Clear Cache Now', 'wc-advanced-reporting' ); ?>
					</button>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_enable_debug"><?php esc_html_e( 'Debug Mode', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_advanced_settings[enable_debug]" id="wcar_enable_debug"
						       value="yes" <?php checked( $settings['enable_debug'], 'yes' ); ?> />
						<?php esc_html_e( 'Enable debug logging', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Log debug information to help troubleshoot issues.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_maintenance_mode"><?php esc_html_e( 'Maintenance Mode', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="wcar_advanced_settings[maintenance_mode]" id="wcar_maintenance_mode"
						       value="yes" <?php checked( $settings['maintenance_mode'], 'yes' ); ?> />
						<?php esc_html_e( 'Enable maintenance mode', 'wc-advanced-reporting' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Temporarily disable reports while performing maintenance.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_batch_size"><?php esc_html_e( 'Batch Processing Size', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<input type="number" name="wcar_advanced_settings[batch_size]" id="wcar_batch_size"
					       value="<?php echo esc_attr( isset( $settings['batch_size'] ) ? $settings['batch_size'] : '100' ); ?>"
					       min="10" max="1000" step="10" />
					<span><?php esc_html_e( 'records', 'wc-advanced-reporting' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'Number of records to process in each batch for large reports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="wcar_export_limit"><?php esc_html_e( 'Export Row Limit', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<input type="number" name="wcar_advanced_settings[export_limit]" id="wcar_export_limit"
					       value="<?php echo esc_attr( isset( $settings['export_limit'] ) ? $settings['export_limit'] : '10000' ); ?>"
					       min="100" max="100000" step="100" />
					<span><?php esc_html_e( 'rows', 'wc-advanced-reporting' ); ?></span>
					<p class="description">
						<?php esc_html_e( 'Maximum number of rows to include in CSV exports.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Database Optimization', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<button type="button" class="button" id="wcar-optimize-db">
						<?php esc_html_e( 'Optimize Database Tables', 'wc-advanced-reporting' ); ?>
					</button>
					<span class="spinner"></span>
					<p class="description">
						<?php esc_html_e( 'Optimize report database tables for better performance.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Reset Settings', 'wc-advanced-reporting' ); ?></label>
				</th>
				<td>
					<button type="button" class="button button-secondary" id="wcar-reset-settings">
						<?php esc_html_e( 'Reset All Settings', 'wc-advanced-reporting' ); ?>
					</button>
					<p class="description">
						<?php esc_html_e( 'Warning: This will reset all settings to their default values.', 'wc-advanced-reporting' ); ?>
					</p>
				</td>
			</tr>

			<?php
			/**
			 * Add custom advanced settings fields.
			 *
			 * @since 1.0.0
			 * @param array $settings Current advanced settings.
			 */
			do_action( 'wcar_advanced_settings_fields', $settings );
			?>
		</table>
		<?php
	}

	/**
	 * Get default settings for a tab.
	 *
	 * @since 1.0.0
	 * @param string $tab Settings tab.
	 * @return array
	 */
	private function get_default_settings( $tab ) {
		$defaults = array(
			'general' => array(
				'currency'       => get_woocommerce_currency(),
				'fiscal_year'    => 'calendar',
				'timezone'       => wp_timezone_string(),
				'date_range'     => '30days',
				'data_retention' => '365',
			),
			'costs' => array(
				'default_margin'   => '30',
				'cogs_method'      => 'manual',
				'include_shipping' => 'yes',
				'include_gateway'  => 'yes',
				'paypal_rate'      => '2.9',
				'paypal_fixed'     => '0.30',
				'stripe_rate'      => '2.9',
				'stripe_fixed'     => '0.30',
			),
			'email' => array(
				'enable_reports'    => 'no',
				'report_frequency'  => 'weekly',
				'report_recipients' => get_option( 'admin_email' ),
				'report_template'   => 'default',
				'include_sales'     => 'yes',
				'include_products'  => 'yes',
				'include_customers' => 'yes',
				'include_inventory' => 'no',
			),
			'advanced' => array(
				'enable_caching'   => 'yes',
				'cache_duration'   => '3600',
				'enable_debug'     => 'no',
				'maintenance_mode' => 'no',
				'batch_size'       => '100',
				'export_limit'     => '10000',
			),
		);

		/**
		 * Filter default settings.
		 *
		 * @since 1.0.0
		 * @param array  $defaults Default settings for the tab.
		 * @param string $tab      Settings tab.
		 */
		$defaults = apply_filters( 'wcar_default_settings', $defaults, $tab );

		return isset( $defaults[ $tab ] ) ? $defaults[ $tab ] : array();
	}

	/**
	 * Sanitize general settings.
	 *
	 * @since 1.0.0
	 * @param array $input Input values.
	 * @return array
	 */
	public function sanitize_general_settings( $input ) {
		$sanitized = array();

		$sanitized['currency'] = isset( $input['currency'] ) ? sanitize_text_field( $input['currency'] ) : get_woocommerce_currency();
		$sanitized['fiscal_year'] = isset( $input['fiscal_year'] ) ? sanitize_text_field( $input['fiscal_year'] ) : 'calendar';
		$sanitized['timezone'] = isset( $input['timezone'] ) ? sanitize_text_field( $input['timezone'] ) : wp_timezone_string();
		$sanitized['date_range'] = isset( $input['date_range'] ) ? sanitize_text_field( $input['date_range'] ) : '30days';
		$sanitized['data_retention'] = isset( $input['data_retention'] ) ? absint( $input['data_retention'] ) : 365;

		// Validate data retention range.
		if ( $sanitized['data_retention'] < 30 ) {
			$sanitized['data_retention'] = 30;
		} elseif ( $sanitized['data_retention'] > 3650 ) {
			$sanitized['data_retention'] = 3650;
		}

		/**
		 * Filter sanitized general settings.
		 *
		 * @since 1.0.0
		 * @param array $sanitized Sanitized settings.
		 * @param array $input     Raw input values.
		 */
		return apply_filters( 'wcar_sanitize_general_settings', $sanitized, $input );
	}

	/**
	 * Sanitize cost settings.
	 *
	 * @since 1.0.0
	 * @param array $input Input values.
	 * @return array
	 */
	public function sanitize_cost_settings( $input ) {
		$sanitized = array();

		$sanitized['default_margin'] = isset( $input['default_margin'] ) ? floatval( $input['default_margin'] ) : 30;
		$sanitized['cogs_method'] = isset( $input['cogs_method'] ) ? sanitize_text_field( $input['cogs_method'] ) : 'manual';
		$sanitized['include_shipping'] = isset( $input['include_shipping'] ) ? 'yes' : 'no';
		$sanitized['include_gateway'] = isset( $input['include_gateway'] ) ? 'yes' : 'no';

		// Gateway rates.
		$sanitized['paypal_rate'] = isset( $input['paypal_rate'] ) ? floatval( $input['paypal_rate'] ) : 2.9;
		$sanitized['paypal_fixed'] = isset( $input['paypal_fixed'] ) ? floatval( $input['paypal_fixed'] ) : 0.30;
		$sanitized['stripe_rate'] = isset( $input['stripe_rate'] ) ? floatval( $input['stripe_rate'] ) : 2.9;
		$sanitized['stripe_fixed'] = isset( $input['stripe_fixed'] ) ? floatval( $input['stripe_fixed'] ) : 0.30;

		// Validate margin range.
		if ( $sanitized['default_margin'] < 0 ) {
			$sanitized['default_margin'] = 0;
		} elseif ( $sanitized['default_margin'] > 100 ) {
			$sanitized['default_margin'] = 100;
		}

		/**
		 * Filter sanitized cost settings.
		 *
		 * @since 1.0.0
		 * @param array $sanitized Sanitized settings.
		 * @param array $input     Raw input values.
		 */
		return apply_filters( 'wcar_sanitize_cost_settings', $sanitized, $input );
	}

	/**
	 * Sanitize email settings.
	 *
	 * @since 1.0.0
	 * @param array $input Input values.
	 * @return array
	 */
	public function sanitize_email_settings( $input ) {
		$sanitized = array();

		$sanitized['enable_reports'] = isset( $input['enable_reports'] ) ? 'yes' : 'no';
		$sanitized['report_frequency'] = isset( $input['report_frequency'] ) ? sanitize_text_field( $input['report_frequency'] ) : 'weekly';
		$sanitized['report_recipients'] = isset( $input['report_recipients'] ) ? sanitize_textarea_field( $input['report_recipients'] ) : '';
		$sanitized['report_template'] = isset( $input['report_template'] ) ? sanitize_text_field( $input['report_template'] ) : 'default';

		// Content sections.
		$sanitized['include_sales'] = isset( $input['include_sales'] ) ? 'yes' : 'no';
		$sanitized['include_products'] = isset( $input['include_products'] ) ? 'yes' : 'no';
		$sanitized['include_customers'] = isset( $input['include_customers'] ) ? 'yes' : 'no';
		$sanitized['include_inventory'] = isset( $input['include_inventory'] ) ? 'yes' : 'no';

		// Validate email addresses.
		if ( ! empty( $sanitized['report_recipients'] ) ) {
			$emails = explode( "\n", $sanitized['report_recipients'] );
			$valid_emails = array();

			foreach ( $emails as $email ) {
				$email = trim( $email );
				if ( is_email( $email ) ) {
					$valid_emails[] = $email;
				}
			}

			$sanitized['report_recipients'] = implode( "\n", $valid_emails );
		}

		/**
		 * Filter sanitized email settings.
		 *
		 * @since 1.0.0
		 * @param array $sanitized Sanitized settings.
		 * @param array $input     Raw input values.
		 */
		return apply_filters( 'wcar_sanitize_email_settings', $sanitized, $input );
	}

	/**
	 * Sanitize advanced settings.
	 *
	 * @since 1.0.0
	 * @param array $input Input values.
	 * @return array
	 */
	public function sanitize_advanced_settings( $input ) {
		$sanitized = array();

		$sanitized['enable_caching'] = isset( $input['enable_caching'] ) ? 'yes' : 'no';
		$sanitized['cache_duration'] = isset( $input['cache_duration'] ) ? absint( $input['cache_duration'] ) : 3600;
		$sanitized['enable_debug'] = isset( $input['enable_debug'] ) ? 'yes' : 'no';
		$sanitized['maintenance_mode'] = isset( $input['maintenance_mode'] ) ? 'yes' : 'no';
		$sanitized['batch_size'] = isset( $input['batch_size'] ) ? absint( $input['batch_size'] ) : 100;
		$sanitized['export_limit'] = isset( $input['export_limit'] ) ? absint( $input['export_limit'] ) : 10000;

		// Validate cache duration range.
		if ( $sanitized['cache_duration'] < 300 ) {
			$sanitized['cache_duration'] = 300;
		} elseif ( $sanitized['cache_duration'] > 86400 ) {
			$sanitized['cache_duration'] = 86400;
		}

		// Validate batch size.
		if ( $sanitized['batch_size'] < 10 ) {
			$sanitized['batch_size'] = 10;
		} elseif ( $sanitized['batch_size'] > 1000 ) {
			$sanitized['batch_size'] = 1000;
		}

		// Validate export limit.
		if ( $sanitized['export_limit'] < 100 ) {
			$sanitized['export_limit'] = 100;
		} elseif ( $sanitized['export_limit'] > 100000 ) {
			$sanitized['export_limit'] = 100000;
		}

		/**
		 * Filter sanitized advanced settings.
		 *
		 * @since 1.0.0
		 * @param array $sanitized Sanitized settings.
		 * @param array $input     Raw input values.
		 */
		return apply_filters( 'wcar_sanitize_advanced_settings', $sanitized, $input );
	}

	/**
	 * Save settings for a specific tab.
	 *
	 * @since 1.0.0
	 * @param string $tab Settings tab.
	 */
	public function save_settings( $tab ) {
		switch ( $tab ) {
			case 'general':
				$settings = isset( $_POST['wcar_general_settings'] ) ? $this->sanitize_general_settings( wp_unslash( $_POST['wcar_general_settings'] ) ) : array();
				update_option( 'wcar_general_settings', $settings );
				break;

			case 'costs':
				$settings = isset( $_POST['wcar_cost_settings'] ) ? $this->sanitize_cost_settings( wp_unslash( $_POST['wcar_cost_settings'] ) ) : array();
				update_option( 'wcar_cost_settings', $settings );
				break;

			case 'email':
				$settings = isset( $_POST['wcar_email_settings'] ) ? $this->sanitize_email_settings( wp_unslash( $_POST['wcar_email_settings'] ) ) : array();
				update_option( 'wcar_email_settings', $settings );
				break;

			case 'advanced':
				$settings = isset( $_POST['wcar_advanced_settings'] ) ? $this->sanitize_advanced_settings( wp_unslash( $_POST['wcar_advanced_settings'] ) ) : array();
				update_option( 'wcar_advanced_settings', $settings );
				break;

			default:
				/**
				 * Save custom settings tab.
				 *
				 * @since 1.0.0
				 * @param string $tab Settings tab.
				 */
				do_action( 'wcar_save_settings_tab_' . $tab, $tab );
				break;
		}

		// Reload settings.
		$this->load_settings();

		/**
		 * Fires after settings are saved.
		 *
		 * @since 1.0.0
		 * @param string $tab Settings tab that was saved.
		 */
		do_action( 'wcar_settings_saved', $tab );
	}

	/**
	 * Get a specific setting value.
	 *
	 * @since 1.0.0
	 * @param string $setting Setting name (format: tab.key).
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( $setting, $default = false ) {
		$parts = explode( '.', $setting );

		if ( count( $parts ) !== 2 ) {
			return $default;
		}

		$tab = $parts[0];
		$key = $parts[1];

		// Map tab names to settings keys.
		$tab_map = array(
			'general'  => 'general',
			'costs'    => 'costs',
			'cost'     => 'costs',
			'email'    => 'email',
			'advanced' => 'advanced',
		);

		$tab = isset( $tab_map[ $tab ] ) ? $tab_map[ $tab ] : $tab;

		if ( isset( $this->settings[ $tab ][ $key ] ) ) {
			return $this->settings[ $tab ][ $key ];
		}

		return $default;
	}

	/**
	 * Add settings link to plugins page.
	 *
	 * @since 1.0.0
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			admin_url( 'admin.php?page=wcar-settings' ),
			__( 'Settings', 'wc-advanced-reporting' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}
}