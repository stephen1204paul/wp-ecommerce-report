<?php
/**
 * Sales Patterns Template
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
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( $_GET['date_from'] ) : date( 'Y-m-d', strtotime( '-30 days' ) );
$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( $_GET['date_to'] ) : date( 'Y-m-d' );

// Get hourly and day of week data
$hourly_data = $sales_reports->get_hourly_sales_pattern( array(
	'start' => $date_from,
	'end' => $date_to
) );

$day_of_week_data = $sales_reports->get_day_of_week_analysis( array(
	'start' => $date_from,
	'end' => $date_to
) );

// Helper function to format currency
function format_currency( $amount ) {
	return wc_price( $amount );
}

// Helper function to get hour label
function get_hour_label( $hour ) {
	if ( $hour == 0 ) return '12 AM';
	if ( $hour < 12 ) return $hour . ' AM';
	if ( $hour == 12 ) return '12 PM';
	return ( $hour - 12 ) . ' PM';
}

// Calculate heatmap intensity
function get_heatmap_color( $value, $max_value ) {
	if ( $max_value == 0 ) return '#f0f0f0';

	$intensity = $value / $max_value;

	if ( $intensity > 0.8 ) return '#d73027';      // Dark red
	if ( $intensity > 0.6 ) return '#fc8d59';      // Orange red
	if ( $intensity > 0.4 ) return '#fee090';      // Light orange
	if ( $intensity > 0.2 ) return '#e0f3f8';      // Light blue
	if ( $intensity > 0 ) return '#91bfdb';        // Blue
	return '#f0f0f0';                              // Gray
}

// Get max values for heatmap scaling
$max_hourly_sales = 0;
if ( ! empty( $hourly_data['data'] ) ) {
	$max_hourly_sales = max( array_column( $hourly_data['data'], 'total_sales' ) );
}

$max_daily_sales = 0;
if ( ! empty( $day_of_week_data['data'] ) ) {
	$max_daily_sales = max( array_column( $day_of_week_data['data'], 'total_sales' ) );
}

// Prepare recommendations
$recommendations = array();

// Peak hour recommendations
if ( ! empty( $hourly_data['peak_hour'] ) ) {
	$recommendations[] = array(
		'type' => 'peak_hour',
		'title' => 'Peak Sales Hour',
		'message' => sprintf(
			'Your peak sales hour is %s with %s in sales. Consider scheduling promotions and email campaigns around this time.',
			$hourly_data['peak_hour'],
			format_currency( $hourly_data['peak_sales'] )
		),
		'icon' => '⏰'
	);
}

// Best day recommendations
if ( ! empty( $day_of_week_data['best_day'] ) ) {
	$recommendations[] = array(
		'type' => 'best_day',
		'title' => 'Best Sales Day',
		'message' => sprintf(
			'%s is your best performing day with %s in sales. Launch new products and promotions on this day for maximum impact.',
			$day_of_week_data['best_day'],
			format_currency( $day_of_week_data['best_day_sales'] )
		),
		'icon' => '📅'
	);
}

// Low activity period recommendations
$low_hours = array();
foreach ( $hourly_data['data'] as $hour ) {
	if ( $hour['total_sales'] < ( $hourly_data['peak_sales'] * 0.2 ) ) {
		$low_hours[] = $hour['hour_label'];
	}
}
if ( ! empty( $low_hours ) ) {
	$recommendations[] = array(
		'type' => 'low_activity',
		'title' => 'Low Activity Periods',
		'message' => sprintf(
			'Sales are significantly lower during %s. Consider running special promotions or flash sales during these hours to boost activity.',
			implode( ', ', array_slice( $low_hours, 0, 3 ) )
		),
		'icon' => '📉'
	);
}

// Weekend vs weekday analysis
$weekend_sales = 0;
$weekday_sales = 0;
foreach ( $day_of_week_data['data'] as $day ) {
	if ( in_array( $day['day_name'], array( 'Saturday', 'Sunday' ) ) ) {
		$weekend_sales += $day['total_sales'];
	} else {
		$weekday_sales += $day['total_sales'];
	}
}

if ( $weekend_sales > 0 && $weekday_sales > 0 ) {
	$weekend_avg = $weekend_sales / 2;
	$weekday_avg = $weekday_sales / 5;

	if ( $weekend_avg > $weekday_avg * 1.2 ) {
		$recommendations[] = array(
			'type' => 'weekend_strong',
			'title' => 'Strong Weekend Performance',
			'message' => 'Your weekend sales are significantly higher than weekdays. Ensure adequate inventory and customer support during weekends.',
			'icon' => '🎉'
		);
	} elseif ( $weekday_avg > $weekend_avg * 1.2 ) {
		$recommendations[] = array(
			'type' => 'weekday_strong',
			'title' => 'Strong Weekday Performance',
			'message' => 'Your weekday sales outperform weekends. Consider B2B-focused marketing strategies and business hour promotions.',
			'icon' => '💼'
		);
	}
}
?>

<div class="wrap wcar-sales-patterns">
	<h1>Sales Patterns Analysis</h1>

	<!-- Filters Section -->
	<div class="wcar-filters">
		<form method="get" action="" class="wcar-filter-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( $_GET['page'] ?? '' ); ?>" />
			<input type="hidden" name="tab" value="sales-patterns" />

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
					<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-patterns" class="button">Reset</a>
				</div>
			</div>
		</form>
	</div>

	<!-- Recommendations Section -->
	<?php if ( ! empty( $recommendations ) ) : ?>
		<div class="wcar-recommendations">
			<h2>Insights & Recommendations</h2>
			<div class="recommendations-grid">
				<?php foreach ( $recommendations as $rec ) : ?>
					<div class="recommendation-card <?php echo esc_attr( $rec['type'] ); ?>">
						<div class="rec-icon"><?php echo $rec['icon']; ?></div>
						<div class="rec-content">
							<h3><?php echo esc_html( $rec['title'] ); ?></h3>
							<p><?php echo esc_html( $rec['message'] ); ?></p>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="wcar-patterns-grid">
		<!-- Hourly Sales Heatmap -->
		<div class="pattern-section full-width">
			<h2>Hourly Sales Heatmap</h2>
			<div class="heatmap-container">
				<div class="heatmap-grid">
					<?php for ( $hour = 0; $hour < 24; $hour++ ) : ?>
						<?php
						$hour_data = $hourly_data['data'][$hour] ?? array( 'total_sales' => 0, 'order_count' => 0 );
						$color = get_heatmap_color( $hour_data['total_sales'], $max_hourly_sales );
						?>
						<div class="heatmap-cell" style="background-color: <?php echo $color; ?>;"
						     data-hour="<?php echo $hour; ?>"
						     data-sales="<?php echo esc_attr( $hour_data['total_sales'] ); ?>"
						     data-orders="<?php echo esc_attr( $hour_data['order_count'] ); ?>">
							<div class="cell-hour"><?php echo get_hour_label( $hour ); ?></div>
							<div class="cell-value"><?php echo format_currency( $hour_data['total_sales'] ); ?></div>
							<div class="cell-orders"><?php echo number_format( $hour_data['order_count'] ); ?> orders</div>
						</div>
					<?php endfor; ?>
				</div>
				<div class="heatmap-legend">
					<span class="legend-label">Low</span>
					<div class="legend-gradient"></div>
					<span class="legend-label">High</span>
				</div>
			</div>
		</div>

		<!-- Day of Week Analysis -->
		<div class="pattern-section">
			<h2>Day of Week Performance</h2>
			<div class="day-chart-container">
				<canvas id="dayOfWeekChart"></canvas>
			</div>
			<div class="day-stats">
				<?php if ( ! empty( $day_of_week_data['data'] ) ) : ?>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th>Day</th>
								<th>Orders</th>
								<th>Revenue</th>
								<th>Avg Order</th>
								<th>% of Week</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $day_of_week_data['data'] as $day ) : ?>
								<tr class="<?php echo $day['day_name'] === $day_of_week_data['best_day'] ? 'best-day' : ''; ?>">
									<td>
										<strong><?php echo esc_html( $day['day_name'] ); ?></strong>
										<?php if ( $day['day_name'] === $day_of_week_data['best_day'] ) : ?>
											<span class="badge">Best</span>
										<?php endif; ?>
									</td>
									<td><?php echo number_format( $day['order_count'] ); ?></td>
									<td><?php echo format_currency( $day['total_sales'] ); ?></td>
									<td><?php echo format_currency( $day['avg_order_value'] ); ?></td>
									<td>
										<div class="percentage-bar" style="width: <?php echo esc_attr( $day['percentage_of_week'] ); ?>%;">
											<?php echo number_format( $day['percentage_of_week'], 1 ); ?>%
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<tfoot>
							<tr>
								<th>Total</th>
								<th><?php echo number_format( array_sum( array_column( $day_of_week_data['data'], 'order_count' ) ) ); ?></th>
								<th><?php echo format_currency( $day_of_week_data['weekly_total'] ); ?></th>
								<th>-</th>
								<th>100%</th>
							</tr>
						</tfoot>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<!-- Hourly Chart -->
		<div class="pattern-section">
			<h2>Hourly Sales Trend</h2>
			<div class="hourly-chart-container">
				<canvas id="hourlyChart"></canvas>
			</div>
			<div class="hourly-summary">
				<div class="summary-cards">
					<div class="summary-card">
						<h4>Peak Hour</h4>
						<div class="card-value"><?php echo esc_html( $hourly_data['peak_hour'] ?? '-' ); ?></div>
						<div class="card-subtext"><?php echo format_currency( $hourly_data['peak_sales'] ?? 0 ); ?></div>
					</div>
					<div class="summary-card">
						<h4>Morning Sales<br>(6AM - 12PM)</h4>
						<div class="card-value">
							<?php
							$morning_sales = 0;
							for ( $h = 6; $h < 12; $h++ ) {
								$morning_sales += $hourly_data['data'][$h]['total_sales'] ?? 0;
							}
							echo format_currency( $morning_sales );
							?>
						</div>
					</div>
					<div class="summary-card">
						<h4>Afternoon Sales<br>(12PM - 6PM)</h4>
						<div class="card-value">
							<?php
							$afternoon_sales = 0;
							for ( $h = 12; $h < 18; $h++ ) {
								$afternoon_sales += $hourly_data['data'][$h]['total_sales'] ?? 0;
							}
							echo format_currency( $afternoon_sales );
							?>
						</div>
					</div>
					<div class="summary-card">
						<h4>Evening Sales<br>(6PM - 12AM)</h4>
						<div class="card-value">
							<?php
							$evening_sales = 0;
							for ( $h = 18; $h < 24; $h++ ) {
								$evening_sales += $hourly_data['data'][$h]['total_sales'] ?? 0;
							}
							echo format_currency( $evening_sales );
							?>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Export Actions -->
	<div class="wcar-actions">
		<button class="button" onclick="exportPatternData()">Export Data</button>
		<button class="button" onclick="window.print()">Print Report</button>
	</div>
</div>

<style>
.wcar-sales-patterns {
	padding: 20px;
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

/* Recommendations */
.wcar-recommendations {
	background: #fff;
	padding: 20px;
	margin-bottom: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.wcar-recommendations h2 {
	margin-top: 0;
	margin-bottom: 20px;
}

.recommendations-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
	gap: 15px;
}

