<?php
/**
 * WooCommerce Advanced Reporting - Product Reports
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product Reports Class
 *
 * Handles product-specific reporting functionality
 */
class WCAR_Product_Reports {

	/**
	 * Database object
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Constructor
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Get top selling products
	 *
	 * @param array $date_range Date range filter
	 * @param int $limit Number of products to return
	 * @return array
	 */
	public function get_top_sellers( $date_range = array(), $limit = 10 ) {
		$query = "
			SELECT
				p.ID as product_id,
				p.post_title as product_name,
				p.post_name as product_slug,
				pm_sku.meta_value as sku,
				pm_price.meta_value as regular_price,
				pm_sale_price.meta_value as sale_price,
				pm_stock.meta_value as stock_quantity,
				pm_stock_status.meta_value as stock_status,
				COALESCE(sales.quantity_sold, 0) as quantity_sold,
				COALESCE(sales.total_revenue, 0) as total_revenue,
				COALESCE(sales.order_count, 0) as order_count,
				COALESCE(sales.avg_price, 0) as avg_selling_price,
				COALESCE(sales.last_sale_date, NULL) as last_sale_date,
				COALESCE(reviews.avg_rating, 0) as avg_rating,
				COALESCE(reviews.review_count, 0) as review_count
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_sku
				ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
			LEFT JOIN {$this->wpdb->postmeta} pm_price
				ON p.ID = pm_price.post_id AND pm_price.meta_key = '_regular_price'
			LEFT JOIN {$this->wpdb->postmeta} pm_sale_price
				ON p.ID = pm_sale_price.post_id AND pm_sale_price.meta_key = '_sale_price'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock
				ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock_status
				ON p.ID = pm_stock_status.post_id AND pm_stock_status.meta_key = '_stock_status'
			LEFT JOIN (
				SELECT
					oim_product.meta_value as product_id,
					SUM(oim_qty.meta_value) as quantity_sold,
					SUM(oim_total.meta_value) as total_revenue,
					COUNT(DISTINCT oi.order_id) as order_count,
					AVG(oim_total.meta_value / NULLIF(oim_qty.meta_value, 0)) as avg_price,
					MAX(o.post_date) as last_sale_date
				FROM {$this->wpdb->prefix}woocommerce_order_items oi
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
					ON oi.order_item_id = oim_product.order_item_id
					AND oim_product.meta_key = '_product_id'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
					ON oi.order_item_id = oim_qty.order_item_id
					AND oim_qty.meta_key = '_qty'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
					ON oi.order_item_id = oim_total.order_item_id
					AND oim_total.meta_key = '_line_total'
				INNER JOIN {$this->wpdb->posts} o
					ON oi.order_id = o.ID
				WHERE oi.order_item_type = 'line_item'
					AND o.post_status IN ('wc-completed', 'wc-processing')
		";

		$sales_params = array();

		// Apply date filter to sales subquery
		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$sales_params[] = $date_range['start'];
			$sales_params[] = $date_range['end'];
		}

		$query .= " GROUP BY oim_product.meta_value";

		// Close sales subquery
		$query .= " ) sales ON p.ID = sales.product_id";

		// Add reviews subquery
		$query .= "
			LEFT JOIN (
				SELECT
					comment_post_ID as product_id,
					AVG(cm_rating.meta_value) as avg_rating,
					COUNT(DISTINCT c.comment_ID) as review_count
				FROM {$this->wpdb->comments} c
				LEFT JOIN {$this->wpdb->commentmeta} cm_rating
					ON c.comment_ID = cm_rating.comment_id
					AND cm_rating.meta_key = 'rating'
				WHERE c.comment_type = 'review'
					AND c.comment_approved = '1'
				GROUP BY comment_post_ID
			) reviews ON p.ID = reviews.product_id
		";

		// Main query conditions
		$query .= "
			WHERE p.post_type IN ('product', 'product_variation')
				AND p.post_status = 'publish'
			ORDER BY quantity_sold DESC, total_revenue DESC
			LIMIT %d
		";

		// Add limit to parameters
		$sales_params[] = $limit;

		// Execute query
		if ( ! empty( $sales_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $sales_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $this->wpdb->prepare( $query, $limit ), ARRAY_A );
		}

		// Calculate additional metrics
		foreach ( $results as &$product ) {
			// Calculate margin if cost is available
			if ( ! empty( $product['regular_price'] ) && $product['regular_price'] > 0 ) {
				$product['margin_percentage'] = round(
					( ( $product['avg_selling_price'] - ( $product['regular_price'] * 0.7 ) ) / $product['avg_selling_price'] ) * 100,
					2
				);
			} else {
				$product['margin_percentage'] = 0;
			}

			// Add trend indicator
			$product['trend'] = $this->get_product_trend( $product['product_id'], $date_range );

			// Format currency values
			$product['total_revenue'] = floatval( $product['total_revenue'] );
			$product['avg_selling_price'] = floatval( $product['avg_selling_price'] );
			$product['regular_price'] = floatval( $product['regular_price'] );
			$product['sale_price'] = floatval( $product['sale_price'] );
		}

		return $results;
	}

