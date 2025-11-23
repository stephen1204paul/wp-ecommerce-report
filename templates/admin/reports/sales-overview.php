<?php
/**
 * Sales Overview Template
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get sales data
$sales_reports = new WCAR_Sales_Reports();

// Get date range from filters
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( $_GET['date_from'] ) : date( 'Y-m-01' );
$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( $_GET['date_to'] ) : date( 'Y-m-d' );
$interval = isset( $_GET['interval'] ) ? sanitize_text_field( $_GET['interval'] ) : 'daily';
$compare = isset( $_GET['compare'] ) ? true : false;

// Calculate comparison period if enabled
$compare_period = array();
if ( $compare ) {
	$days_diff = ( strtotime( $date_to ) - strtotime( $date_from ) ) / 86400 + 1;
	$compare_period = array(
		'start' => date( 'Y-m-d', strtotime( $date_from . " -{$days_diff} days" ) ),
		'end' => date( 'Y-m-d', strtotime( $date_to . " -{$days_diff} days" ) )
	);
}

// Get sales data
$sales_data = $sales_reports->get_sales_by_date(
	$date_from,
	$date_to,
	$interval,
	array(),
	'period',
	'ASC',
	1,
	100,
	$compare_period
);

// Get payment methods data
$payment_methods = $sales_reports->get_sales_by_payment_method( array(
	'date_from' => $date_from,
	'date_to' => $date_to
) );

// Get shipping methods data
$shipping_methods = $sales_reports->get_sales_by_shipping_method( array(
	'date_from' => $date_from,
	'date_to' => $date_to
) );

// Helper function to format currency
function format_currency( $amount ) {
	return wc_price( $amount );
}

// Helper function to format percentage change
function format_change( $change ) {
	$class = $change > 0 ? 'positive' : ( $change < 0 ? 'negative' : 'neutral' );
	$arrow = $change > 0 ? '↑' : ( $change < 0 ? '↓' : '→' );
	return sprintf( '<span class="change %s">%s %.1f%%</span>', $class, $arrow, abs( $change ) );
}
?>

<div class="wrap wcar-sales-overview">
	<h1>Sales Overview</h1>

	<!-- Date Range Filter -->
	<div class="wcar-filters">
		<form method="get" action="" class="wcar-filter-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( $_GET['page'] ?? '' ); ?>" />
			<input type="hidden" name="tab" value="sales-overview" />

			<div class="filter-group">
				<label for="date_from">From:</label>
				<input type="date" id="date_from" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
			</div>

			<div class="filter-group">
				<label for="date_to">To:</label>
				<input type="date" id="date_to" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
			</div>

			<div class="filter-group">
				<label for="interval">Interval:</label>
				<select id="interval" name="interval">
					<option value="daily" <?php selected( $interval, 'daily' ); ?>>Daily</option>
					<option value="weekly" <?php selected( $interval, 'weekly' ); ?>>Weekly</option>
					<option value="monthly" <?php selected( $interval, 'monthly' ); ?>>Monthly</option>
					<option value="yearly" <?php selected( $interval, 'yearly' ); ?>>Yearly</option>
				</select>
			</div>

			<div class="filter-group">
				<label>
					<input type="checkbox" name="compare" value="1" <?php checked( $compare ); ?> />
					Compare with previous period
				</label>
			</div>

			<div class="filter-group">
				<button type="submit" class="button button-primary">Apply Filters</button>
				<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-overview" class="button">Reset</a>
			</div>
		</form>
	</div>

	<!-- Summary Metrics Cards -->
	<div class="wcar-summary-cards">
		<div class="summary-card">
			<div class="card-header">
				<h3>Total Sales</h3>
				<?php if ( $compare && isset( $sales_data['comparison']['percentage_change']['total_sales'] ) ) : ?>
					<?php echo format_change( $sales_data['comparison']['percentage_change']['total_sales'] ); ?>
				<?php endif; ?>
			</div>
			<div class="card-value">
				<?php echo format_currency( $sales_data['summary']['total_sales'] ); ?>
			</div>
			<?php if ( $compare && isset( $sales_data['comparison']['total_sales'] ) ) : ?>
				<div class="card-comparison">
					Previous: <?php echo format_currency( $sales_data['comparison']['total_sales'] ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="summary-card">
			<div class="card-header">
				<h3>Total Orders</h3>
				<?php if ( $compare && isset( $sales_data['comparison']['percentage_change']['total_orders'] ) ) : ?>
					<?php echo format_change( $sales_data['comparison']['percentage_change']['total_orders'] ); ?>
				<?php endif; ?>
			</div>
			<div class="card-value">
				<?php echo number_format( $sales_data['summary']['total_orders'] ); ?>
			</div>
			<?php if ( $compare && isset( $sales_data['comparison']['total_orders'] ) ) : ?>
				<div class="card-comparison">
					Previous: <?php echo number_format( $sales_data['comparison']['total_orders'] ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="summary-card">
			<div class="card-header">
				<h3>Average Order Value</h3>
				<?php if ( $compare && isset( $sales_data['comparison']['percentage_change']['avg_order_value'] ) ) : ?>
					<?php echo format_change( $sales_data['comparison']['percentage_change']['avg_order_value'] ); ?>
				<?php endif; ?>
			</div>
			<div class="card-value">
				<?php echo format_currency( $sales_data['summary']['avg_order_value'] ); ?>
			</div>
			<?php if ( $compare && isset( $sales_data['comparison']['avg_order_value'] ) ) : ?>
				<div class="card-comparison">
					Previous: <?php echo format_currency( $sales_data['comparison']['avg_order_value'] ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="summary-card">
			<div class="card-header">
				<h3>Units Sold</h3>
				<?php if ( $compare && isset( $sales_data['comparison']['percentage_change']['total_items'] ) ) : ?>
					<?php echo format_change( $sales_data['comparison']['percentage_change']['total_items'] ); ?>
				<?php endif; ?>
			</div>
			<div class="card-value">
				<?php echo number_format( $sales_data['summary']['total_items'] ); ?>
			</div>
			<?php if ( $compare && isset( $sales_data['comparison']['total_items'] ) ) : ?>
				<div class="card-comparison">
					Previous: <?php echo number_format( $sales_data['comparison']['total_items'] ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="summary-card">
			<div class="card-header">
				<h3>Unique Customers</h3>
				<?php if ( $compare && isset( $sales_data['comparison']['percentage_change']['unique_customers'] ) ) : ?>
					<?php echo format_change( $sales_data['comparison']['percentage_change']['unique_customers'] ); ?>
				<?php endif; ?>
			</div>
			<div class="card-value">
				<?php echo number_format( $sales_data['summary']['unique_customers'] ); ?>
			</div>
			<?php if ( $compare && isset( $sales_data['comparison']['unique_customers'] ) ) : ?>
				<div class="card-comparison">
					Previous: <?php echo number_format( $sales_data['comparison']['unique_customers'] ); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<!-- Sales Trend Chart -->
	<div class="wcar-chart-container">
		<h2>Sales Trend</h2>
		<canvas id="salesTrendChart"></canvas>
	</div>

	<div class="wcar-row">
		<!-- Payment Methods Breakdown -->
		<div class="wcar-half-column">
			<h2>Payment Methods</h2>
			<div class="wcar-table-container">
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th>Method</th>
							<th>Orders</th>
							<th>Revenue</th>
							<th>%</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! empty( $payment_methods ) ) : ?>
							<?php foreach ( $payment_methods as $method ) : ?>
								<tr>
									<td><?php echo esc_html( $method['payment_method_title'] ?: $method['payment_method'] ); ?></td>
									<td><?php echo number_format( $method['order_count'] ); ?></td>
									<td><?php echo format_currency( $method['total_sales'] ); ?></td>
									<td>
										<div class="percentage-bar" style="width: <?php echo esc_attr( $method['percentage'] ); ?>%;">
											<?php echo esc_html( $method['percentage'] ); ?>%
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php else : ?>
							<tr>
								<td colspan="4">No payment data available for the selected period.</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>

		<!-- Shipping Methods Breakdown -->
		<div class="wcar-half-column">
			<h2>Shipping Methods</h2>
			<div class="wcar-table-container">
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th>Method</th>
							<th>Orders</th>
							<th>Avg Cost</th>
							<th>Total</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! empty( $shipping_methods ) ) : ?>
							<?php foreach ( $shipping_methods as $method ) : ?>
								<tr>
									<td><?php echo esc_html( $method['shipping_method_title'] ); ?></td>
									<td><?php echo number_format( $method['order_count'] ); ?></td>
									<td><?php echo format_currency( $method['avg_shipping_cost'] ); ?></td>
									<td><?php echo format_currency( $method['total_shipping_cost'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php else : ?>
							<tr>
								<td colspan="4">No shipping data available for the selected period.</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- Sales Details Table -->
	<div class="wcar-sales-details">
		<h2>Sales Details by <?php echo ucfirst( $interval ); ?></h2>
		<div class="wcar-table-container wcar-responsive-table">
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>Period</th>
						<th>Orders</th>
						<th>Items Sold</th>
						<th>Total Sales</th>
						<th>Avg Order Value</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! empty( $sales_data['data'] ) ) : ?>
						<?php foreach ( $sales_data['data'] as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['period'] ); ?></td>
								<td><?php echo number_format( $row['order_count'] ); ?></td>
								<td><?php echo number_format( $row['items_sold'] ); ?></td>
								<td><?php echo format_currency( $row['total_sales'] ); ?></td>
								<td><?php echo format_currency( $row['avg_order_value'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="5">No sales data available for the selected period.</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>

	<!-- Export Button -->
	<div class="wcar-actions">
		<button class="button" onclick="exportSalesData()">Export to CSV</button>
		<button class="button" onclick="window.print()">Print Report</button>
	</div>
</div>

<style>
.wcar-sales-overview {
	padding: 20px;
}

.wcar-filters {
	background: #fff;
	padding: 20px;
	margin-bottom: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-filter-form {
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

.wcar-summary-cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 20px;
	margin-bottom: 30px;
}

.summary-card {
	background: #fff;
	padding: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
	box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.card-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 10px;
}

.card-header h3 {
	margin: 0;
	font-size: 14px;
	color: #666;
	font-weight: normal;
}

.card-value {
	font-size: 24px;
	font-weight: bold;
	color: #333;
}

.card-comparison {
	margin-top: 10px;
	font-size: 12px;
	color: #999;
}

.change {
	padding: 2px 6px;
	border-radius: 3px;
	font-size: 11px;
	font-weight: bold;
}

.change.positive {
	background: #d4edda;
	color: #155724;
}

.change.negative {
	background: #f8d7da;
	color: #721c24;
}

.change.neutral {
	background: #f0f0f0;
	color: #666;
}

.wcar-chart-container {
	background: #fff;
	padding: 20px;
	margin-bottom: 30px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-chart-container h2 {
	margin-top: 0;
}

.wcar-row {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 20px;
	margin-bottom: 30px;
}

.wcar-half-column {
	background: #fff;
	padding: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-half-column h2 {
	margin-top: 0;
}

.wcar-table-container {
	overflow-x: auto;
}

.wcar-responsive-table {
	margin-top: 20px;
}

.wcar-sales-details {
	background: #fff;
	padding: 20px;
	margin-bottom: 30px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-sales-details h2 {
	margin-top: 0;
}

.percentage-bar {
	background: linear-gradient(to right, #007cba, #0073aa);
	color: #fff;
	padding: 2px 6px;
	border-radius: 3px;
	text-align: center;
	font-size: 11px;
	max-width: 100px;
}

.wcar-actions {
	display: flex;
	gap: 10px;
	margin-top: 20px;
}

/* Mobile Responsive */
@media (max-width: 768px) {
	.wcar-filter-form {
		flex-direction: column;
		align-items: stretch;
	}

	.filter-group {
		flex-direction: column;
		align-items: stretch;
	}

	.wcar-summary-cards {
		grid-template-columns: 1fr;
	}

	.wcar-row {
		grid-template-columns: 1fr;
	}

	.wcar-responsive-table {
		overflow-x: auto;
		-webkit-overflow-scrolling: touch;
	}

	.wcar-responsive-table table {
		min-width: 600px;
	}
}

