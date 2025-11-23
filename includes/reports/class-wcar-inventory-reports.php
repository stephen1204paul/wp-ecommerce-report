<?php
/**
 * WooCommerce Advanced Reporting - Inventory Reports
 *
 * Handles inventory analytics and reporting
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class WCAR_Inventory_Reports {

    /**
     * Constructor
     */
    public function __construct() {
        // Initialize hooks if needed
    }

    /**
     * Get current stock levels with low stock flags
     *
     * @param array $filters Filter options
     * @return array Stock level data
     */
    public function get_stock_levels($filters = array()) {
        global $wpdb;

        $defaults = array(
            'category' => '',
            'status' => 'all', // all, in_stock, low_stock, out_of_stock
            'sort_by' => 'stock_quantity',
            'sort_order' => 'ASC',
            'limit' => -1,
            'offset' => 0
        );

        $filters = wp_parse_args($filters, $defaults);

        // Base query for products with stock management
        $query = "
            SELECT
                p.ID,
                p.post_title as product_name,
                pm_sku.meta_value as sku,
                pm_stock.meta_value as stock_quantity,
                pm_stock_status.meta_value as stock_status,
                pm_low_stock.meta_value as low_stock_amount,
                pm_manage_stock.meta_value as manage_stock,
                pm_price.meta_value as price,
                pm_cost.meta_value as cost
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_stock_status ON p.ID = pm_stock_status.post_id AND pm_stock_status.meta_key = '_stock_status'
            LEFT JOIN {$wpdb->postmeta} pm_low_stock ON p.ID = pm_low_stock.post_id AND pm_low_stock.meta_key = '_low_stock_amount'
            LEFT JOIN {$wpdb->postmeta} pm_manage_stock ON p.ID = pm_manage_stock.post_id AND pm_manage_stock.meta_key = '_manage_stock'
            LEFT JOIN {$wpdb->postmeta} pm_price ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
            LEFT JOIN {$wpdb->postmeta} pm_cost ON p.ID = pm_cost.post_id AND pm_cost.meta_key = '_cost_of_goods'
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
        ";

        // Apply category filter
        if (!empty($filters['category'])) {
            $query .= $wpdb->prepare("
                AND p.ID IN (
                    SELECT object_id FROM {$wpdb->term_relationships} tr
                    JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                    WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
                )
            ", $filters['category']);
        }

        // Apply status filter
        if ($filters['status'] !== 'all') {
            if ($filters['status'] === 'out_of_stock') {
                $query .= " AND (pm_stock_status.meta_value = 'outofstock' OR CAST(pm_stock.meta_value AS SIGNED) = 0)";
            } elseif ($filters['status'] === 'low_stock') {
                $query .= " AND CAST(pm_stock.meta_value AS SIGNED) > 0
                           AND CAST(pm_stock.meta_value AS SIGNED) <= CAST(IFNULL(pm_low_stock.meta_value, 5) AS SIGNED)";
            } elseif ($filters['status'] === 'in_stock') {
                $query .= " AND pm_stock_status.meta_value = 'instock'
                           AND CAST(pm_stock.meta_value AS SIGNED) > CAST(IFNULL(pm_low_stock.meta_value, 5) AS SIGNED)";
            }
        }

        // Add sorting
        $allowed_sort = array('stock_quantity', 'product_name', 'sku', 'price');
        $sort_by = in_array($filters['sort_by'], $allowed_sort) ? $filters['sort_by'] : 'stock_quantity';
        $sort_order = $filters['sort_order'] === 'DESC' ? 'DESC' : 'ASC';
        $query .= " ORDER BY {$sort_by} {$sort_order}";

        // Add limit
        if ($filters['limit'] > 0) {
            $query .= $wpdb->prepare(" LIMIT %d OFFSET %d", $filters['limit'], $filters['offset']);
        }

        $results = $wpdb->get_results($query);

        // Process results
        $stock_data = array();
        foreach ($results as $product) {
            $stock_qty = intval($product->stock_quantity);
            $low_stock_threshold = intval($product->low_stock_amount ?: get_option('woocommerce_notify_low_stock_amount', 5));

            // Determine stock status
            $status = 'in_stock';
            $status_label = __('In Stock', 'wcar');
            $status_color = 'green';

            if ($stock_qty <= 0) {
                $status = 'out_of_stock';
                $status_label = __('Out of Stock', 'wcar');
                $status_color = 'red';
            } elseif ($stock_qty <= $low_stock_threshold) {
                $status = 'low_stock';
                $status_label = __('Low Stock', 'wcar');
                $status_color = 'yellow';
            }

            // Calculate stock value
            $cost = floatval($product->cost ?: $product->price * 0.5); // Assume 50% margin if no cost
            $stock_value = $stock_qty * $cost;

            // Calculate days remaining (will be calculated based on sales velocity)
            $days_remaining = $this->calculate_days_remaining($product->ID, $stock_qty);

            $stock_data[] = array(
                'product_id' => $product->ID,
                'product_name' => $product->product_name,
                'sku' => $product->sku,
                'stock_quantity' => $stock_qty,
                'low_stock_threshold' => $low_stock_threshold,
                'status' => $status,
                'status_label' => $status_label,
                'status_color' => $status_color,
                'stock_value' => $stock_value,
                'days_remaining' => $days_remaining,
                'manage_stock' => $product->manage_stock === 'yes'
            );
        }

        return $stock_data;
    }

    /**
     * Get stock movement history for a product
     *
     * @param int $product_id Product ID
     * @param array $date_range Date range
     * @return array Movement history
     */
    public function get_stock_movement($product_id, $date_range = array()) {
        global $wpdb;

        $defaults = array(
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d')
        );

        $date_range = wp_parse_args($date_range, $defaults);

        // Get order items for this product within date range
        $query = $wpdb->prepare("
            SELECT
                oi.order_id,
                oi.order_item_id,
                oim.meta_value as quantity,
                p.post_date as order_date,
                p.post_status as order_status
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim2 ON oi.order_item_id = oim2.order_item_id
            JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            WHERE oim.meta_key = '_qty'
            AND oim2.meta_key = '_product_id'
            AND oim2.meta_value = %d
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
            ORDER BY p.post_date DESC
        ", $product_id, $date_range['start_date'], $date_range['end_date'] . ' 23:59:59');

        $movements = $wpdb->get_results($query);

        // Process movements
        $movement_data = array();
        $total_sold = 0;

        foreach ($movements as $movement) {
            $quantity = intval($movement->quantity);
            $total_sold += $quantity;

            $movement_data[] = array(
                'date' => date('Y-m-d', strtotime($movement->order_date)),
                'type' => 'sale',
                'quantity' => -$quantity, // Negative for sales
                'order_id' => $movement->order_id,
                'running_total' => 0 // Will be calculated
            );
        }

        // Get current stock
        $current_stock = get_post_meta($product_id, '_stock', true);

        // Calculate running totals backward from current stock
        $running_total = intval($current_stock);
        for ($i = count($movement_data) - 1; $i >= 0; $i--) {
            $running_total -= $movement_data[$i]['quantity'];
            $movement_data[$i]['running_total'] = $running_total;
        }

        return array(
            'movements' => $movement_data,
            'total_sold' => $total_sold,
            'current_stock' => intval($current_stock),
            'average_daily_sales' => $total_sold / max(1, (strtotime($date_range['end_date']) - strtotime($date_range['start_date'])) / 86400)
        );
    }

    /**
     * Perform ABC analysis - classify products by revenue contribution
     *
     * @return array ABC classification data
     */
    public function get_abc_analysis() {
        global $wpdb;

        // Get product sales data for last 12 months
        $query = "
            SELECT
                oim_product.meta_value as product_id,
                p.post_title as product_name,
                SUM(oim_qty.meta_value) as total_quantity,
                SUM(oim_total.meta_value) as total_revenue,
                pm_stock.meta_value as current_stock
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product ON oi.order_item_id = oim_product.order_item_id
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id
            JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID
            JOIN {$wpdb->posts} p ON oim_product.meta_value = p.ID
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            WHERE oim_product.meta_key = '_product_id'
            AND oim_qty.meta_key = '_qty'
            AND oim_total.meta_key = '_line_total'
            AND orders.post_type = 'shop_order'
            AND orders.post_status IN ('wc-completed', 'wc-processing')
            AND orders.post_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY oim_product.meta_value
            ORDER BY total_revenue DESC
        ";

        $products = $wpdb->get_results($query);

        if (empty($products)) {
            return array('A' => array(), 'B' => array(), 'C' => array(), 'summary' => array());
        }

        // Calculate total revenue
        $total_revenue = array_sum(array_column($products, 'total_revenue'));

        // Classify products
        $cumulative_revenue = 0;
        $a_products = array();
        $b_products = array();
        $c_products = array();

        foreach ($products as $product) {
            $cumulative_revenue += floatval($product->total_revenue);
            $revenue_percentage = ($cumulative_revenue / $total_revenue) * 100;

            $product_data = array(
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'total_quantity' => intval($product->total_quantity),
                'total_revenue' => floatval($product->total_revenue),
                'revenue_percentage' => (floatval($product->total_revenue) / $total_revenue) * 100,
                'cumulative_percentage' => $revenue_percentage,
                'current_stock' => intval($product->current_stock)
            );

            if ($revenue_percentage <= 80) {
                $product_data['class'] = 'A';
                $a_products[] = $product_data;
            } elseif ($revenue_percentage <= 95) {
                $product_data['class'] = 'B';
                $b_products[] = $product_data;
            } else {
                $product_data['class'] = 'C';
                $c_products[] = $product_data;
            }
        }

        // Calculate summary statistics
        $summary = array(
            'A' => array(
                'count' => count($a_products),
                'revenue' => array_sum(array_column($a_products, 'total_revenue')),
                'percentage' => count($a_products) > 0 ? (array_sum(array_column($a_products, 'total_revenue')) / $total_revenue) * 100 : 0,
                'recommendation' => __('Critical items - Never allow stockouts. Maintain safety stock and monitor closely.', 'wcar')
            ),
            'B' => array(
                'count' => count($b_products),
                'revenue' => array_sum(array_column($b_products, 'total_revenue')),
                'percentage' => count($b_products) > 0 ? (array_sum(array_column($b_products, 'total_revenue')) / $total_revenue) * 100 : 0,
                'recommendation' => __('Important items - Monitor regularly. Moderate safety stock required.', 'wcar')
            ),
            'C' => array(
                'count' => count($c_products),
                'revenue' => array_sum(array_column($c_products, 'total_revenue')),
                'percentage' => count($c_products) > 0 ? (array_sum(array_column($c_products, 'total_revenue')) / $total_revenue) * 100 : 0,
                'recommendation' => __('Low priority items - Consider reducing inventory or discontinuing slow movers.', 'wcar')
            ),
            'total_revenue' => $total_revenue
        );

        return array(
            'A' => $a_products,
            'B' => $b_products,
            'C' => $c_products,
            'summary' => $summary
        );
    }

    /**
     * Calculate sell-through rate
     *
     * @param array $date_range Date range
     * @return float Sell-through rate percentage
     */
    public function get_sell_through_rate($date_range = array()) {
        global $wpdb;

        $defaults = array(
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d')
        );

        $date_range = wp_parse_args($date_range, $defaults);

        // Get units sold in period
        $units_sold = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(oim.meta_value)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            WHERE oim.meta_key = '_qty'
            AND p.post_type = 'shop_order'
            AND p.post_status IN ('wc-completed', 'wc-processing')
            AND p.post_date >= %s
            AND p.post_date <= %s
        ", $date_range['start_date'], $date_range['end_date'] . ' 23:59:59'));

        // Get current stock on hand
        $stock_on_hand = $wpdb->get_var("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta}
            WHERE meta_key = '_stock'
            AND post_id IN (
                SELECT ID FROM {$wpdb->posts}
                WHERE post_type IN ('product', 'product_variation')
                AND post_status = 'publish'
            )
        ");

        $units_sold = floatval($units_sold);
        $stock_on_hand = floatval($stock_on_hand);

        // Calculate sell-through rate: Units Sold / (Units Sold + Stock on Hand) * 100
        if (($units_sold + $stock_on_hand) > 0) {
            return ($units_sold / ($units_sold + $stock_on_hand)) * 100;
        }

        return 0;
    }

    /**
     * Calculate days of inventory for a product
     *
     * @param int $product_id Product ID
     * @return int Days of inventory
     */
    public function get_days_of_inventory($product_id) {
        $current_stock = intval(get_post_meta($product_id, '_stock', true));

        if ($current_stock <= 0) {
            return 0;
        }

        // Get average daily sales for last 30 days
        $movement = $this->get_stock_movement($product_id, array(
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d')
        ));

        $avg_daily_sales = $movement['average_daily_sales'];

        if ($avg_daily_sales > 0) {
            return round($current_stock / $avg_daily_sales);
        }

        return 999; // Infinite days if no sales
    }

    /**
     * Get slow-moving inventory
     *
     * @param int $threshold_days Days threshold
     * @return array Slow-moving products
     */
    public function get_slow_moving_inventory($threshold_days = 90) {
        global $wpdb;

        // Get products with their last sale date
        $query = $wpdb->prepare("
            SELECT
                p.ID as product_id,
                p.post_title as product_name,
                pm_stock.meta_value as stock_quantity,
                pm_price.meta_value as price,
                MAX(orders.post_date) as last_sale_date
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_price ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON p.ID = oim.meta_value AND oim.meta_key = '_product_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_items oi ON oim.order_item_id = oi.order_item_id
            LEFT JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID AND orders.post_type = 'shop_order' AND orders.post_status IN ('wc-completed', 'wc-processing')
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
            AND CAST(pm_stock.meta_value AS SIGNED) > 0
            GROUP BY p.ID
            HAVING last_sale_date IS NULL OR DATEDIFF(NOW(), last_sale_date) > %d
            ORDER BY last_sale_date ASC
        ", $threshold_days);

        $results = $wpdb->get_results($query);

        $slow_movers = array();
        foreach ($results as $product) {
            $days_since_sale = $product->last_sale_date ?
                round((time() - strtotime($product->last_sale_date)) / 86400) :
                999;

            $stock_value = floatval($product->stock_quantity) * floatval($product->price);

            $slow_movers[] = array(
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'stock_quantity' => intval($product->stock_quantity),
                'stock_value' => $stock_value,
                'last_sale_date' => $product->last_sale_date,
                'days_since_sale' => $days_since_sale,
                'recommendation' => $this->get_slow_mover_recommendation($days_since_sale)
            );
        }

        return $slow_movers;
    }

    /**
     * Get out of stock history
     *
     * @param array $date_range Date range
     * @return array Out of stock events
     */
    public function get_out_of_stock_history($date_range = array()) {
        global $wpdb;

        $defaults = array(
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d')
        );

        $date_range = wp_parse_args($date_range, $defaults);

        // This would ideally track from a stock log table
        // For now, get currently out of stock products
        $query = "
            SELECT
                p.ID as product_id,
                p.post_title as product_name,
                pm_stock.meta_value as stock_quantity,
                pm_backorders.meta_value as backorders_allowed
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_stock_status ON p.ID = pm_stock_status.post_id AND pm_stock_status.meta_key = '_stock_status'
            LEFT JOIN {$wpdb->postmeta} pm_backorders ON p.ID = pm_backorders.post_id AND pm_backorders.meta_key = '_backorders'
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
            AND (pm_stock_status.meta_value = 'outofstock' OR CAST(pm_stock.meta_value AS SIGNED) = 0)
        ";

        $results = $wpdb->get_results($query);

        $oos_events = array();
        foreach ($results as $product) {
            // Estimate when it went out of stock based on sales velocity
            $movement = $this->get_stock_movement($product->product_id, $date_range);

            $oos_events[] = array(
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'stock_quantity' => intval($product->stock_quantity),
                'backorders_allowed' => $product->backorders_allowed === 'yes',
                'estimated_lost_sales' => $this->estimate_lost_sales_for_product($product->product_id, $movement['average_daily_sales'])
            );
        }

        return $oos_events;
    }

    /**
     * Get estimated lost sales due to out of stock
     *
     * @param array $date_range Date range
     * @return float Estimated lost revenue
     */
    public function get_lost_sales_estimate($date_range = array()) {
        $oos_history = $this->get_out_of_stock_history($date_range);

        $total_lost = 0;
        foreach ($oos_history as $event) {
            $total_lost += $event['estimated_lost_sales'];
        }

        return $total_lost;
    }

    /**
     * Get total stock value
     *
     * @return array Stock value breakdown
     */
    public function get_stock_value() {
        global $wpdb;

        $query = "
            SELECT
                SUM(CAST(pm_stock.meta_value AS SIGNED) * CAST(IFNULL(pm_cost.meta_value, pm_price.meta_value * 0.5) AS DECIMAL(10,2))) as total_value,
                SUM(CAST(pm_stock.meta_value AS SIGNED)) as total_units,
                COUNT(DISTINCT p.ID) as total_products
            FROM {$wpdb->posts} p
            JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_cost ON p.ID = pm_cost.post_id AND pm_cost.meta_key = '_cost_of_goods'
            LEFT JOIN {$wpdb->postmeta} pm_price ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
            AND CAST(pm_stock.meta_value AS SIGNED) > 0
        ";

        $result = $wpdb->get_row($query);

        return array(
            'total_value' => floatval($result->total_value),
            'total_units' => intval($result->total_units),
            'total_products' => intval($result->total_products),
            'average_value_per_unit' => $result->total_units > 0 ? floatval($result->total_value) / intval($result->total_units) : 0
        );
    }

    /**
     * Calculate inventory turnover ratio
     *
     * @param array $date_range Date range
     * @return float Turnover ratio
     */
    public function get_inventory_turnover($date_range = array()) {
        global $wpdb;

        $defaults = array(
            'start_date' => date('Y-m-d', strtotime('-365 days')),
            'end_date' => date('Y-m-d')
        );

        $date_range = wp_parse_args($date_range, $defaults);

        // Calculate Cost of Goods Sold (COGS)
        $cogs_query = $wpdb->prepare("
            SELECT SUM(oim_qty.meta_value * IFNULL(pm_cost.meta_value, oim_subtotal.meta_value * 0.5))
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product ON oi.order_item_id = oim_product.order_item_id AND oim_product.meta_key = '_product_id'
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id AND oim_qty.meta_key = '_qty'
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_subtotal ON oi.order_item_id = oim_subtotal.order_item_id AND oim_subtotal.meta_key = '_line_subtotal'
            JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID
            LEFT JOIN {$wpdb->postmeta} pm_cost ON oim_product.meta_value = pm_cost.post_id AND pm_cost.meta_key = '_cost_of_goods'
            WHERE orders.post_type = 'shop_order'
            AND orders.post_status IN ('wc-completed', 'wc-processing')
            AND orders.post_date >= %s
            AND orders.post_date <= %s
        ", $date_range['start_date'], $date_range['end_date'] . ' 23:59:59');

        $cogs = floatval($wpdb->get_var($cogs_query));

        // Get average inventory value (current for simplicity)
        $stock_value = $this->get_stock_value();
        $avg_inventory = $stock_value['total_value'];

        // Calculate turnover ratio
        if ($avg_inventory > 0) {
            return $cogs / $avg_inventory;
        }

        return 0;
    }

    /**
     * Get reorder recommendations based on lead time and sales velocity
     *
     * @return array Reorder recommendations
     */
    public function get_reorder_recommendations() {
        global $wpdb;

        $query = "
            SELECT
                p.ID as product_id,
                p.post_title as product_name,
                pm_sku.meta_value as sku,
                pm_stock.meta_value as current_stock,
                pm_low_stock.meta_value as low_stock_threshold,
                pm_lead_time.meta_value as lead_time_days
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
            LEFT JOIN {$wpdb->postmeta} pm_low_stock ON p.ID = pm_low_stock.post_id AND pm_low_stock.meta_key = '_low_stock_amount'
            LEFT JOIN {$wpdb->postmeta} pm_lead_time ON p.ID = pm_lead_time.post_id AND pm_lead_time.meta_key = '_supplier_lead_time'
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
            AND pm_stock.meta_value IS NOT NULL
        ";

        $products = $wpdb->get_results($query);

        $recommendations = array();

        foreach ($products as $product) {
            $current_stock = intval($product->current_stock);
            $low_stock_threshold = intval($product->low_stock_threshold ?: get_option('woocommerce_notify_low_stock_amount', 5));
            $lead_time = intval($product->lead_time_days ?: 7); // Default 7 days lead time

            // Get sales velocity
            $movement = $this->get_stock_movement($product->product_id, array(
                'start_date' => date('Y-m-d', strtotime('-30 days')),
                'end_date' => date('Y-m-d')
            ));

            $avg_daily_sales = $movement['average_daily_sales'];

            // Calculate reorder point: (Lead Time * Average Daily Sales) + Safety Stock
            $safety_stock = $low_stock_threshold;
            $reorder_point = ($lead_time * $avg_daily_sales) + $safety_stock;

            // Check if needs reordering
            if ($current_stock <= $reorder_point) {
                // Calculate optimal order quantity (simple EOQ approximation)
                $order_quantity = max(
                    30 * $avg_daily_sales, // Order for 30 days of stock
                    $reorder_point * 2 - $current_stock // Or enough to reach 2x reorder point
                );

                $recommendations[] = array(
                    'product_id' => $product->product_id,
                    'product_name' => $product->product_name,
                    'sku' => $product->sku,
                    'current_stock' => $current_stock,
                    'reorder_point' => round($reorder_point),
                    'recommended_quantity' => round($order_quantity),
                    'avg_daily_sales' => round($avg_daily_sales, 2),
                    'lead_time_days' => $lead_time,
                    'urgency' => $current_stock < $safety_stock ? 'high' : 'medium',
                    'days_until_stockout' => $avg_daily_sales > 0 ? round($current_stock / $avg_daily_sales) : 999
                );
            }
        }

        // Sort by urgency and days until stockout
        usort($recommendations, function($a, $b) {
            if ($a['urgency'] !== $b['urgency']) {
                return $a['urgency'] === 'high' ? -1 : 1;
            }
            return $a['days_until_stockout'] - $b['days_until_stockout'];
        });

        return $recommendations;
    }

    /**
     * Helper: Calculate days remaining for stock
     *
     * @param int $product_id Product ID
     * @param int $stock_qty Current stock
     * @return int Days remaining
     */
    private function calculate_days_remaining($product_id, $stock_qty) {
        if ($stock_qty <= 0) {
            return 0;
        }

        $movement = $this->get_stock_movement($product_id, array(
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d')
        ));

        if ($movement['average_daily_sales'] > 0) {
            return round($stock_qty / $movement['average_daily_sales']);
        }

        return 999; // No sales = infinite days
    }

    /**
     * Helper: Estimate lost sales for a product
     *
     * @param int $product_id Product ID
     * @param float $avg_daily_sales Average daily sales
     * @return float Estimated lost revenue
     */
    private function estimate_lost_sales_for_product($product_id, $avg_daily_sales) {
        // Get product price
        $price = floatval(get_post_meta($product_id, '_price', true));

        // Estimate days out of stock (assume 7 days for now)
        $days_oos = 7;

        return $avg_daily_sales * $days_oos * $price;
    }

    /**
     * Helper: Get recommendation for slow-moving inventory
     *
     * @param int $days_since_sale Days since last sale
     * @return string Recommendation
     */
    private function get_slow_mover_recommendation($days_since_sale) {
        if ($days_since_sale > 365) {
            return __('Consider discontinuing - No sales in over a year', 'wcar');
        } elseif ($days_since_sale > 180) {
            return __('Deep discount recommended - 30-50% off', 'wcar');
        } elseif ($days_since_sale > 90) {
            return __('Moderate discount recommended - 15-25% off', 'wcar');
        } else {
            return __('Monitor closely - Consider promotion', 'wcar');
        }
    }
}