	/**
	 * Get slow moving products
	 *
	 * @param array $date_range Date range filter
	 * @param int $limit Number of products to return
	 * @return array
	 */
	public function get_slow_movers( $date_range = array(), $limit = 10 ) {
		$query = "
			SELECT
				p.ID as product_id,
				p.post_title as product_name,
				p.post_name as product_slug,
				pm_sku.meta_value as sku,
				pm_price.meta_value as regular_price,
				pm_stock.meta_value as stock_quantity,
				pm_stock_status.meta_value as stock_status,
				COALESCE(sales.quantity_sold, 0) as quantity_sold,
				COALESCE(sales.total_revenue, 0) as total_revenue,
				COALESCE(sales.order_count, 0) as order_count,
				COALESCE(sales.days_since_last_sale, 9999) as days_since_last_sale,
				COALESCE(sales.last_sale_date, NULL) as last_sale_date,
				DATEDIFF(NOW(), p.post_date) as days_in_catalog,
				pm_stock.meta_value * pm_price.meta_value as inventory_value
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_sku
				ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
			LEFT JOIN {$this->wpdb->postmeta} pm_price
				ON p.ID = pm_price.post_id AND pm_price.meta_key = '_regular_price'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock
				ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock_status
				ON p.ID = pm_stock_status.post_id AND pm_stock_status.meta_key = '_stock_status'
			LEFT JOIN (
				SELECT
					oim_product.meta_value as product_id,
					SUM(oim_qty.meta_value) as quantity_sold,
					SUM(oim_total.meta_value) as total_revenue,
					COUNT(DISTINCT oi.order_id) as order_count,
					MAX(o.post_date) as last_sale_date,
					DATEDIFF(NOW(), MAX(o.post_date)) as days_since_last_sale
				FROM {$this->wpdb->prefix}woocommerce_order_items oi
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
					ON oi.order_item_id = oim_product.order_item_id
					AND oim_product.meta_key = '_product_id'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
					ON oi.order_item_id = oim_qty.order_item_id
					AND oim_qty.meta_key = '_qty'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
					ON oi.order_item_id = oim_total.order_item_id
					AND oim_total.meta_key = '_line_total'
				INNER JOIN {$this->wpdb->posts} o
					ON oi.order_id = o.ID
				WHERE oi.order_item_type = 'line_item'
					AND o.post_status IN ('wc-completed', 'wc-processing')
		";

		$sales_params = array();

		// Apply date filter
		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$sales_params[] = $date_range['start'];
			$sales_params[] = $date_range['end'];
		}

		$query .= " GROUP BY oim_product.meta_value";

		// Close sales subquery
		$query .= " ) sales ON p.ID = sales.product_id";

		// Main query conditions - focus on products with stock but low sales
		$query .= "
			WHERE p.post_type IN ('product', 'product_variation')
				AND p.post_status = 'publish'
				AND pm_stock.meta_value > 0
				AND pm_stock_status.meta_value = 'instock'
			ORDER BY
				CASE
					WHEN sales.quantity_sold IS NULL THEN 0
					ELSE sales.quantity_sold / NULLIF(DATEDIFF(NOW(), p.post_date), 0)
				END ASC,
				days_since_last_sale DESC,
				inventory_value DESC
			LIMIT %d
		";

		// Add limit to parameters
		$sales_params[] = $limit;

		// Execute query
		if ( ! empty( $sales_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $sales_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $this->wpdb->prepare( $query, $limit ), ARRAY_A );
		}

		// Calculate additional metrics
		foreach ( $results as &$product ) {
			// Calculate turnover rate
			$product['turnover_rate'] = $product['days_in_catalog'] > 0
				? round( $product['quantity_sold'] / $product['days_in_catalog'] * 365, 2 )
				: 0;

			// Calculate days of stock
			$product['days_of_stock'] = $product['turnover_rate'] > 0
				? round( $product['stock_quantity'] / ( $product['turnover_rate'] / 365 ), 0 )
				: 9999;

			// Add recommendation
			if ( $product['days_since_last_sale'] > 90 ) {
				$product['recommendation'] = 'Consider discount or removal';
			} elseif ( $product['days_of_stock'] > 180 ) {
				$product['recommendation'] = 'Reduce stock levels';
			} elseif ( $product['turnover_rate'] < 1 ) {
				$product['recommendation'] = 'Improve marketing';
			} else {
				$product['recommendation'] = 'Monitor performance';
			}

			// Format values
			$product['inventory_value'] = floatval( $product['inventory_value'] );
			$product['total_revenue'] = floatval( $product['total_revenue'] );
			$product['regular_price'] = floatval( $product['regular_price'] );
		}

		return $results;
	}