.recommendation-card {
	display: flex;
	gap: 15px;
	padding: 15px;
	background: #f8f9fa;
	border-left: 4px solid #007cba;
	border-radius: 4px;
}

.recommendation-card.peak_hour {
	border-left-color: #28a745;
}

.recommendation-card.best_day {
	border-left-color: #17a2b8;
}

.recommendation-card.low_activity {
	border-left-color: #ffc107;
}

.recommendation-card.weekend_strong,
.recommendation-card.weekday_strong {
	border-left-color: #6f42c1;
}

.rec-icon {
	font-size: 32px;
	flex-shrink: 0;
}

.rec-content h3 {
	margin: 0 0 8px 0;
	font-size: 16px;
	color: #333;
}

.rec-content p {
	margin: 0;
	color: #666;
	font-size: 14px;
	line-height: 1.5;
}

/* Patterns Grid */
.wcar-patterns-grid {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 20px;
}

.pattern-section {
	background: #fff;
	padding: 20px;
	border: 1px solid #ddd;
	border-radius: 4px;
}

.pattern-section.full-width {
	grid-column: span 2;
}

.pattern-section h2 {
	margin-top: 0;
	margin-bottom: 20px;
}

/* Heatmap */
.heatmap-container {
	position: relative;
}

.heatmap-grid {
	display: grid;
	grid-template-columns: repeat(6, 1fr);
	gap: 10px;
	margin-bottom: 20px;
}

