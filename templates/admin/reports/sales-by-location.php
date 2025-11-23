<?php
/**
 * Sales by Location Template
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get sales reports instance
$sales_reports = new WCAR_Sales_Reports();

// Get filters from request
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( $_GET['date_from'] ) : date( 'Y-m-01' );
$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( $_GET['date_to'] ) : date( 'Y-m-d' );
$level = isset( $_GET['level'] ) ? sanitize_text_field( $_GET['level'] ) : 'country';
$country_filter = isset( $_GET['country'] ) ? sanitize_text_field( $_GET['country'] ) : '';
$state_filter = isset( $_GET['state'] ) ? sanitize_text_field( $_GET['state'] ) : '';

// Build filters array
$filters = array(
	'date_from' => $date_from,
	'date_to' => $date_to
);

if ( ! empty( $country_filter ) ) {
	$filters['country'] = $country_filter;
}

if ( ! empty( $state_filter ) && $level === 'city' ) {
	$filters['state'] = $state_filter;
}

// Get location sales data
$location_data = $sales_reports->get_sales_by_location( $filters, $level );

// Get total for percentage calculations
$total_sales = array_sum( array_column( $location_data, 'total_sales' ) );
$total_orders = array_sum( array_column( $location_data, 'order_count' ) );

// Helper function to format currency
function format_currency( $amount ) {
	return wc_price( $amount );
}

// Helper function to get breadcrumb
function get_location_breadcrumb( $level, $country_filter, $state_filter ) {
	$breadcrumb = array();

	$breadcrumb[] = sprintf(
		'<a href="?page=%s&tab=sales-by-location&level=country">All Countries</a>',
		esc_attr( $_GET['page'] ?? '' )
	);

	if ( $level === 'state' && ! empty( $country_filter ) ) {
		$breadcrumb[] = sprintf(
			'<a href="?page=%s&tab=sales-by-location&level=state&country=%s">%s</a>',
			esc_attr( $_GET['page'] ?? '' ),
			esc_attr( $country_filter ),
			esc_html( get_country_name( $country_filter ) )
		);
	}

	if ( $level === 'city' ) {
		if ( ! empty( $country_filter ) ) {
			$breadcrumb[] = sprintf(
				'<a href="?page=%s&tab=sales-by-location&level=state&country=%s">%s</a>',
				esc_attr( $_GET['page'] ?? '' ),
				esc_attr( $country_filter ),
				esc_html( get_country_name( $country_filter ) )
			);
		}
		if ( ! empty( $state_filter ) ) {
			$breadcrumb[] = esc_html( get_state_name( $state_filter ) );
		}
	}

	return implode( ' › ', $breadcrumb );
}

// Helper function to get country name (simplified)
function get_country_name( $code ) {
	$countries = array(
		'US' => 'United States',
		'GB' => 'United Kingdom',
		'CA' => 'Canada',
		'AU' => 'Australia',
		'DE' => 'Germany',
		'FR' => 'France',
		'IT' => 'Italy',
		'ES' => 'Spain',
		'NL' => 'Netherlands',
		'BR' => 'Brazil'
	);
	return $countries[$code] ?? $code;
}

// Helper function to get state name (simplified)
function get_state_name( $code ) {
	$states = array(
		'CA' => 'California',
		'NY' => 'New York',
		'TX' => 'Texas',
		'FL' => 'Florida',
		'IL' => 'Illinois'
	);
	return $states[$code] ?? $code;
}

// Prepare data for map visualization
$map_data = array();
foreach ( $location_data as $location ) {
	if ( $level === 'country' && ! empty( $location['country_code'] ) ) {
		$map_data[] = array(
			'code' => $location['country_code'],
			'name' => $location['country'],
			'value' => $location['total_sales']
		);
	}
}
?>

<div class="wrap wcar-sales-by-location">
	<h1>Sales by Location</h1>

	<!-- Breadcrumb Navigation -->
	<?php if ( $level !== 'country' ) : ?>
		<div class="wcar-breadcrumb">
			<?php echo get_location_breadcrumb( $level, $country_filter, $state_filter ); ?>
		</div>
	<?php endif; ?>

	<!-- Filters Section -->
	<div class="wcar-filters">
		<form method="get" action="" class="wcar-filter-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( $_GET['page'] ?? '' ); ?>" />
			<input type="hidden" name="tab" value="sales-by-location" />
			<input type="hidden" name="level" value="<?php echo esc_attr( $level ); ?>" />
			<?php if ( ! empty( $country_filter ) ) : ?>
				<input type="hidden" name="country" value="<?php echo esc_attr( $country_filter ); ?>" />
			<?php endif; ?>
			<?php if ( ! empty( $state_filter ) ) : ?>
				<input type="hidden" name="state" value="<?php echo esc_attr( $state_filter ); ?>" />
			<?php endif; ?>

			<div class="filter-row">
				<div class="filter-group">
					<label for="date_from">From:</label>
					<input type="date" id="date_from" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
				</div>

				<div class="filter-group">
					<label for="date_to">To:</label>
					<input type="date" id="date_to" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
				</div>

				<div class="filter-group">
					<button type="submit" class="button button-primary">Apply Filters</button>
					<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-by-location" class="button">Reset</a>
				</div>
			</div>
		</form>
	</div>

	<!-- Map Visualization (Optional) -->
	<?php if ( $level === 'country' && ! empty( $map_data ) ) : ?>
		<div class="wcar-map-container">
			<h2>Sales Heatmap</h2>
			<div id="salesMap" style="height: 400px; background: #f8f8f8; display: flex; align-items: center; justify-content: center; border: 1px solid #ddd;">
				<p style="color: #999;">Interactive map visualization would be displayed here with appropriate mapping library</p>
			</div>
		</div>
	<?php endif; ?>

	<!-- Location Level Tabs -->
	<div class="wcar-location-tabs">
		<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-by-location&level=country"
		   class="tab <?php echo $level === 'country' ? 'active' : ''; ?>">
			Countries
		</a>
		<?php if ( ! empty( $country_filter ) ) : ?>
			<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-by-location&level=state&country=<?php echo esc_attr( $country_filter ); ?>"
			   class="tab <?php echo $level === 'state' ? 'active' : ''; ?>">
				States/Provinces
			</a>
		<?php endif; ?>
		<?php if ( ! empty( $country_filter ) && ! empty( $state_filter ) ) : ?>
			<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-by-location&level=city&country=<?php echo esc_attr( $country_filter ); ?>&state=<?php echo esc_attr( $state_filter ); ?>"
			   class="tab <?php echo $level === 'city' ? 'active' : ''; ?>">
				Cities
			</a>
		<?php endif; ?>
	</div>

	<div class="wcar-content-wrapper">
		<!-- Main Content -->
		<div class="wcar-main-content">
			<!-- Location Table -->
			<div class="wcar-location-table">
				<div class="table-header">
					<h2>Sales by <?php echo ucfirst( $level ); ?></h2>
					<div class="table-actions">
						<button class="button" onclick="exportLocationData()">Export to CSV</button>
					</div>
				</div>

				<div class="wcar-table-container wcar-responsive-table">
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<?php if ( $level === 'country' ) : ?>
									<th class="column-location">Country</th>
									<th class="column-code">Code</th>
								<?php elseif ( $level === 'state' ) : ?>
									<th class="column-location">State/Province</th>
									<th class="column-code">Code</th>
								<?php else : ?>
									<th class="column-location">City</th>
									<th class="column-state">State</th>
								<?php endif; ?>
								<th class="column-orders">Orders</th>
								<th class="column-revenue">Revenue</th>
								<th class="column-average">Avg Order</th>
								<th class="column-items">Items Sold</th>
								<th class="column-percentage">% of Total</th>
								<?php if ( $level !== 'city' ) : ?>
									<th class="column-actions">Actions</th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! empty( $location_data ) ) : ?>
								<?php foreach ( $location_data as $location ) : ?>
									<?php
									$percentage = $total_sales > 0
										? round( ( $location['total_sales'] / $total_sales ) * 100, 2 )
										: 0;
									?>
									<tr>
										<?php if ( $level === 'country' ) : ?>
											<td class="column-location">
												<strong>
													<?php if ( ! empty( $location['drill_down_url'] ) ) : ?>
														<a href="<?php echo esc_url( $location['drill_down_url'] ); ?>">
															<?php echo esc_html( $location['country'] ?: $location['country_code'] ); ?>
														</a>
													<?php else : ?>
														<?php echo esc_html( $location['country'] ?: $location['country_code'] ); ?>
													<?php endif; ?>
												</strong>
											</td>
											<td class="column-code">
												<?php echo esc_html( $location['country_code'] ); ?>
											</td>
										<?php elseif ( $level === 'state' ) : ?>
											<td class="column-location">
												<strong>
													<?php if ( ! empty( $location['drill_down_url'] ) ) : ?>
														<a href="<?php echo esc_url( $location['drill_down_url'] ); ?>">
															<?php echo esc_html( $location['state'] ?: $location['state_code'] ); ?>
														</a>
													<?php else : ?>
														<?php echo esc_html( $location['state'] ?: $location['state_code'] ); ?>
													<?php endif; ?>
												</strong>
											</td>
											<td class="column-code">
												<?php echo esc_html( $location['state_code'] ); ?>
											</td>
										<?php else : ?>
											<td class="column-location">
												<strong><?php echo esc_html( $location['city'] ); ?></strong>
											</td>
											<td class="column-state">
												<?php echo esc_html( $location['state'] ?: $location['state_code'] ); ?>
											</td>
										<?php endif; ?>
										<td class="column-orders">
											<?php echo number_format( $location['order_count'] ); ?>
										</td>
										<td class="column-revenue">
											<?php echo format_currency( $location['total_sales'] ); ?>
										</td>
										<td class="column-average">
											<?php echo format_currency( $location['avg_order_value'] ); ?>
										</td>
										<td class="column-items">
											<?php echo number_format( $location['items_sold'] ); ?>
										</td>
										<td class="column-percentage">
											<div class="percentage-wrapper">
												<div class="percentage-bar" style="width: <?php echo esc_attr( $percentage ); ?>%;">
													<?php echo number_format( $percentage, 1 ); ?>%
												</div>
											</div>
										</td>
										<?php if ( $level !== 'city' ) : ?>
											<td class="column-actions">
												<?php if ( ! empty( $location['drill_down_url'] ) ) : ?>
													<a href="<?php echo esc_url( $location['drill_down_url'] ); ?>" class="button button-small">
														Drill Down
													</a>
												<?php endif; ?>
											</td>
										<?php endif; ?>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr>
									<td colspan="<?php echo $level === 'city' ? 7 : 8; ?>" class="no-data">
										No location data found for the selected filters.
									</td>
								</tr>
							<?php endif; ?>
						</tbody>
						<tfoot>
							<tr class="summary-row">
								<th colspan="<?php echo $level === 'city' ? 2 : 2; ?>">Total</th>
								<th><?php echo number_format( $total_orders ); ?></th>
								<th><?php echo format_currency( $total_sales ); ?></th>
								<th>-</th>
								<th><?php echo number_format( array_sum( array_column( $location_data, 'items_sold' ) ) ); ?></th>
								<th>100%</th>
								<?php if ( $level !== 'city' ) : ?>
									<th>-</th>
								<?php endif; ?>
							</tr>
						</tfoot>
					</table>
				</div>
			</div>
		</div>

		<!-- Sidebar -->
		<div class="wcar-sidebar">
			<!-- Top Locations Widget -->
			<div class="widget">
				<h3>Top 5 <?php echo ucfirst( $level === 'country' ? 'Countries' : ( $level === 'state' ? 'States' : 'Cities' ) ); ?></h3>
				<div class="widget-content">
					<?php
					$top_locations = array_slice( $location_data, 0, 5 );
					?>
					<?php if ( ! empty( $top_locations ) ) : ?>
						<ol class="top-locations-list">
							<?php foreach ( $top_locations as $location ) : ?>
								<li>
									<div class="location-item">
										<div class="location-name">
											<?php
											if ( $level === 'country' ) {
												echo esc_html( $location['country'] ?: $location['country_code'] );
											} elseif ( $level === 'state' ) {
												echo esc_html( $location['state'] ?: $location['state_code'] );
											} else {
												echo esc_html( $location['city'] );
											}
											?>
										</div>
										<div class="location-stats">
											<span class="stat-value"><?php echo format_currency( $location['total_sales'] ); ?></span>
											<span class="stat-label"><?php echo number_format( $location['order_count'] ); ?> orders</span>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php else : ?>
						<p class="no-data">No data available.</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Location Stats Widget -->
			<div class="widget">
				<h3>Location Statistics</h3>
				<div class="widget-content">
					<div class="location-stats-grid">
						<div class="stat-item">
							<div class="stat-label">Total Locations</div>
							<div class="stat-value"><?php echo count( $location_data ); ?></div>
						</div>
						<div class="stat-item">
							<div class="stat-label">Average per Location</div>
							<div class="stat-value">
								<?php
								$avg_per_location = count( $location_data ) > 0
									? $total_sales / count( $location_data )
									: 0;
								echo format_currency( $avg_per_location );
								?>
							</div>
						</div>
						<div class="stat-item">
							<div class="stat-label">Highest Revenue</div>
							<div class="stat-value">
								<?php
								$max_sales = ! empty( $location_data )
									? max( array_column( $location_data, 'total_sales' ) )
									: 0;
								echo format_currency( $max_sales );
								?>
							</div>
						</div>
						<div class="stat-item">
							<div class="stat-label">Most Orders</div>
							<div class="stat-value">
								<?php
								$max_orders = ! empty( $location_data )
									? max( array_column( $location_data, 'order_count' ) )
									: 0;
								echo number_format( $max_orders );
								?>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Export Options Widget -->
			<div class="widget">
				<h3>Export Options</h3>
				<div class="widget-content">
					<div class="export-options">
						<button class="button button-primary" onclick="exportLocationData('csv')">
							Export as CSV
						</button>
						<button class="button" onclick="exportLocationData('json')">
							Export as JSON
						</button>
						<button class="button" onclick="window.print()">
							Print Report
						</button>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<style>
.wcar-sales-by-location {
	padding: 20px;
}

.wcar-breadcrumb {
	padding: 10px 0;
	margin-bottom: 20px;
	color: #666;
}

.wcar-breadcrumb a {
	text-decoration: none;
	color: #007cba;
}

.wcar-breadcrumb a:hover {
	color: #005a87;
}

.wcar-filters {
	background: #fff;
	padding: 20px;
	margin-bottom: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-filter-form .filter-row {
	display: flex;
	gap: 15px;
	align-items: center;
	flex-wrap: wrap;
}

.filter-group {
	display: flex;
	align-items: center;
	gap: 8px;
}

.wcar-map-container {
	background: #fff;
	padding: 20px;
	margin-bottom: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-map-container h2 {
	margin-top: 0;
}

.wcar-location-tabs {
	display: flex;
	gap: 10px;
	margin-bottom: 20px;
}

.wcar-location-tabs .tab {
	padding: 10px 20px;
	background: #f0f0f0;
	border: 1px solid #ddd;
	border-radius: 4px 4px 0 0;
	text-decoration: none;
	color: #333;
	transition: all 0.2s;
}

.wcar-location-tabs .tab:hover {
	background: #e8e8e8;
}

.wcar-location-tabs .tab.active {
	background: #fff;
	border-bottom-color: #fff;
	font-weight: bold;
}

.wcar-content-wrapper {
	display: grid;
	grid-template-columns: 1fr 300px;
	gap: 20px;
}

.wcar-main-content {
	background: #fff;
	padding: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.table-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 20px;
}

.table-header h2 {
	margin: 0;
}

.wcar-table-container {
	overflow-x: auto;
}

.wcar-responsive-table table {
	min-width: 700px;
}

.column-location {
	width: 25%;
}

.column-code,
.column-state {
	width: 10%;
}

.column-orders {
	width: 10%;
	text-align: right;
}

.column-revenue {
	width: 15%;
	text-align: right;
}

.column-average {
	width: 12%;
	text-align: right;
}

.column-items {
	width: 10%;
	text-align: right;
}

.column-percentage {
	width: 10%;
}

.column-actions {
	width: 10%;
	text-align: center;
}

.percentage-wrapper {
	position: relative;
	background: #f0f0f0;
	border-radius: 3px;
	overflow: hidden;
	height: 20px;
}

.percentage-bar {
	position: absolute;
	left: 0;
	top: 0;
	height: 100%;
	background: linear-gradient(to right, #28a745, #218838);
	color: #fff;
	display: flex;
	align-items: center;
	padding: 0 5px;
	font-size: 11px;
	min-width: 40px;
	text-align: center;
}

.summary-row {
	background: #f8f8f8;
	font-weight: bold;
}

.no-data {
	text-align: center;
	padding: 20px;
	color: #666;
	font-style: italic;
}

/* Sidebar Styles */
.wcar-sidebar {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.widget {
	background: #fff;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.widget h3 {
	margin: 0;
	padding: 15px;
	background: #f8f8f8;
	border-bottom: 1px solid #ddd;
	font-size: 14px;
}

.widget-content {
	padding: 15px;
}

.top-locations-list {
	margin: 0;
	padding: 0;
	list-style-position: inside;
}

.location-item {
	margin-bottom: 12px;
	padding-bottom: 12px;
	border-bottom: 1px solid #eee;
}

.location-item:last-child {
	margin-bottom: 0;
	padding-bottom: 0;
	border-bottom: none;
}

.location-name {
	font-weight: 500;
	margin-bottom: 5px;
}

.location-stats {
	display: flex;
	justify-content: space-between;
	font-size: 12px;
	color: #666;
	margin-top: 5px;
}

.stat-value {
	font-weight: bold;
	color: #333;
}

.stat-label {
	color: #999;
}

.location-stats-grid {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 15px;
}

.stat-item {
	padding: 10px;
	background: #f8f8f8;
	border-radius: 4px;
	text-align: center;
}

.stat-item .stat-label {
	font-size: 11px;
	color: #666;
	margin-bottom: 5px;
	text-transform: uppercase;
}

.stat-item .stat-value {
	font-size: 16px;
	font-weight: bold;
	color: #333;
}

.export-options {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.export-options .button {
	width: 100%;
	justify-content: center;
}

/* Mobile Responsive */
@media (max-width: 1024px) {
	.wcar-content-wrapper {
		grid-template-columns: 1fr;
	}

	.wcar-sidebar {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
		gap: 20px;
	}
}

@media (max-width: 768px) {
	.wcar-filter-form .filter-row {
		flex-direction: column;
		align-items: stretch;
	}

	.filter-group {
		flex-direction: column;
		align-items: stretch;
	}

	.filter-group label {
		margin-bottom: 5px;
	}

	.wcar-location-tabs {
		flex-wrap: wrap;
	}

	.table-header {
		flex-direction: column;
		align-items: flex-start;
		gap: 10px;
	}

	.wcar-responsive-table {
		overflow-x: auto;
		-webkit-overflow-scrolling: touch;
	}

	.location-stats-grid {
		grid-template-columns: 1fr;
	}

	.wcar-sidebar {
		grid-template-columns: 1fr;
	}
}

/* Print Styles */
@media print {
	.wcar-filters,
	.table-actions,
	.column-actions,
	.wcar-location-tabs,
	.wcar-sidebar,
	.export-options {
		display: none;
	}

	.wcar-content-wrapper {
		grid-template-columns: 1fr;
	}

	.wcar-main-content,
	.wcar-map-container {
		border: 1px solid #333;
	}
}
</style>

<script>
// Map data for visualization (if using a mapping library)
const mapData = <?php echo json_encode( $map_data ); ?>;

// Export functionality
function exportLocationData(format = 'csv') {
	const data = <?php echo json_encode( $location_data ); ?>;
	const level = '<?php echo esc_js( $level ); ?>';

	if (format === 'csv') {
		let csv = '';

		if (level === 'country') {
			csv = 'Country,Code,Orders,Revenue,Avg Order,Items Sold,% of Total\n';
			data.forEach(row => {
				const percentage = <?php echo $total_sales; ?> > 0
					? ((row.total_sales / <?php echo $total_sales; ?>) * 100).toFixed(2)
					: 0;
				csv += `"${row.country || row.country_code}","${row.country_code}",${row.order_count},${row.total_sales},${row.avg_order_value},${row.items_sold},${percentage}\n`;
			});
		} else if (level === 'state') {
			csv = 'State,Code,Orders,Revenue,Avg Order,Items Sold,% of Total\n';
			data.forEach(row => {
				const percentage = <?php echo $total_sales; ?> > 0
					? ((row.total_sales / <?php echo $total_sales; ?>) * 100).toFixed(2)
					: 0;
				csv += `"${row.state || row.state_code}","${row.state_code}",${row.order_count},${row.total_sales},${row.avg_order_value},${row.items_sold},${percentage}\n`;
			});
		} else {
			csv = 'City,State,Orders,Revenue,Avg Order,Items Sold,% of Total\n';
			data.forEach(row => {
				const percentage = <?php echo $total_sales; ?> > 0
					? ((row.total_sales / <?php echo $total_sales; ?>) * 100).toFixed(2)
					: 0;
				csv += `"${row.city}","${row.state || row.state_code}",${row.order_count},${row.total_sales},${row.avg_order_value},${row.items_sold},${percentage}\n`;
			});
		}

		const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
		const url = window.URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = `location-sales-${level}-` + new Date().toISOString().split('T')[0] + '.csv';
		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);
		window.URL.revokeObjectURL(url);
	} else if (format === 'json') {
		const jsonStr = JSON.stringify(data, null, 2);
		const blob = new Blob([jsonStr], { type: 'application/json' });
		const url = window.URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = `location-sales-${level}-` + new Date().toISOString().split('T')[0] + '.json';
		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);
		window.URL.revokeObjectURL(url);
	}
}

// Initialize map if library is available
document.addEventListener('DOMContentLoaded', function() {
	const mapElement = document.getElementById('salesMap');
	if (mapElement && typeof mapData !== 'undefined' && mapData.length > 0) {
		// Here you would initialize your preferred mapping library
		// For example: Google Maps, Leaflet, or D3.js
		console.log('Map data available:', mapData);
	}
});
</script>