	/**
	 * Get product performance details
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range filter
	 * @return array
	 */
	public function get_product_performance( $product_id, $date_range = array() ) {
		$performance = array(
			'product_info' => $this->get_product_info( $product_id ),
			'sales_metrics' => $this->get_product_sales_metrics( $product_id, $date_range ),
			'customer_metrics' => $this->get_product_customer_metrics( $product_id, $date_range ),
			'inventory_metrics' => $this->get_product_inventory_metrics( $product_id ),
			'trend_analysis' => $this->get_product_trend_analysis( $product_id, $date_range ),
			'related_products' => $this->get_frequently_bought_together( $product_id, $date_range ),
			'review_summary' => $this->get_product_review_summary( $product_id )
		);

		// Calculate performance score
		$performance['performance_score'] = $this->calculate_performance_score( $performance );

		return $performance;
	}

	/**
	 * Get product trends
	 *
	 * @param array $date_range Date range filter
	 * @return array
	 */
	public function get_product_trends( $date_range = array() ) {
		$trends = array(
			'rising_stars' => array(),
			'declining_products' => array(),
			'steady_performers' => array(),
			'seasonal_products' => array()
		);

		// Get current period data
		$current_period = $this->get_period_product_sales( $date_range );

		// Calculate previous period
		$days_diff = 30; // Default to 30 days
		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$days_diff = ( strtotime( $date_range['end'] ) - strtotime( $date_range['start'] ) ) / 86400;
		}

		$previous_range = array(
			'start' => date( 'Y-m-d', strtotime( $date_range['start'] . " -{$days_diff} days" ) ),
			'end' => date( 'Y-m-d', strtotime( $date_range['end'] . " -{$days_diff} days" ) )
		);

		$previous_period = $this->get_period_product_sales( $previous_range );

		// Analyze trends
		foreach ( $current_period as $product_id => $current_sales ) {
			$previous_sales = isset( $previous_period[$product_id] ) ? $previous_period[$product_id] : 0;

			$growth_rate = 0;
			if ( $previous_sales > 0 ) {
				$growth_rate = ( ( $current_sales['revenue'] - $previous_sales['revenue'] ) / $previous_sales['revenue'] ) * 100;
			} elseif ( $current_sales['revenue'] > 0 ) {
				$growth_rate = 100; // New product with sales
			}

			$product_data = array(
				'product_id' => $product_id,
				'product_name' => $current_sales['name'],
				'current_revenue' => $current_sales['revenue'],
				'previous_revenue' => $previous_sales['revenue'] ?? 0,
				'growth_rate' => round( $growth_rate, 2 ),
				'current_quantity' => $current_sales['quantity'],
				'previous_quantity' => $previous_sales['quantity'] ?? 0
			);

			// Categorize based on growth rate
			if ( $growth_rate > 50 ) {
				$trends['rising_stars'][] = $product_data;
			} elseif ( $growth_rate < -20 ) {
				$trends['declining_products'][] = $product_data;
			} elseif ( abs( $growth_rate ) <= 10 ) {
				$trends['steady_performers'][] = $product_data;
			}

			// Check for seasonal patterns
			if ( $this->is_seasonal_product( $product_id ) ) {
				$trends['seasonal_products'][] = $product_data;
			}
		}

		// Sort each category
		usort( $trends['rising_stars'], function( $a, $b ) {
			return $b['growth_rate'] <=> $a['growth_rate'];
		} );