/* Print Styles */
@media print {
	.wcar-filters,
	.wcar-actions {
		display: none;
	}

	.wcar-sales-overview {
		padding: 0;
	}

	.summary-card,
	.wcar-chart-container,
	.wcar-half-column,
	.wcar-sales-details {
		border: 1px solid #333;
		page-break-inside: avoid;
	}
}
</style>

<script>
// Chart.js implementation for sales trend
document.addEventListener('DOMContentLoaded', function() {
	const ctx = document.getElementById('salesTrendChart');
	if (ctx && typeof Chart !== 'undefined') {
		const salesData = <?php echo json_encode( $sales_data['data'] ); ?>;

		new Chart(ctx, {
			type: 'line',
			data: {
				labels: salesData.map(item => item.period),
				datasets: [{
					label: 'Total Sales',
					data: salesData.map(item => item.total_sales),
					borderColor: '#007cba',
					backgroundColor: 'rgba(0, 124, 186, 0.1)',
					tension: 0.3
				}, {
					label: 'Order Count',
					data: salesData.map(item => item.order_count),
					borderColor: '#28a745',
					backgroundColor: 'rgba(40, 167, 69, 0.1)',
					tension: 0.3,
					yAxisID: 'y1'
				}]
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				plugins: {
					legend: {
						display: true,
						position: 'top'
					}
				},
				scales: {
					y: {
						type: 'linear',
						display: true,
						position: 'left',
						title: {
							display: true,
							text: 'Sales Amount'
						}
					},
					y1: {
						type: 'linear',
						display: true,
						position: 'right',
						title: {
							display: true,
							text: 'Order Count'
						},
						grid: {
							drawOnChartArea: false
						}
					}
				}
			}
		});
	}
});

// Export functionality
function exportSalesData() {
	const data = <?php echo json_encode( $sales_data['data'] ); ?>;
	let csv = 'Period,Orders,Items Sold,Total Sales,Average Order Value\n';

	data.forEach(row => {
		csv += `${row.period},${row.order_count},${row.items_sold},${row.total_sales},${row.avg_order_value}\n`;
	});

	const blob = new Blob([csv], { type: 'text/csv' });
	const url = window.URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	a.download = 'sales-overview-' + new Date().toISOString().split('T')[0] + '.csv';
	document.body.appendChild(a);
	a.click();
	document.body.removeChild(a);
	window.URL.revokeObjectURL(url);
}
</script>