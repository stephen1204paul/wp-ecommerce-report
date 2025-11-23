<?php
/**
 * WooCommerce Advanced Reporting - Sales Reports
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sales Reports Class
 *
 * Handles all sales-related reporting functionality
 */
class WCAR_Sales_Reports {

	/**
	 * Database table prefix
	 *
	 * @var string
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
	 * Get sales by date with interval grouping
	 *
	 * @param string $start Start date (Y-m-d)
	 * @param string $end End date (Y-m-d)
	 * @param string $interval Grouping interval (daily, weekly, monthly, yearly)
	 * @param array $filters Additional filters
	 * @param string $sort_by Sort field
	 * @param string $sort_order Sort direction
	 * @param int $page Page number
	 * @param int $per_page Items per page
	 * @param array $compare_period Comparison period dates
	 * @return array
	 */
	public function get_sales_by_date( $start, $end, $interval = 'daily', $filters = array(), $sort_by = 'date', $sort_order = 'DESC', $page = 1, $per_page = 30, $compare_period = array() ) {
		$results = array(
			'data' => array(),
			'summary' => array(),
			'comparison' => array(),
			'pagination' => array()
		);

		// Date format based on interval
		$date_format = $this->get_date_format_by_interval( $interval );

		// Build the main query
		$query = "
			SELECT
				DATE_FORMAT(p.post_date, %s) as period,
				COUNT(DISTINCT p.ID) as order_count,
				SUM(pm_total.meta_value) as total_sales,
				SUM(pm_items.meta_value) as items_sold,
				AVG(pm_total.meta_value) as avg_order_value
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_total ON p.ID = pm_total.post_id AND pm_total.meta_key = '_order_total'
			LEFT JOIN {$this->wpdb->postmeta} pm_items ON p.ID = pm_items.post_id AND pm_items.meta_key = '_order_item_count'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
				AND DATE(p.post_date) BETWEEN %s AND %s
		";

		$query_params = array( $date_format, $start, $end );

		// Apply additional filters
		if ( ! empty( $filters['status'] ) ) {
			$query .= " AND p.post_status = %s";
			$query_params[] = 'wc-' . $filters['status'];
		}

		if ( ! empty( $filters['payment_method'] ) ) {
			$query .= " AND EXISTS (
				SELECT 1 FROM {$this->wpdb->postmeta} pm_payment
				WHERE pm_payment.post_id = p.ID
				AND pm_payment.meta_key = '_payment_method'
				AND pm_payment.meta_value = %s
			)";
			$query_params[] = $filters['payment_method'];
		}

		$query .= " GROUP BY period";

		// Apply sorting
		$allowed_sort_fields = array( 'period', 'order_count', 'total_sales', 'items_sold', 'avg_order_value' );
		if ( in_array( $sort_by, $allowed_sort_fields ) ) {
			$query .= " ORDER BY {$sort_by} {$sort_order}";
		}

		// Apply pagination
		$offset = ( $page - 1 ) * $per_page;
		$query .= " LIMIT %d OFFSET %d";
		$query_params[] = $per_page;
		$query_params[] = $offset;

		// Execute query
		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		$results['data'] = $this->wpdb->get_results( $prepared_query, ARRAY_A );

		// Get summary data
		$results['summary'] = $this->get_period_summary( $start, $end, $filters );

		// Get comparison data if requested
		if ( ! empty( $compare_period ) ) {
			$results['comparison'] = $this->get_period_summary(
				$compare_period['start'],
				$compare_period['end'],
				$filters
			);
			$results['comparison']['percentage_change'] = $this->calculate_percentage_change(
				$results['summary'],
				$results['comparison']
			);
		}

		// Add pagination info
		$total_query = "
			SELECT COUNT(DISTINCT DATE_FORMAT(p.post_date, %s)) as total
			FROM {$this->wpdb->posts} p
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
				AND DATE(p.post_date) BETWEEN %s AND %s
		";

		$total_count = $this->wpdb->get_var(
			$this->wpdb->prepare( $total_query, $date_format, $start, $end )
		);

		$results['pagination'] = array(
			'total' => intval( $total_count ),
			'page' => $page,
			'per_page' => $per_page,
			'total_pages' => ceil( $total_count / $per_page )
		);