		usort( $trends['declining_products'], function( $a, $b ) {
			return $a['growth_rate'] <=> $b['growth_rate'];
		} );

		// Limit results
		$trends['rising_stars'] = array_slice( $trends['rising_stars'], 0, 10 );
		$trends['declining_products'] = array_slice( $trends['declining_products'], 0, 10 );
		$trends['steady_performers'] = array_slice( $trends['steady_performers'], 0, 10 );
		$trends['seasonal_products'] = array_slice( $trends['seasonal_products'], 0, 10 );

		return $trends;
	}

	/**
	 * Compare multiple products
	 *
	 * @param array $product_ids Array of product IDs
	 * @param array $date_range Date range filter
	 * @return array
	 */
	public function get_products_comparison( $product_ids, $date_range = array() ) {
		if ( empty( $product_ids ) || ! is_array( $product_ids ) ) {
			return array( 'error' => 'Please provide valid product IDs for comparison' );
		}

		$comparison_data = array();

		foreach ( $product_ids as $product_id ) {
			$product_data = array(
				'product_id' => $product_id,
				'product_info' => $this->get_product_info( $product_id ),
				'sales_metrics' => $this->get_product_sales_metrics( $product_id, $date_range ),
				'trend' => $this->get_product_trend( $product_id, $date_range ),
				'daily_sales' => $this->get_product_daily_sales( $product_id, $date_range )
			);

			$comparison_data[] = $product_data;
		}

		// Calculate relative performance
		$max_revenue = max( array_column( array_column( $comparison_data, 'sales_metrics' ), 'total_revenue' ) );
		$max_quantity = max( array_column( array_column( $comparison_data, 'sales_metrics' ), 'quantity_sold' ) );

		foreach ( $comparison_data as &$product ) {
			$product['relative_revenue'] = $max_revenue > 0
				? round( ( $product['sales_metrics']['total_revenue'] / $max_revenue ) * 100, 2 )
				: 0;
			$product['relative_quantity'] = $max_quantity > 0
				? round( ( $product['sales_metrics']['quantity_sold'] / $max_quantity ) * 100, 2 )
				: 0;
		}

		return array(
			'products' => $comparison_data,
			'summary' => $this->get_comparison_summary( $comparison_data ),
			'chart_data' => $this->prepare_comparison_chart_data( $comparison_data )
		);
	}

	/**
	 * Helper: Get product info
	 *
	 * @param int $product_id Product ID
	 * @return array
	 */
	private function get_product_info( $product_id ) {
		$query = "
			SELECT
				p.ID as product_id,
				p.post_title as product_name,
				p.post_name as product_slug,
				p.post_date as created_date,
				p.post_modified as last_modified,
				pm_sku.meta_value as sku,
				pm_price.meta_value as regular_price,
				pm_sale_price.meta_value as sale_price,
				pm_stock.meta_value as stock_quantity,
				pm_stock_status.meta_value as stock_status,
				pm_weight.meta_value as weight,
				pm_length.meta_value as length,
				pm_width.meta_value as width,
				pm_height.meta_value as height
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_sku
				ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
			LEFT JOIN {$this->wpdb->postmeta} pm_price
				ON p.ID = pm_price.post_id AND pm_price.meta_key = '_regular_price'
			LEFT JOIN {$this->wpdb->postmeta} pm_sale_price
				ON p.ID = pm_sale_price.post_id AND pm_sale_price.meta_key = '_sale_price'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock
				ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
			LEFT JOIN {$this->wpdb->postmeta} pm_stock_status
				ON p.ID = pm_stock_status.post_id AND pm_stock_status.meta_key = '_stock_status'
			LEFT JOIN {$this->wpdb->postmeta} pm_weight
				ON p.ID = pm_weight.post_id AND pm_weight.meta_key = '_weight'
			LEFT JOIN {$this->wpdb->postmeta} pm_length
				ON p.ID = pm_length.post_id AND pm_length.meta_key = '_length'
			LEFT JOIN {$this->wpdb->postmeta} pm_width
				ON p.ID = pm_width.post_id AND pm_width.meta_key = '_width'
			LEFT JOIN {$this->wpdb->postmeta} pm_height
				ON p.ID = pm_height.post_id AND pm_height.meta_key = '_height'
			WHERE p.ID = %d
		";

		$result = $this->wpdb->get_row( $this->wpdb->prepare( $query, $product_id ), ARRAY_A );

		// Get categories
		$categories = $this->wpdb->get_results( $this->wpdb->prepare( "
			SELECT t.name
			FROM {$this->wpdb->terms} t
			INNER JOIN {$this->wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
			INNER JOIN {$this->wpdb->term_relationships} tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
			WHERE tr.object_id = %d
			AND tt.taxonomy = 'product_cat'
		", $product_id ), ARRAY_A );

		$result['categories'] = array_column( $categories, 'name' );

		return $result;
	}

	/**
	 * Helper: Get product sales metrics
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_product_sales_metrics( $product_id, $date_range ) {
		$query = "
			SELECT
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_qty.meta_value) as quantity_sold,
				SUM(oim_total.meta_value) as total_revenue,
				AVG(oim_total.meta_value / NULLIF(oim_qty.meta_value, 0)) as avg_price,
				MIN(o.post_date) as first_sale_date,
				MAX(o.post_date) as last_sale_date,
				COUNT(DISTINCT o.post_author) as unique_customers
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			INNER JOIN {$this->wpdb->posts} o
				ON oi.order_id = o.ID
			WHERE oi.order_item_type = 'line_item'
				AND o.post_status IN ('wc-completed', 'wc-processing')
				AND oim_product.meta_value = %d
		";

		$query_params = array( $product_id );

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		$result = $this->wpdb->get_row( $prepared_query, ARRAY_A );

		// Format values
		$result['total_revenue'] = floatval( $result['total_revenue'] );
		$result['avg_price'] = floatval( $result['avg_price'] );
		$result['quantity_sold'] = intval( $result['quantity_sold'] );

		return $result;
	}

	/**
	 * Helper: Get product customer metrics
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_product_customer_metrics( $product_id, $date_range ) {
		// Get repeat purchase rate
		$query = "
			SELECT
				COUNT(DISTINCT CASE WHEN purchase_count > 1 THEN customer_id END) as repeat_customers,
				COUNT(DISTINCT customer_id) as total_customers
			FROM (
				SELECT
					o.post_author as customer_id,
					COUNT(DISTINCT o.ID) as purchase_count
				FROM {$this->wpdb->prefix}woocommerce_order_items oi
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
					ON oi.order_item_id = oim_product.order_item_id
					AND oim_product.meta_key = '_product_id'
				INNER JOIN {$this->wpdb->posts} o
					ON oi.order_id = o.ID
				WHERE oi.order_item_type = 'line_item'
					AND o.post_status IN ('wc-completed', 'wc-processing')
					AND oim_product.meta_value = %d
			";

		$query_params = array( $product_id );

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY o.post_author ) customer_purchases";

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		$result = $this->wpdb->get_row( $prepared_query, ARRAY_A );

		$metrics = array(
			'repeat_customers' => intval( $result['repeat_customers'] ),
			'total_customers' => intval( $result['total_customers'] ),
			'repeat_rate' => $result['total_customers'] > 0
				? round( ( $result['repeat_customers'] / $result['total_customers'] ) * 100, 2 )
				: 0
		);

		return $metrics;
	}

	/**
	 * Helper: Get product inventory metrics
	 *
	 * @param int $product_id Product ID
	 * @return array
	 */
	private function get_product_inventory_metrics( $product_id ) {
		// Get current stock and recent sales velocity
		$query = "
			SELECT
				pm_stock.meta_value as current_stock,
				pm_low_stock.meta_value as low_stock_threshold,
				COALESCE(recent_sales.avg_daily_sales, 0) as avg_daily_sales
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_stock
				ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
			LEFT JOIN {$this->wpdb->postmeta} pm_low_stock
				ON p.ID = pm_low_stock.post_id AND pm_low_stock.meta_key = '_low_stock_amount'
			LEFT JOIN (
				SELECT
					oim_product.meta_value as product_id,
					SUM(oim_qty.meta_value) / 30 as avg_daily_sales
				FROM {$this->wpdb->prefix}woocommerce_order_items oi
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
					ON oi.order_item_id = oim_product.order_item_id
					AND oim_product.meta_key = '_product_id'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
					ON oi.order_item_id = oim_qty.order_item_id
					AND oim_qty.meta_key = '_qty'
				INNER JOIN {$this->wpdb->posts} o
					ON oi.order_id = o.ID
				WHERE oi.order_item_type = 'line_item'
					AND o.post_status IN ('wc-completed', 'wc-processing')
					AND DATE(o.post_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
					AND oim_product.meta_value = %d
				GROUP BY oim_product.meta_value
			) recent_sales ON p.ID = recent_sales.product_id
			WHERE p.ID = %d
		";

		$result = $this->wpdb->get_row( $this->wpdb->prepare( $query, $product_id, $product_id ), ARRAY_A );

		$metrics = array(
			'current_stock' => intval( $result['current_stock'] ),
			'low_stock_threshold' => intval( $result['low_stock_threshold'] ),
			'avg_daily_sales' => floatval( $result['avg_daily_sales'] ),
			'days_of_stock' => $result['avg_daily_sales'] > 0
				? round( $result['current_stock'] / $result['avg_daily_sales'], 0 )
				: 9999,
			'stock_status' => $this->get_stock_status( $result['current_stock'], $result['low_stock_threshold'] )
		);

		return $metrics;
	}

	/**
	 * Helper: Get product trend analysis
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_product_trend_analysis( $product_id, $date_range ) {
		// Get weekly sales for trend analysis
		$query = "
			SELECT
				YEARWEEK(o.post_date) as week,
				SUM(oim_qty.meta_value) as quantity,
				SUM(oim_total.meta_value) as revenue
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			INNER JOIN {$this->wpdb->posts} o
				ON oi.order_id = o.ID
			WHERE oi.order_item_type = 'line_item'
				AND o.post_status IN ('wc-completed', 'wc-processing')
				AND oim_product.meta_value = %d
		";

		$query_params = array( $product_id );

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY week ORDER BY week";

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		$weekly_data = $this->wpdb->get_results( $prepared_query, ARRAY_A );

		// Calculate trend metrics
		$trend = array(
			'weekly_data' => $weekly_data,
			'trend_direction' => $this->calculate_trend_direction( $weekly_data ),
			'volatility' => $this->calculate_volatility( $weekly_data ),
			'forecast' => $this->simple_forecast( $weekly_data )
		);

		return $trend;
	}

	/**
	 * Helper: Get frequently bought together products
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_frequently_bought_together( $product_id, $date_range ) {
		$query = "
			SELECT
				related.product_id,
				related.product_name,
				COUNT(*) as frequency,
				SUM(related.quantity) as total_quantity
			FROM (
				SELECT
					oim2.meta_value as product_id,
					oi2.order_item_name as product_name,
					oim2_qty.meta_value as quantity
				FROM {$this->wpdb->prefix}woocommerce_order_items oi1
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim1
					ON oi1.order_item_id = oim1.order_item_id
					AND oim1.meta_key = '_product_id'
					AND oim1.meta_value = %d
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_items oi2
					ON oi1.order_id = oi2.order_id
					AND oi1.order_item_id != oi2.order_item_id
				INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim2
					ON oi2.order_item_id = oim2.order_item_id
					AND oim2.meta_key = '_product_id'
				LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim2_qty
					ON oi2.order_item_id = oim2_qty.order_item_id
					AND oim2_qty.meta_key = '_qty'
				INNER JOIN {$this->wpdb->posts} o
					ON oi1.order_id = o.ID
				WHERE oi1.order_item_type = 'line_item'
					AND oi2.order_item_type = 'line_item'
					AND o.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array( $product_id );

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " ) related
			GROUP BY related.product_id, related.product_name
			ORDER BY frequency DESC
			LIMIT 5
		";

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		return $this->wpdb->get_results( $prepared_query, ARRAY_A );
	}

	/**
	 * Helper: Get product review summary
	 *
	 * @param int $product_id Product ID
	 * @return array
	 */
	private function get_product_review_summary( $product_id ) {
		$query = "
			SELECT
				COUNT(c.comment_ID) as review_count,
				AVG(cm.meta_value) as avg_rating,
				SUM(CASE WHEN cm.meta_value = 5 THEN 1 ELSE 0 END) as five_star,
				SUM(CASE WHEN cm.meta_value = 4 THEN 1 ELSE 0 END) as four_star,
				SUM(CASE WHEN cm.meta_value = 3 THEN 1 ELSE 0 END) as three_star,
				SUM(CASE WHEN cm.meta_value = 2 THEN 1 ELSE 0 END) as two_star,
				SUM(CASE WHEN cm.meta_value = 1 THEN 1 ELSE 0 END) as one_star
			FROM {$this->wpdb->comments} c
			LEFT JOIN {$this->wpdb->commentmeta} cm
				ON c.comment_ID = cm.comment_id
				AND cm.meta_key = 'rating'
			WHERE c.comment_post_ID = %d
				AND c.comment_type = 'review'
				AND c.comment_approved = '1'
		";

		$result = $this->wpdb->get_row( $this->wpdb->prepare( $query, $product_id ), ARRAY_A );

		$result['avg_rating'] = round( floatval( $result['avg_rating'] ), 2 );
		$result['rating_distribution'] = array(
			5 => intval( $result['five_star'] ),
			4 => intval( $result['four_star'] ),
			3 => intval( $result['three_star'] ),
			2 => intval( $result['two_star'] ),
			1 => intval( $result['one_star'] )
		);

		return $result;
	}

	/**
	 * Helper: Get product trend
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return string
	 */
	private function get_product_trend( $product_id, $date_range ) {
		// Implementation would analyze sales over time
		// Simplified version
		return 'stable'; // Options: rising, falling, stable
	}

	/**
	 * Helper: Get product daily sales
	 *
	 * @param int $product_id Product ID
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_product_daily_sales( $product_id, $date_range ) {
		$query = "
			SELECT
				DATE(o.post_date) as sale_date,
				SUM(oim_qty.meta_value) as quantity,
				SUM(oim_total.meta_value) as revenue
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			INNER JOIN {$this->wpdb->posts} o
				ON oi.order_id = o.ID
			WHERE oi.order_item_type = 'line_item'
				AND o.post_status IN ('wc-completed', 'wc-processing')
				AND oim_product.meta_value = %d
		";

		$query_params = array( $product_id );

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY sale_date ORDER BY sale_date";

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		return $this->wpdb->get_results( $prepared_query, ARRAY_A );
	}

	/**
	 * Helper: Get period product sales
	 *
	 * @param array $date_range Date range
	 * @return array
	 */
	private function get_period_product_sales( $date_range ) {
		$query = "
			SELECT
				oim_product.meta_value as product_id,
				oi.order_item_name as name,
				SUM(oim_qty.meta_value) as quantity,
				SUM(oim_total.meta_value) as revenue
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			INNER JOIN {$this->wpdb->posts} o
				ON oi.order_id = o.ID
			WHERE oi.order_item_type = 'line_item'
				AND o.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(o.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY oim_product.meta_value";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Convert to indexed array
		$indexed = array();
		foreach ( $results as $row ) {
			$indexed[$row['product_id']] = array(
				'name' => $row['name'],
				'quantity' => intval( $row['quantity'] ),
				'revenue' => floatval( $row['revenue'] )
			);
		}

		return $indexed;
	}

	/**
	 * Helper: Check if product is seasonal
	 *
	 * @param int $product_id Product ID
	 * @return bool
	 */
	private function is_seasonal_product( $product_id ) {
		// Simplified implementation - would analyze sales patterns across months/years
		return false;
	}

	/**
	 * Helper: Calculate performance score
	 *
	 * @param array $performance Performance data
	 * @return int
	 */
	private function calculate_performance_score( $performance ) {
		$score = 50; // Base score

		// Sales metrics contribution (up to 30 points)
		if ( $performance['sales_metrics']['quantity_sold'] > 100 ) {
			$score += 15;
		} elseif ( $performance['sales_metrics']['quantity_sold'] > 50 ) {
			$score += 10;
		} elseif ( $performance['sales_metrics']['quantity_sold'] > 10 ) {
			$score += 5;
		}

		if ( $performance['sales_metrics']['total_revenue'] > 10000 ) {
			$score += 15;
		} elseif ( $performance['sales_metrics']['total_revenue'] > 5000 ) {
			$score += 10;
		} elseif ( $performance['sales_metrics']['total_revenue'] > 1000 ) {
			$score += 5;
		}

		// Customer metrics contribution (up to 10 points)
		if ( $performance['customer_metrics']['repeat_rate'] > 30 ) {
			$score += 10;
		} elseif ( $performance['customer_metrics']['repeat_rate'] > 20 ) {
			$score += 7;
		} elseif ( $performance['customer_metrics']['repeat_rate'] > 10 ) {
			$score += 4;
		}

		// Review metrics contribution (up to 10 points)
		if ( $performance['review_summary']['avg_rating'] >= 4.5 ) {
			$score += 10;
		} elseif ( $performance['review_summary']['avg_rating'] >= 4.0 ) {
			$score += 7;
		} elseif ( $performance['review_summary']['avg_rating'] >= 3.5 ) {
			$score += 4;
		}

		return min( 100, $score ); // Cap at 100
	}

	/**
	 * Helper: Get comparison summary
	 *
	 * @param array $comparison_data Comparison data
	 * @return array
	 */
	private function get_comparison_summary( $comparison_data ) {
		$summary = array(
			'best_seller' => '',
			'highest_revenue' => '',
			'best_margin' => '',
			'most_reviews' => ''
		);

		// Find best performers
		$max_quantity = 0;
		$max_revenue = 0;

		foreach ( $comparison_data as $product ) {
			if ( $product['sales_metrics']['quantity_sold'] > $max_quantity ) {
				$max_quantity = $product['sales_metrics']['quantity_sold'];
				$summary['best_seller'] = $product['product_info']['product_name'];
			}

			if ( $product['sales_metrics']['total_revenue'] > $max_revenue ) {
				$max_revenue = $product['sales_metrics']['total_revenue'];
				$summary['highest_revenue'] = $product['product_info']['product_name'];
			}
		}

		return $summary;
	}

	/**
	 * Helper: Prepare comparison chart data
	 *
	 * @param array $comparison_data Comparison data
	 * @return array
	 */
	private function prepare_comparison_chart_data( $comparison_data ) {
		$chart_data = array(
			'labels' => array(),
			'datasets' => array(
				array(
					'label' => 'Revenue',
					'data' => array()
				),
				array(
					'label' => 'Quantity Sold',
					'data' => array()
				)
			)
		);

		foreach ( $comparison_data as $product ) {
			$chart_data['labels'][] = $product['product_info']['product_name'];
			$chart_data['datasets'][0]['data'][] = $product['sales_metrics']['total_revenue'];
			$chart_data['datasets'][1]['data'][] = $product['sales_metrics']['quantity_sold'];
		}

		return $chart_data;
	}

	/**
	 * Helper: Calculate trend direction
	 *
	 * @param array $data Weekly data
	 * @return string
	 */
	private function calculate_trend_direction( $data ) {
		if ( count( $data ) < 2 ) {
			return 'insufficient_data';
		}

		$first_half = array_slice( $data, 0, floor( count( $data ) / 2 ) );
		$second_half = array_slice( $data, floor( count( $data ) / 2 ) );

		$first_avg = array_sum( array_column( $first_half, 'revenue' ) ) / count( $first_half );
		$second_avg = array_sum( array_column( $second_half, 'revenue' ) ) / count( $second_half );

		if ( $second_avg > $first_avg * 1.1 ) {
			return 'rising';
		} elseif ( $second_avg < $first_avg * 0.9 ) {
			return 'falling';
		} else {
			return 'stable';
		}
	}

	/**
	 * Helper: Calculate volatility
	 *
	 * @param array $data Weekly data
	 * @return float
	 */
	private function calculate_volatility( $data ) {
		if ( count( $data ) < 2 ) {
			return 0;
		}

		$revenues = array_column( $data, 'revenue' );
		$mean = array_sum( $revenues ) / count( $revenues );

		$variance = 0;
		foreach ( $revenues as $revenue ) {
			$variance += pow( $revenue - $mean, 2 );
		}
		$variance = $variance / count( $revenues );

		$std_dev = sqrt( $variance );
		$volatility = ( $std_dev / $mean ) * 100;

		return round( $volatility, 2 );
	}

	/**
	 * Helper: Simple forecast
	 *
	 * @param array $data Weekly data
	 * @return array
	 */
	private function simple_forecast( $data ) {
		if ( count( $data ) < 3 ) {
			return array( 'next_week' => 0, 'confidence' => 'low' );
		}

		// Simple moving average of last 3 weeks
		$recent = array_slice( $data, -3 );
		$forecast = array_sum( array_column( $recent, 'revenue' ) ) / 3;

		return array(
			'next_week' => round( $forecast, 2 ),
			'confidence' => count( $data ) > 10 ? 'high' : 'medium'
		);
	}

	/**
	 * Helper: Get stock status
	 *
	 * @param int $current_stock Current stock level
	 * @param int $threshold Low stock threshold
	 * @return string
	 */
	private function get_stock_status( $current_stock, $threshold ) {
		if ( $current_stock <= 0 ) {
			return 'out_of_stock';
		} elseif ( $current_stock <= $threshold ) {
			return 'low_stock';
		} else {
			return 'in_stock';
		}
	}
}