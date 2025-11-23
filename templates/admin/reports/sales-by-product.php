<?php
/**
 * Sales by Product Template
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
$product_reports = new WCAR_Product_Reports();

// Get filters from request
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( $_GET['date_from'] ) : date( 'Y-m-01' );
$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( $_GET['date_to'] ) : date( 'Y-m-d' );
$category_id = isset( $_GET['category_id'] ) ? intval( $_GET['category_id'] ) : 0;
$search_sku = isset( $_GET['sku'] ) ? sanitize_text_field( $_GET['sku'] ) : '';
$sort_by = isset( $_GET['sort_by'] ) ? sanitize_text_field( $_GET['sort_by'] ) : 'total_sales';
$sort_order = isset( $_GET['sort_order'] ) ? sanitize_text_field( $_GET['sort_order'] ) : 'DESC';
$page = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
$per_page = 20;

// Build filters array
$filters = array(
	'date_from' => $date_from,
	'date_to' => $date_to
);

if ( $category_id > 0 ) {
	$filters['category_id'] = $category_id;
}

if ( ! empty( $search_sku ) ) {
	$filters['sku'] = $search_sku;
}

// Get product sales data
$products_data = $sales_reports->get_sales_by_product(
	$filters,
	$per_page,
	$sort_by,
	$sort_order,
	$page
);

// Get top sellers for sidebar
$top_sellers = $product_reports->get_top_sellers(
	array( 'start' => $date_from, 'end' => $date_to ),
	5
);

// Get slow movers for sidebar
$slow_movers = $product_reports->get_slow_movers(
	array( 'start' => $date_from, 'end' => $date_to ),
	5
);

// Get categories for filter dropdown
$categories = get_terms( array(
	'taxonomy' => 'product_cat',
	'hide_empty' => false,
	'orderby' => 'name',
	'order' => 'ASC'
) );

// Calculate total revenue for percentage calculations
$total_revenue = array_sum( array_column( $products_data['data'], 'total_sales' ) );

// Helper function to format currency
function format_currency( $amount ) {
	return wc_price( $amount );
}

// Helper function to get sort link
function get_sort_link( $column ) {
	$current_sort = isset( $_GET['sort_by'] ) ? $_GET['sort_by'] : 'total_sales';
	$current_order = isset( $_GET['sort_order'] ) ? $_GET['sort_order'] : 'DESC';

	$new_order = ( $current_sort === $column && $current_order === 'DESC' ) ? 'ASC' : 'DESC';

	$args = $_GET;
	$args['sort_by'] = $column;
	$args['sort_order'] = $new_order;

	return add_query_arg( $args );
}

// Helper function to get sort indicator
function get_sort_indicator( $column ) {
	$current_sort = isset( $_GET['sort_by'] ) ? $_GET['sort_by'] : 'total_sales';
	$current_order = isset( $_GET['sort_order'] ) ? $_GET['sort_order'] : 'DESC';

	if ( $current_sort === $column ) {
		return $current_order === 'DESC' ? ' ↓' : ' ↑';
	}
	return '';
}
?>

<div class="wrap wcar-sales-by-product">
	<h1>Sales by Product</h1>

	<!-- Filters Section -->
	<div class="wcar-filters">
		<form method="get" action="" class="wcar-filter-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( $_GET['page'] ?? '' ); ?>" />
			<input type="hidden" name="tab" value="sales-by-product" />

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
					<label for="category_id">Category:</label>
					<select id="category_id" name="category_id">
						<option value="">All Categories</option>
						<?php if ( ! empty( $categories ) ) : ?>
							<?php foreach ( $categories as $category ) : ?>
								<option value="<?php echo esc_attr( $category->term_id ); ?>" <?php selected( $category_id, $category->term_id ); ?>>
									<?php echo esc_html( $category->name ); ?> (<?php echo esc_html( $category->count ); ?>)
								</option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</div>

				<div class="filter-group">
					<label for="sku">SKU Search:</label>
					<input type="text" id="sku" name="sku" value="<?php echo esc_attr( $search_sku ); ?>" placeholder="Search by SKU..." />
				</div>

				<div class="filter-group">
					<button type="submit" class="button button-primary">Apply Filters</button>
					<a href="?page=<?php echo esc_attr( $_GET['page'] ?? '' ); ?>&tab=sales-by-product" class="button">Reset</a>
				</div>
			</div>
		</form>
	</div>

	<div class="wcar-content-wrapper">
		<!-- Main Content -->
		<div class="wcar-main-content">
			<!-- Products Table -->
			<div class="wcar-products-table">
				<div class="table-header">
					<h2>Product Sales Performance</h2>
					<div class="table-actions">
						<button class="button" onclick="exportProductData()">Export to CSV</button>
					</div>
				</div>

				<div class="wcar-table-container wcar-responsive-table">
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th class="column-product">
									<a href="<?php echo esc_url( get_sort_link( 'product_name' ) ); ?>">
										Product Name<?php echo get_sort_indicator( 'product_name' ); ?>
									</a>
								</th>
								<th class="column-sku">SKU</th>
								<th class="column-quantity">
									<a href="<?php echo esc_url( get_sort_link( 'quantity_sold' ) ); ?>">
										Qty Sold<?php echo get_sort_indicator( 'quantity_sold' ); ?>
									</a>
								</th>
								<th class="column-revenue">
									<a href="<?php echo esc_url( get_sort_link( 'total_sales' ) ); ?>">
										Revenue<?php echo get_sort_indicator( 'total_sales' ); ?>
									</a>
								</th>
								<th class="column-average">
									<a href="<?php echo esc_url( get_sort_link( 'avg_price' ) ); ?>">
										Avg Price<?php echo get_sort_indicator( 'avg_price' ); ?>
									</a>
								</th>
								<th class="column-percentage">% of Total</th>
								<th class="column-orders">
									<a href="<?php echo esc_url( get_sort_link( 'order_count' ) ); ?>">
										Orders<?php echo get_sort_indicator( 'order_count' ); ?>
									</a>
								</th>
								<th class="column-actions">Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! empty( $products_data['data'] ) ) : ?>
								<?php foreach ( $products_data['data'] as $product ) : ?>
									<tr>
										<td class="column-product">
											<strong>
												<a href="<?php echo esc_url( get_edit_post_link( $product['product_id'] ) ); ?>" target="_blank">
													<?php echo esc_html( $product['product_name'] ); ?>
												</a>
											</strong>
											<?php if ( $product['variation_id'] ) : ?>
												<span class="variation-indicator">(Variation)</span>
											<?php endif; ?>
										</td>
										<td class="column-sku">
											<?php echo esc_html( $product['sku'] ?: '-' ); ?>
										</td>
										<td class="column-quantity">
											<?php echo number_format( $product['quantity_sold'] ); ?>
										</td>
										<td class="column-revenue">
											<?php echo format_currency( $product['total_sales'] ); ?>
										</td>
										<td class="column-average">
											<?php echo format_currency( $product['avg_price'] ); ?>
										</td>
										<td class="column-percentage">
											<div class="percentage-wrapper">
												<div class="percentage-bar" style="width: <?php echo esc_attr( $product['percentage_of_total'] ); ?>%;">
													<?php echo number_format( $product['percentage_of_total'], 1 ); ?>%
												</div>
											</div>
										</td>
										<td class="column-orders">
											<?php echo number_format( $product['order_count'] ); ?>
										</td>
										<td class="column-actions">
											<a href="?page=wcar-reports&tab=product-detail&product_id=<?php echo esc_attr( $product['product_id'] ); ?>" class="button button-small">
												View Details
											</a>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr>
									<td colspan="8" class="no-data">No product sales data found for the selected filters.</td>
								</tr>
							<?php endif; ?>
						</tbody>
						<tfoot>
							<tr class="summary-row">
								<th colspan="2">Total</th>
								<th><?php echo number_format( array_sum( array_column( $products_data['data'], 'quantity_sold' ) ) ); ?></th>
								<th><?php echo format_currency( array_sum( array_column( $products_data['data'], 'total_sales' ) ) ); ?></th>
								<th>-</th>
								<th>100%</th>
								<th><?php echo number_format( array_sum( array_column( $products_data['data'], 'order_count' ) ) ); ?></th>
								<th>-</th>
							</tr>
						</tfoot>
					</table>
				</div>

				<!-- Pagination -->
				<?php if ( $products_data['pagination']['total_pages'] > 1 ) : ?>
					<div class="tablenav bottom">
						<div class="tablenav-pages">
							<span class="displaying-num">
								<?php
								printf(
									'%d items',
									$products_data['pagination']['total']
								);
								?>
							</span>
							<?php
							$pagination_args = array(
								'base' => add_query_arg( 'paged', '%#%' ),
								'format' => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total' => $products_data['pagination']['total_pages'],
								'current' => $page
							);
							echo paginate_links( $pagination_args );
							?>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<!-- Sidebar -->
		<div class="wcar-sidebar">
			<!-- Top Sellers Widget -->
			<div class="widget">
				<h3>Top 5 Best Sellers</h3>
				<div class="widget-content">
					<?php if ( ! empty( $top_sellers ) ) : ?>
						<ol class="top-products-list">
							<?php foreach ( $top_sellers as $product ) : ?>
								<li>
									<div class="product-item">
										<div class="product-name">
											<a href="<?php echo esc_url( get_edit_post_link( $product['product_id'] ) ); ?>" target="_blank">
												<?php echo esc_html( $product['product_name'] ); ?>
											</a>
										</div>
										<div class="product-stats">
											<span class="stat-value"><?php echo format_currency( $product['total_revenue'] ); ?></span>
											<span class="stat-label"><?php echo number_format( $product['quantity_sold'] ); ?> sold</span>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php else : ?>
						<p class="no-data">No sales data available.</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Slow Movers Widget -->
			<div class="widget">
				<h3>Slow Moving Products</h3>
				<div class="widget-content">
					<?php if ( ! empty( $slow_movers ) ) : ?>
						<ul class="slow-products-list">
							<?php foreach ( $slow_movers as $product ) : ?>
								<li>
									<div class="product-item">
										<div class="product-name">
											<a href="<?php echo esc_url( get_edit_post_link( $product['product_id'] ) ); ?>" target="_blank">
												<?php echo esc_html( $product['product_name'] ); ?>
											</a>
										</div>
										<div class="product-stats">
											<span class="stat-value"><?php echo number_format( $product['stock_quantity'] ); ?> in stock</span>
											<span class="stat-label">
												<?php
												if ( $product['days_since_last_sale'] < 9999 ) {
													echo $product['days_since_last_sale'] . ' days since last sale';
												} else {
													echo 'No recent sales';
												}
												?>
											</span>
										</div>
										<div class="recommendation">
											<?php echo esc_html( $product['recommendation'] ); ?>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="no-data">No slow moving products found.</p>
					<?php endif; ?>
				</div>
			</div>

			<!-- Quick Stats Widget -->
			<div class="widget">
				<h3>Quick Stats</h3>
				<div class="widget-content">
					<div class="quick-stats">
						<div class="stat-item">
							<div class="stat-label">Total Products Sold</div>
							<div class="stat-value"><?php echo count( $products_data['data'] ); ?></div>
						</div>
						<div class="stat-item">
							<div class="stat-label">Total Revenue</div>
							<div class="stat-value"><?php echo format_currency( $total_revenue ); ?></div>
						</div>
						<div class="stat-item">
							<div class="stat-label">Average Product Price</div>
							<div class="stat-value">
								<?php
								$avg_prices = array_column( $products_data['data'], 'avg_price' );
								echo format_currency( ! empty( $avg_prices ) ? array_sum( $avg_prices ) / count( $avg_prices ) : 0 );
								?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<style>
.wcar-sales-by-product {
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
	min-width: 800px;
}

.column-product {
	width: 25%;
}

.column-sku {
	width: 10%;
}

.column-quantity {
	width: 10%;
	text-align: right;
}

.column-revenue {
	width: 12%;
	text-align: right;
}

.column-average {
	width: 10%;
	text-align: right;
}

.column-percentage {
	width: 10%;
}

.column-orders {
	width: 8%;
	text-align: right;
}

.column-actions {
	width: 15%;
	text-align: center;
}

.variation-indicator {
	font-size: 11px;
	color: #666;
	font-style: italic;
	margin-left: 5px;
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
	background: linear-gradient(to right, #007cba, #0073aa);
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

.top-products-list,
.slow-products-list {
	margin: 0;
	padding: 0;
	list-style-position: inside;
}

.slow-products-list {
	list-style: none;
}

.product-item {
	margin-bottom: 12px;
	padding-bottom: 12px;
	border-bottom: 1px solid #eee;
}

.product-item:last-child {
	margin-bottom: 0;
	padding-bottom: 0;
	border-bottom: none;
}

.product-name {
	font-weight: 500;
	margin-bottom: 5px;
}

.product-name a {
	text-decoration: none;
}

.product-stats {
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

.recommendation {
	font-size: 11px;
	color: #d63638;
	margin-top: 5px;
	font-style: italic;
}

.quick-stats {
	display: flex;
	flex-direction: column;
	gap: 15px;
}

.stat-item {
	padding: 10px;
	background: #f8f8f8;
	border-radius: 4px;
}

.stat-item .stat-label {
	font-size: 12px;
	color: #666;
	margin-bottom: 5px;
}

.stat-item .stat-value {
	font-size: 18px;
	font-weight: bold;
	color: #333;
}

/* Pagination */
.tablenav {
	margin-top: 20px;
	display: flex;
	justify-content: flex-end;
}