		return $results;
	}

	/**
	 * Get sales by product with advanced filtering
	 *
	 * @param array $filters Filters array
	 * @param int $limit Result limit
	 * @param string $sort_by Sort field
	 * @param string $sort_order Sort direction
	 * @param int $page Page number
	 * @param array $compare_period Comparison period
	 * @return array
	 */
	public function get_sales_by_product( $filters = array(), $limit = 50, $sort_by = 'total_sales', $sort_order = 'DESC', $page = 1, $compare_period = array() ) {
		$results = array(
			'data' => array(),
			'summary' => array(),
			'comparison' => array(),
			'pagination' => array()
		);

		$query = "
			SELECT
				oi.order_item_name as product_name,
				oim_product.meta_value as product_id,
				oim_variation.meta_value as variation_id,
				p_product.post_title as product_title,
				pm_sku.meta_value as sku,
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_qty.meta_value) as quantity_sold,
				SUM(oim_total.meta_value) as total_sales,
				AVG(oim_total.meta_value / oim_qty.meta_value) as avg_price
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_variation
				ON oi.order_item_id = oim_variation.order_item_id
				AND oim_variation.meta_key = '_variation_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			LEFT JOIN {$this->wpdb->posts} p_product
				ON oim_product.meta_value = p_product.ID
			LEFT JOIN {$this->wpdb->postmeta} pm_sku
				ON p_product.ID = pm_sku.post_id
				AND pm_sku.meta_key = '_sku'
			INNER JOIN {$this->wpdb->posts} p_order
				ON oi.order_id = p_order.ID
			WHERE oi.order_item_type = 'line_item'
				AND p_order.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		// Apply filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p_order.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		if ( ! empty( $filters['category_id'] ) ) {
			$query .= " AND EXISTS (
				SELECT 1 FROM {$this->wpdb->term_relationships} tr
				INNER JOIN {$this->wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				WHERE tr.object_id = oim_product.meta_value
				AND tt.taxonomy = 'product_cat'
				AND tt.term_id = %d
			)";
			$query_params[] = $filters['category_id'];
		}

		if ( ! empty( $filters['product_ids'] ) ) {
			$placeholders = array_fill( 0, count( $filters['product_ids'] ), '%d' );
			$query .= " AND oim_product.meta_value IN (" . implode( ',', $placeholders ) . ")";
			$query_params = array_merge( $query_params, $filters['product_ids'] );
		}

		if ( ! empty( $filters['sku'] ) ) {
			$query .= " AND pm_sku.meta_value LIKE %s";
			$query_params[] = '%' . $filters['sku'] . '%';
		}

		$query .= " GROUP BY oim_product.meta_value, oim_variation.meta_value";

		// Apply sorting
		$allowed_sort_fields = array( 'product_name', 'quantity_sold', 'total_sales', 'avg_price', 'order_count' );
		if ( in_array( $sort_by, $allowed_sort_fields ) ) {
			$query .= " ORDER BY {$sort_by} {$sort_order}";
		}

		// Apply pagination
		$offset = ( $page - 1 ) * $limit;
		$query .= " LIMIT %d OFFSET %d";
		$query_params[] = $limit;
		$query_params[] = $offset;

		// Execute query
		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results['data'] = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results['data'] = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Calculate percentage of total for each product
		$total_sales = array_sum( array_column( $results['data'], 'total_sales' ) );
		foreach ( $results['data'] as &$product ) {
			$product['percentage_of_total'] = $total_sales > 0
				? round( ( $product['total_sales'] / $total_sales ) * 100, 2 )
				: 0;
		}

		// Get comparison data if requested
		if ( ! empty( $compare_period ) ) {
			$compare_filters = $filters;
			$compare_filters['date_from'] = $compare_period['start'];
			$compare_filters['date_to'] = $compare_period['end'];
			$results['comparison'] = $this->get_sales_by_product( $compare_filters, $limit );
		}

		// Add pagination info
		$results['pagination'] = array(
			'page' => $page,
			'per_page' => $limit,
			'total_pages' => ceil( count( $results['data'] ) / $limit )
		);

		return $results;
	}

	/**
	 * Get sales by category with drill-down support
	 *
	 * @param array $filters Filters
	 * @param int $parent_id Parent category ID for drill-down
	 * @param string $sort_by Sort field
	 * @param string $sort_order Sort direction
	 * @return array
	 */
	public function get_sales_by_category( $filters = array(), $parent_id = 0, $sort_by = 'total_sales', $sort_order = 'DESC' ) {
		$query = "
			SELECT
				t.term_id,
				t.name as category_name,
				t.slug as category_slug,
				tt.parent as parent_id,
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_qty.meta_value) as quantity_sold,
				SUM(oim_total.meta_value) as total_sales,
				COUNT(DISTINCT oim_product.meta_value) as product_count
			FROM {$this->wpdb->terms} t
			INNER JOIN {$this->wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
			INNER JOIN {$this->wpdb->term_relationships} tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_items oi ON tr.object_id = oi.order_item_id
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oi.order_item_id = oim_product.order_item_id
				AND oim_product.meta_key = '_product_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			INNER JOIN {$this->wpdb->posts} p_order ON oi.order_id = p_order.ID
			WHERE tt.taxonomy = 'product_cat'
				AND p_order.post_status IN ('wc-completed', 'wc-processing')
				AND tt.parent = %d
		";

		$query_params = array( $parent_id );

		// Apply date filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p_order.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		$query .= " GROUP BY t.term_id";

		// Apply sorting
		$allowed_sort_fields = array( 'category_name', 'quantity_sold', 'total_sales', 'order_count', 'product_count' );
		if ( in_array( $sort_by, $allowed_sort_fields ) ) {
			$query .= " ORDER BY {$sort_by} {$sort_order}";
		}

		$prepared_query = $this->wpdb->prepare( $query, $query_params );
		$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );

		// Add drill-down capability flag
		foreach ( $results as &$category ) {
			$category['has_subcategories'] = $this->has_subcategories( $category['term_id'] );
			$category['drill_down_url'] = add_query_arg( array(
				'parent_category' => $category['term_id']
			) );
		}

		return $results;
	}

	/**
	 * Get sales by variant SKU
	 *
	 * @param array $filters Filters
	 * @return array
	 */
	public function get_sales_by_variant_sku( $filters = array() ) {
		$query = "
			SELECT
				oim_variation.meta_value as variation_id,
				pm_sku.meta_value as sku,
				pm_parent_sku.meta_value as parent_sku,
				p_variation.post_title as variant_name,
				p_parent.post_title as product_name,
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_qty.meta_value) as quantity_sold,
				SUM(oim_total.meta_value) as total_sales
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_variation
				ON oi.order_item_id = oim_variation.order_item_id
				AND oim_variation.meta_key = '_variation_id'
				AND oim_variation.meta_value > 0
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			LEFT JOIN {$this->wpdb->posts} p_variation
				ON oim_variation.meta_value = p_variation.ID
			LEFT JOIN {$this->wpdb->posts} p_parent
				ON p_variation.post_parent = p_parent.ID
			LEFT JOIN {$this->wpdb->postmeta} pm_sku
				ON p_variation.ID = pm_sku.post_id
				AND pm_sku.meta_key = '_sku'
			LEFT JOIN {$this->wpdb->postmeta} pm_parent_sku
				ON p_parent.ID = pm_parent_sku.post_id
				AND pm_parent_sku.meta_key = '_sku'
			INNER JOIN {$this->wpdb->posts} p_order
				ON oi.order_id = p_order.ID
			WHERE oi.order_item_type = 'line_item'
				AND p_order.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		// Apply filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p_order.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		if ( ! empty( $filters['sku'] ) ) {
			$query .= " AND (pm_sku.meta_value LIKE %s OR pm_parent_sku.meta_value LIKE %s)";
			$query_params[] = '%' . $filters['sku'] . '%';
			$query_params[] = '%' . $filters['sku'] . '%';
		}

		$query .= " GROUP BY oim_variation.meta_value ORDER BY total_sales DESC";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			return $this->wpdb->get_results( $prepared_query, ARRAY_A );
		}

		return $this->wpdb->get_results( $query, ARRAY_A );
	}

	/**
	 * Get sales by vendor (multi-vendor support)
	 *
	 * @param array $filters Filters
	 * @return array
	 */
	public function get_sales_by_vendor( $filters = array() ) {
		// Check if multi-vendor plugin is active
		$multi_vendor_active = $this->is_multi_vendor_active();

		if ( ! $multi_vendor_active ) {
			return array(
				'error' => 'Multi-vendor functionality is not available. Please install a compatible multi-vendor plugin.'
			);
		}

		$query = "
			SELECT
				u.ID as vendor_id,
				u.display_name as vendor_name,
				u.user_email as vendor_email,
				um_store.meta_value as store_name,
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_qty.meta_value) as quantity_sold,
				SUM(oim_total.meta_value) as total_sales,
				SUM(oim_commission.meta_value) as total_commission
			FROM {$this->wpdb->users} u
			INNER JOIN {$this->wpdb->posts} p_product ON p_product.post_author = u.ID
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_product
				ON oim_product.meta_value = p_product.ID
				AND oim_product.meta_key = '_product_id'
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_items oi
				ON oi.order_item_id = oim_product.order_item_id
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_qty
				ON oi.order_item_id = oim_qty.order_item_id
				AND oim_qty.meta_key = '_qty'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_total
				ON oi.order_item_id = oim_total.order_item_id
				AND oim_total.meta_key = '_line_total'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_commission
				ON oi.order_item_id = oim_commission.order_item_id
				AND oim_commission.meta_key = '_vendor_commission'
			LEFT JOIN {$this->wpdb->usermeta} um_store
				ON u.ID = um_store.user_id
				AND um_store.meta_key = 'store_name'
			INNER JOIN {$this->wpdb->posts} p_order
				ON oi.order_id = p_order.ID
			WHERE p_product.post_type = 'product'
				AND p_order.post_status IN ('wc-completed', 'wc-processing')
				AND u.ID IN (
					SELECT user_id FROM {$this->wpdb->usermeta}
					WHERE meta_key = '{$this->wpdb->prefix}capabilities'
					AND meta_value LIKE '%vendor%'
				)
		";

		$query_params = array();

		// Apply filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p_order.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		if ( ! empty( $filters['vendor_id'] ) ) {
			$query .= " AND u.ID = %d";
			$query_params[] = $filters['vendor_id'];
		}

		$query .= " GROUP BY u.ID ORDER BY total_sales DESC";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			return $this->wpdb->get_results( $prepared_query, ARRAY_A );
		}

		return $this->wpdb->get_results( $query, ARRAY_A );
	}

	/**
	 * Get sales by payment method
	 *
	 * @param array $filters Filters
	 * @return array
	 */
	public function get_sales_by_payment_method( $filters = array() ) {
		$query = "
			SELECT
				pm_method.meta_value as payment_method,
				pm_title.meta_value as payment_method_title,
				COUNT(DISTINCT p.ID) as order_count,
				SUM(pm_total.meta_value) as total_sales,
				AVG(pm_total.meta_value) as avg_order_value,
				SUM(pm_items.meta_value) as items_sold
			FROM {$this->wpdb->posts} p
			INNER JOIN {$this->wpdb->postmeta} pm_method
				ON p.ID = pm_method.post_id
				AND pm_method.meta_key = '_payment_method'
			LEFT JOIN {$this->wpdb->postmeta} pm_title
				ON p.ID = pm_title.post_id
				AND pm_title.meta_key = '_payment_method_title'
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			LEFT JOIN {$this->wpdb->postmeta} pm_items
				ON p.ID = pm_items.post_id
				AND pm_items.meta_key = '_order_item_count'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		// Apply date filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		$query .= " GROUP BY pm_method.meta_value ORDER BY total_sales DESC";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Calculate percentage of total
		$total = array_sum( array_column( $results, 'total_sales' ) );
		foreach ( $results as &$method ) {
			$method['percentage'] = $total > 0
				? round( ( $method['total_sales'] / $total ) * 100, 2 )
				: 0;
		}

		return $results;
	}

	/**
	 * Get sales by shipping method
	 *
	 * @param array $filters Filters
	 * @return array
	 */
	public function get_sales_by_shipping_method( $filters = array() ) {
		$query = "
			SELECT
				oim_method.meta_value as shipping_method,
				oi.order_item_name as shipping_method_title,
				COUNT(DISTINCT oi.order_id) as order_count,
				SUM(oim_cost.meta_value) as total_shipping_cost,
				AVG(oim_cost.meta_value) as avg_shipping_cost,
				SUM(pm_total.meta_value) as total_order_value
			FROM {$this->wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_method
				ON oi.order_item_id = oim_method.order_item_id
				AND oim_method.meta_key = 'method_id'
			LEFT JOIN {$this->wpdb->prefix}woocommerce_order_itemmeta oim_cost
				ON oi.order_item_id = oim_cost.order_item_id
				AND oim_cost.meta_key = 'cost'
			INNER JOIN {$this->wpdb->posts} p
				ON oi.order_id = p.ID
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			WHERE oi.order_item_type = 'shipping'
				AND p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		// Apply date filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		$query .= " GROUP BY oim_method.meta_value, oi.order_item_name ORDER BY order_count DESC";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			return $this->wpdb->get_results( $prepared_query, ARRAY_A );
		}

		return $this->wpdb->get_results( $query, ARRAY_A );
	}

	/**
	 * Get sales by location (country/state/city)
	 *
	 * @param array $filters Filters
	 * @param string $level Location level (country, state, city)
	 * @return array
	 */
	public function get_sales_by_location( $filters = array(), $level = 'country' ) {
		$select_fields = '';
		$group_by = '';

		switch ( $level ) {
			case 'country':
				$select_fields = "
					pm_country.meta_value as country_code,
					c.country_name as country
				";
				$group_by = "pm_country.meta_value";
				break;

			case 'state':
				$select_fields = "
					pm_country.meta_value as country_code,
					c.country_name as country,
					pm_state.meta_value as state_code,
					s.state_name as state
				";
				$group_by = "pm_country.meta_value, pm_state.meta_value";
				break;

			case 'city':
				$select_fields = "
					pm_country.meta_value as country_code,
					c.country_name as country,
					pm_state.meta_value as state_code,
					s.state_name as state,
					pm_city.meta_value as city
				";
				$group_by = "pm_country.meta_value, pm_state.meta_value, pm_city.meta_value";
				break;
		}

		$query = "
			SELECT
				{$select_fields},
				COUNT(DISTINCT p.ID) as order_count,
				SUM(pm_total.meta_value) as total_sales,
				AVG(pm_total.meta_value) as avg_order_value,
				SUM(pm_items.meta_value) as items_sold
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_country
				ON p.ID = pm_country.post_id
				AND pm_country.meta_key = '_billing_country'
		";

		// Add state join if needed
		if ( in_array( $level, array( 'state', 'city' ) ) ) {
			$query .= "
				LEFT JOIN {$this->wpdb->postmeta} pm_state
					ON p.ID = pm_state.post_id
					AND pm_state.meta_key = '_billing_state'
			";
		}

		// Add city join if needed
		if ( $level == 'city' ) {
			$query .= "
				LEFT JOIN {$this->wpdb->postmeta} pm_city
					ON p.ID = pm_city.post_id
					AND pm_city.meta_key = '_billing_city'
			";
		}

		// Add country names lookup (simplified - in production would use proper country/state tables)
		$query .= "
			LEFT JOIN (
				SELECT 'US' as country_code, 'United States' as country_name
				UNION SELECT 'GB', 'United Kingdom'
				UNION SELECT 'CA', 'Canada'
				UNION SELECT 'AU', 'Australia'
				UNION SELECT 'DE', 'Germany'
				UNION SELECT 'FR', 'France'
				UNION SELECT 'IT', 'Italy'
				UNION SELECT 'ES', 'Spain'
				UNION SELECT 'NL', 'Netherlands'
				UNION SELECT 'BR', 'Brazil'
			) c ON pm_country.meta_value = c.country_code
		";

		// Add state names lookup for US states (simplified)
		if ( in_array( $level, array( 'state', 'city' ) ) ) {
			$query .= "
				LEFT JOIN (
					SELECT 'US' as country_code, 'CA' as state_code, 'California' as state_name
					UNION SELECT 'US', 'NY', 'New York'
					UNION SELECT 'US', 'TX', 'Texas'
					UNION SELECT 'US', 'FL', 'Florida'
					UNION SELECT 'US', 'IL', 'Illinois'
				) s ON pm_country.meta_value = s.country_code AND pm_state.meta_value = s.state_code
			";
		}

		$query .= "
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			LEFT JOIN {$this->wpdb->postmeta} pm_items
				ON p.ID = pm_items.post_id
				AND pm_items.meta_key = '_order_item_count'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		// Apply filters
		if ( ! empty( $filters['date_from'] ) && ! empty( $filters['date_to'] ) ) {
			$query .= " AND DATE(p.post_date) BETWEEN %s AND %s";
			$query_params[] = $filters['date_from'];
			$query_params[] = $filters['date_to'];
		}

		if ( ! empty( $filters['country'] ) ) {
			$query .= " AND pm_country.meta_value = %s";
			$query_params[] = $filters['country'];
		}

		if ( ! empty( $filters['state'] ) && in_array( $level, array( 'state', 'city' ) ) ) {
			$query .= " AND pm_state.meta_value = %s";
			$query_params[] = $filters['state'];
		}

		$query .= " GROUP BY {$group_by} ORDER BY total_sales DESC";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Add drill-down URLs for each location
		foreach ( $results as &$location ) {
			if ( $level == 'country' ) {
				$location['drill_down_url'] = add_query_arg( array(
					'level' => 'state',
					'country' => $location['country_code']
				) );
			} elseif ( $level == 'state' ) {
				$location['drill_down_url'] = add_query_arg( array(
					'level' => 'city',
					'country' => $location['country_code'],
					'state' => $location['state_code']
				) );
			}
		}

		return $results;
	}

	/**
	 * Get hourly sales pattern
	 *
	 * @param array $date_range Date range
	 * @return array
	 */
	public function get_hourly_sales_pattern( $date_range = array() ) {
		$query = "
			SELECT
				HOUR(p.post_date) as hour,
				COUNT(DISTINCT p.ID) as order_count,
				SUM(pm_total.meta_value) as total_sales,
				AVG(pm_total.meta_value) as avg_order_value
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(p.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY hour ORDER BY hour";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Fill in missing hours with zero values
		$hourly_data = array();
		for ( $i = 0; $i < 24; $i++ ) {
			$hourly_data[$i] = array(
				'hour' => $i,
				'hour_label' => sprintf( '%02d:00', $i ),
				'order_count' => 0,
				'total_sales' => 0,
				'avg_order_value' => 0
			);
		}

		foreach ( $results as $row ) {
			$hour = intval( $row['hour'] );
			$hourly_data[$hour] = array_merge( $hourly_data[$hour], $row );
			$hourly_data[$hour]['hour_label'] = sprintf( '%02d:00', $hour );
		}

		// Identify peak hours
		$peak_hour = array_reduce( $hourly_data, function( $carry, $item ) {
			return ( $item['total_sales'] > $carry['total_sales'] ) ? $item : $carry;
		}, array( 'total_sales' => 0 ) );

		return array(
			'data' => array_values( $hourly_data ),
			'peak_hour' => $peak_hour['hour_label'],
			'peak_sales' => $peak_hour['total_sales']
		);
	}

	/**
	 * Get day of week analysis
	 *
	 * @param array $date_range Date range
	 * @return array
	 */
	public function get_day_of_week_analysis( $date_range = array() ) {
		$query = "
			SELECT
				DAYOFWEEK(p.post_date) as day_number,
				DAYNAME(p.post_date) as day_name,
				COUNT(DISTINCT p.ID) as order_count,
				SUM(pm_total.meta_value) as total_sales,
				AVG(pm_total.meta_value) as avg_order_value,
				SUM(pm_items.meta_value) as items_sold
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			LEFT JOIN {$this->wpdb->postmeta} pm_items
				ON p.ID = pm_items.post_id
				AND pm_items.meta_key = '_order_item_count'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
		";

		$query_params = array();

		if ( ! empty( $date_range['start'] ) && ! empty( $date_range['end'] ) ) {
			$query .= " AND DATE(p.post_date) BETWEEN %s AND %s";
			$query_params[] = $date_range['start'];
			$query_params[] = $date_range['end'];
		}

		$query .= " GROUP BY day_number ORDER BY day_number";

		if ( ! empty( $query_params ) ) {
			$prepared_query = $this->wpdb->prepare( $query, $query_params );
			$results = $this->wpdb->get_results( $prepared_query, ARRAY_A );
		} else {
			$results = $this->wpdb->get_results( $query, ARRAY_A );
		}

		// Calculate averages and identify best day
		$total_sales = array_sum( array_column( $results, 'total_sales' ) );
		$best_day = array_reduce( $results, function( $carry, $item ) {
			return ( $item['total_sales'] > $carry['total_sales'] ) ? $item : $carry;
		}, array( 'total_sales' => 0 ) );

		foreach ( $results as &$day ) {
			$day['percentage_of_week'] = $total_sales > 0
				? round( ( $day['total_sales'] / $total_sales ) * 100, 2 )
				: 0;
		}

		return array(
			'data' => $results,
			'best_day' => $best_day['day_name'],
			'best_day_sales' => $best_day['total_sales'],
			'weekly_total' => $total_sales
		);
	}

	/**
	 * Helper: Get date format by interval
	 *
	 * @param string $interval Interval type
	 * @return string
	 */
	private function get_date_format_by_interval( $interval ) {
		switch ( $interval ) {
			case 'daily':
				return '%Y-%m-%d';
			case 'weekly':
				return '%Y-%u';
			case 'monthly':
				return '%Y-%m';
			case 'yearly':
				return '%Y';
			default:
				return '%Y-%m-%d';
		}
	}

	/**
	 * Helper: Get period summary
	 *
	 * @param string $start Start date
	 * @param string $end End date
	 * @param array $filters Additional filters
	 * @return array
	 */
	private function get_period_summary( $start, $end, $filters = array() ) {
		$query = "
			SELECT
				COUNT(DISTINCT p.ID) as total_orders,
				SUM(pm_total.meta_value) as total_sales,
				AVG(pm_total.meta_value) as avg_order_value,
				SUM(pm_items.meta_value) as total_items,
				COUNT(DISTINCT pm_customer.meta_value) as unique_customers
			FROM {$this->wpdb->posts} p
			LEFT JOIN {$this->wpdb->postmeta} pm_total
				ON p.ID = pm_total.post_id
				AND pm_total.meta_key = '_order_total'
			LEFT JOIN {$this->wpdb->postmeta} pm_items
				ON p.ID = pm_items.post_id
				AND pm_items.meta_key = '_order_item_count'
			LEFT JOIN {$this->wpdb->postmeta} pm_customer
				ON p.ID = pm_customer.post_id
				AND pm_customer.meta_key = '_customer_user'
			WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
				AND DATE(p.post_date) BETWEEN %s AND %s
		";

		$prepared_query = $this->wpdb->prepare( $query, $start, $end );
		$result = $this->wpdb->get_row( $prepared_query, ARRAY_A );

		return array(
			'total_orders' => intval( $result['total_orders'] ),
			'total_sales' => floatval( $result['total_sales'] ),
			'avg_order_value' => floatval( $result['avg_order_value'] ),
			'total_items' => intval( $result['total_items'] ),
			'unique_customers' => intval( $result['unique_customers'] )
		);
	}

	/**
	 * Helper: Calculate percentage change
	 *
	 * @param array $current Current period data
	 * @param array $previous Previous period data
	 * @return array
	 */
	private function calculate_percentage_change( $current, $previous ) {
		$changes = array();

		foreach ( $current as $key => $value ) {
			if ( isset( $previous[$key] ) && $previous[$key] > 0 ) {
				$changes[$key] = round( ( ( $value - $previous[$key] ) / $previous[$key] ) * 100, 2 );
			} else {
				$changes[$key] = $value > 0 ? 100 : 0;
			}
		}

		return $changes;
	}

	/**
	 * Helper: Check if category has subcategories
	 *
	 * @param int $term_id Category term ID
	 * @return bool
	 */
	private function has_subcategories( $term_id ) {
		$count = $this->wpdb->get_var( $this->wpdb->prepare( "
			SELECT COUNT(*)
			FROM {$this->wpdb->term_taxonomy}
			WHERE taxonomy = 'product_cat'
			AND parent = %d
		", $term_id ) );

		return $count > 0;
	}

	/**
	 * Helper: Check if multi-vendor plugin is active
	 *
	 * @return bool
	 */
	private function is_multi_vendor_active() {
		// Check for popular multi-vendor plugins
		$vendor_plugins = array(
			'dokan-lite/dokan.php',
			'dokan-pro/dokan-pro.php',
			'wc-vendors/class-wc-vendors.php',
			'wc-multivendor-marketplace/wc-multivendor-marketplace.php',
			'wcfm/wcfm.php'
		);

		foreach ( $vendor_plugins as $plugin ) {
			if ( is_plugin_active( $plugin ) ) {
				return true;
			}
		}

		return false;
	}
}