.heatmap-cell {
	padding: 15px 10px;
	border-radius: 4px;
	text-align: center;
	cursor: pointer;
	transition: transform 0.2s, box-shadow 0.2s;
	position: relative;
}

.heatmap-cell:hover {
	transform: translateY(-2px);
	box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.cell-hour {
	font-size: 12px;
	font-weight: bold;
	color: #333;
	margin-bottom: 5px;
}

.cell-value {
	font-size: 14px;
	font-weight: bold;
	color: #000;
	margin-bottom: 3px;
}

.cell-orders {
	font-size: 11px;
	color: #666;
}

.heatmap-legend {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 10px;
	margin-top: 15px;
}

.legend-gradient {
	width: 200px;
	height: 15px;
	background: linear-gradient(to right, #f0f0f0, #91bfdb, #e0f3f8, #fee090, #fc8d59, #d73027);
	border-radius: 3px;
}

.legend-label {
	font-size: 12px;
	color: #666;
}

/* Charts */
.day-chart-container,
.hourly-chart-container {
	height: 300px;
	margin-bottom: 20px;
}

/* Day Stats Table */
.day-stats table {
	margin-top: 20px;
}

.best-day {
	background: #fff3cd !important;
}

.badge {
	display: inline-block;
	padding: 2px 6px;
	background: #28a745;
	color: #fff;
	font-size: 10px;
	border-radius: 3px;
	margin-left: 5px;
	vertical-align: middle;
}

.percentage-bar {
	display: inline-block;
	background: linear-gradient(to right, #007cba, #0073aa);
	color: #fff;
	padding: 2px 6px;
	border-radius: 3px;
	text-align: center;
	font-size: 11px;
	min-width: 40px;
}

/* Summary Cards */
.summary-cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	gap: 15px;
}

.summary-card {
	padding: 15px;
	background: #f8f8f8;
	border-radius: 4px;
	text-align: center;
}

.summary-card h4 {
	margin: 0 0 10px 0;
	font-size: 12px;
	color: #666;
	font-weight: normal;
	text-transform: uppercase;
}

.card-value {
	font-size: 20px;
	font-weight: bold;
	color: #333;
}

.card-subtext {
	margin-top: 5px;
	font-size: 12px;
	color: #999;
}

/* Actions */
.wcar-actions {
	display: flex;
	gap: 10px;
	margin-top: 20px;
}

/* Mobile Responsive */
@media (max-width: 1024px) {
	.wcar-patterns-grid {
		grid-template-columns: 1fr;
	}

	.pattern-section.full-width {
		grid-column: span 1;
	}

	.heatmap-grid {
		grid-template-columns: repeat(4, 1fr);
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

	.recommendations-grid {
		grid-template-columns: 1fr;
	}

	.heatmap-grid {
		grid-template-columns: repeat(3, 1fr);
		gap: 5px;
	}

	.heatmap-cell {
		padding: 10px 5px;
	}

	.cell-value {
		font-size: 11px;
	}

	.cell-orders {
		font-size: 9px;
	}

	.summary-cards {
		grid-template-columns: 1fr 1fr;
	}
}

/* Print Styles */
@media print {
	.wcar-filters,
	.wcar-actions {
		display: none;
	}

	.wcar-sales-patterns {
		padding: 0;
	}

	.pattern-section,
	.wcar-recommendations {
		border: 1px solid #333;
		page-break-inside: avoid;
	}
}
</style>

<script>
// Chart.js implementation
document.addEventListener('DOMContentLoaded', function() {
	// Day of Week Chart
	const dayCtx = document.getElementById('dayOfWeekChart');
	if (dayCtx && typeof Chart !== 'undefined') {
		const dayData = <?php echo json_encode( $day_of_week_data['data'] ); ?>;

		new Chart(dayCtx, {
			type: 'bar',
			data: {
				labels: dayData.map(item => item.day_name),
				datasets: [{
					label: 'Revenue',
					data: dayData.map(item => item.total_sales),
					backgroundColor: 'rgba(0, 124, 186, 0.8)',
					borderColor: '#007cba',
					borderWidth: 1
				}, {
					label: 'Orders',
					data: dayData.map(item => item.order_count),
					backgroundColor: 'rgba(40, 167, 69, 0.8)',
					borderColor: '#28a745',
					borderWidth: 1,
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
							text: 'Revenue'
						}
					},
					y1: {
						type: 'linear',
						display: true,
						position: 'right',
						title: {
							display: true,
							text: 'Orders'
						},
						grid: {
							drawOnChartArea: false
						}
					}
				}
			}
		});
	}

	// Hourly Chart
	const hourlyCtx = document.getElementById('hourlyChart');
	if (hourlyCtx && typeof Chart !== 'undefined') {
		const hourlyData = <?php echo json_encode( $hourly_data['data'] ); ?>;

		new Chart(hourlyCtx, {
			type: 'line',
			data: {
				labels: hourlyData.map(item => item.hour_label),
				datasets: [{
					label: 'Sales',
					data: hourlyData.map(item => item.total_sales),
					borderColor: '#007cba',
					backgroundColor: 'rgba(0, 124, 186, 0.1)',
					tension: 0.3,
					fill: true
				}, {
					label: 'Orders',
					data: hourlyData.map(item => item.order_count),
					borderColor: '#28a745',
					backgroundColor: 'rgba(40, 167, 69, 0.1)',
					tension: 0.3,
					fill: false,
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
function exportPatternData() {
	const hourlyData = <?php echo json_encode( $hourly_data['data'] ); ?>;
	const dayData = <?php echo json_encode( $day_of_week_data['data'] ); ?>;

	let csv = 'Type,Period,Orders,Revenue,Average Order Value\n';

	// Add hourly data
	hourlyData.forEach(hour => {
		csv += `Hourly,"${hour.hour_label}",${hour.order_count},${hour.total_sales},${hour.avg_order_value}\n`;
	});

	// Add day of week data
	dayData.forEach(day => {
		csv += `Daily,"${day.day_name}",${day.order_count},${day.total_sales},${day.avg_order_value}\n`;
	});

	const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
	const url = window.URL.createObjectURL(blob);
	const link = document.createElement('a');
	link.href = url;
	link.download = 'sales-patterns-' + new Date().toISOString().split('T')[0] + '.csv';
	document.body.appendChild(link);
	link.click();
	document.body.removeChild(link);
	window.URL.revokeObjectURL(url);
}

// Heatmap cell tooltip
document.querySelectorAll('.heatmap-cell').forEach(cell => {
	cell.addEventListener('mouseenter', function(e) {
		const hour = this.getAttribute('data-hour');
		const sales = parseFloat(this.getAttribute('data-sales'));
		const orders = this.getAttribute('data-orders');

		// You could add a tooltip library here for better tooltips
		this.title = `Hour ${hour}: ${orders} orders, $${sales.toFixed(2)} in sales`;
	});
});
</script>