.tablenav-pages {
	display: flex;
	align-items: center;
	gap: 10px;
}

.page-numbers {
	padding: 4px 8px;
	text-decoration: none;
	border: 1px solid #ddd;
	background: #fff;
	color: #333;
}

.page-numbers.current {
	background: #007cba;
	color: #fff;
	border-color: #007cba;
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

	.table-header {
		flex-direction: column;
		align-items: flex-start;
		gap: 10px;
	}

	.wcar-responsive-table {
		overflow-x: auto;
		-webkit-overflow-scrolling: touch;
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
	.tablenav,
	.wcar-sidebar {
		display: none;
	}

	.wcar-content-wrapper {
		grid-template-columns: 1fr;
	}

	.wcar-main-content {
		border: 1px solid #333;
	}
}
</style>

<script>
// Export functionality
function exportProductData() {
	const data = <?php echo json_encode( $products_data['data'] ); ?>;
	let csv = 'Product Name,SKU,Quantity Sold,Revenue,Average Price,% of Total,Order Count\n';

	data.forEach(row => {
		csv += `"${row.product_name}","${row.sku || '-'}",${row.quantity_sold},${row.total_sales},${row.avg_price},${row.percentage_of_total},${row.order_count}\n`;
	});

	const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
	const url = window.URL.createObjectURL(blob);
	const link = document.createElement('a');
	link.href = url;
	link.download = 'product-sales-' + new Date().toISOString().split('T')[0] + '.csv';
	document.body.appendChild(link);
	link.click();
	document.body.removeChild(link);
	window.URL.revokeObjectURL(url);
}
</script>