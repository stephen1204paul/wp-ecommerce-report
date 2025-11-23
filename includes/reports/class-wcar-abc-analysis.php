<?php
/**
 * WooCommerce Advanced Reporting - ABC Analysis
 *
 * Performs ABC analysis for inventory classification
 *
 * @package WCAR
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class WCAR_ABC_Analysis {

    /**
     * Thresholds for ABC classification
     */
    private $thresholds = array(
        'A' => 80,  // Top 80% of revenue
        'B' => 95,  // Next 15% of revenue
        'C' => 100  // Remaining 5% of revenue
    );

    /**
     * Constructor
     */
    public function __construct() {
        // Allow threshold customization via filter
        $this->thresholds = apply_filters('wcar_abc_thresholds', $this->thresholds);
    }

    /**
     * Perform full ABC analysis
     *
     * @param array $params Analysis parameters
     * @return array Analysis results
     */
    public function analyze($params = array()) {
        $defaults = array(
            'date_range' => array(
                'start_date' => date('Y-m-d', strtotime('-12 months')),
                'end_date' => date('Y-m-d')
            ),
            'include_variations' => true,
            'category_id' => null,
            'min_quantity_sold' => 1
        );

        $params = wp_parse_args($params, $defaults);

        // Get product revenue data
        $products = $this->get_product_revenue_data($params);

        if (empty($products)) {
            return $this->get_empty_result();
        }

        // Calculate total revenue
        $total_revenue = array_sum(array_column($products, 'total_revenue'));

        // Classify products
        $classified = $this->classify_products($products, $total_revenue);

        // Get class summaries
        $summaries = $this->get_class_summaries($classified, $total_revenue);

        // Get recommendations
        $recommendations = $this->get_recommendations($classified, $summaries);

        return array(
            'products' => $classified,
            'summaries' => $summaries,
            'recommendations' => $recommendations,
            'total_revenue' => $total_revenue,
            'analysis_date' => current_time('Y-m-d'),
            'parameters' => $params
        );
    }

    /**
     * Get product revenue data
     *
     * @param array $params Query parameters
     * @return array Product revenue data
     */
    private function get_product_revenue_data($params) {
        global $wpdb;

        $query = "
            SELECT
                p.ID as product_id,
                p.post_title as product_name,
                p.post_parent as parent_id,
                pm_sku.meta_value as sku,
                COALESCE(pm_stock.meta_value, 0) as current_stock,
                COALESCE(pm_price.meta_value, 0) as unit_price,
                COALESCE(pm_cost.meta_value, pm_price.meta_value * 0.5) as unit_cost,
                COALESCE(sales.total_quantity, 0) as total_quantity,
                COALESCE(sales.total_revenue, 0) as total_revenue
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
            LEFT JOIN {$wpdb->postmeta} pm_stock ON p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock'
            LEFT JOIN {$wpdb->postmeta} pm_price ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
            LEFT JOIN {$wpdb->postmeta} pm_cost ON p.ID = pm_cost.post_id AND pm_cost.meta_key = '_cost_of_goods'
            LEFT JOIN (
                SELECT
                    oim_product.meta_value as product_id,
                    SUM(oim_qty.meta_value) as total_quantity,
                    SUM(oim_total.meta_value) as total_revenue
                FROM {$wpdb->prefix}woocommerce_order_items oi
                JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product ON oi.order_item_id = oim_product.order_item_id
                JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty ON oi.order_item_id = oim_qty.order_item_id
                JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id
                JOIN {$wpdb->posts} orders ON oi.order_id = orders.ID
                WHERE oim_product.meta_key = '_product_id'
                AND oim_qty.meta_key = '_qty'
                AND oim_total.meta_key = '_line_total'
                AND orders.post_type = 'shop_order'
                AND orders.post_status IN ('wc-completed', 'wc-processing')
                AND orders.post_date >= %s
                AND orders.post_date <= %s
                GROUP BY oim_product.meta_value
            ) sales ON p.ID = sales.product_id
            WHERE p.post_type IN ('product'" . ($params['include_variations'] ? ", 'product_variation'" : "") . ")
            AND p.post_status = 'publish'
        ";

        // Add category filter if specified
        if (!empty($params['category_id'])) {
            $query .= $wpdb->prepare("
                AND (
                    p.ID IN (
                        SELECT object_id FROM {$wpdb->term_relationships} tr
                        JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                        WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
                    )
                    OR p.post_parent IN (
                        SELECT object_id FROM {$wpdb->term_relationships} tr
                        JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                        WHERE tt.term_id = %d AND tt.taxonomy = 'product_cat'
                    )
                )
            ", $params['category_id'], $params['category_id']);
        }

        // Apply minimum quantity filter
        if ($params['min_quantity_sold'] > 0) {
            $query .= $wpdb->prepare(" HAVING total_quantity >= %d", $params['min_quantity_sold']);
        }

        $query .= " ORDER BY total_revenue DESC";

        $results = $wpdb->get_results($wpdb->prepare(
            $query,
            $params['date_range']['start_date'],
            $params['date_range']['end_date'] . ' 23:59:59'
        ));

        // Process results
        $products = array();
        foreach ($results as $product) {
            $products[] = array(
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'parent_id' => $product->parent_id,
                'sku' => $product->sku,
                'current_stock' => intval($product->current_stock),
                'unit_price' => floatval($product->unit_price),
                'unit_cost' => floatval($product->unit_cost),
                'total_quantity' => intval($product->total_quantity),
                'total_revenue' => floatval($product->total_revenue),
                'profit_margin' => $product->unit_price > 0 ?
                    (($product->unit_price - $product->unit_cost) / $product->unit_price) * 100 : 0
            );
        }

        return $products;
    }

    /**
     * Classify products into ABC categories
     *
     * @param array $products Product data
     * @param float $total_revenue Total revenue
     * @return array Classified products
     */
    private function classify_products($products, $total_revenue) {
        $classified = array();
        $cumulative_revenue = 0;
        $cumulative_percentage = 0;

        foreach ($products as $index => $product) {
            $cumulative_revenue += $product['total_revenue'];
            $cumulative_percentage = ($cumulative_revenue / $total_revenue) * 100;
            $revenue_percentage = ($product['total_revenue'] / $total_revenue) * 100;

            // Determine class
            if ($cumulative_percentage <= $this->thresholds['A']) {
                $class = 'A';
            } elseif ($cumulative_percentage <= $this->thresholds['B']) {
                $class = 'B';
            } else {
                $class = 'C';
            }

            $classified[] = array_merge($product, array(
                'class' => $class,
                'revenue_percentage' => $revenue_percentage,
                'cumulative_percentage' => $cumulative_percentage,
                'rank' => $index + 1,
                'stock_value' => $product['current_stock'] * $product['unit_cost'],
                'stock_coverage_days' => $this->calculate_stock_coverage($product)
            ));
        }

        return $classified;
    }

    /**
     * Get class summaries
     *
     * @param array $classified Classified products
     * @param float $total_revenue Total revenue
     * @return array Class summaries
     */
    private function get_class_summaries($classified, $total_revenue) {
        $summaries = array(
            'A' => $this->initialize_class_summary('A'),
            'B' => $this->initialize_class_summary('B'),
            'C' => $this->initialize_class_summary('C')
        );

        foreach ($classified as $product) {
            $class = $product['class'];
            $summaries[$class]['count']++;
            $summaries[$class]['revenue'] += $product['total_revenue'];
            $summaries[$class]['quantity'] += $product['total_quantity'];
            $summaries[$class]['stock_value'] += $product['stock_value'];
            $summaries[$class]['current_stock'] += $product['current_stock'];
        }

        // Calculate percentages and averages
        $total_products = count($classified);
        foreach ($summaries as $class => &$summary) {
            if ($summary['count'] > 0) {
                $summary['revenue_percentage'] = ($summary['revenue'] / $total_revenue) * 100;
                $summary['product_percentage'] = ($summary['count'] / $total_products) * 100;
                $summary['avg_revenue_per_product'] = $summary['revenue'] / $summary['count'];
                $summary['avg_stock_value'] = $summary['stock_value'] / $summary['count'];
            }
        }

        return $summaries;
    }

    /**
     * Get recommendations for each class
     *
     * @param array $classified Classified products
     * @param array $summaries Class summaries
     * @return array Recommendations
     */
    private function get_recommendations($classified, $summaries) {
        $recommendations = array(
            'A' => array(
                'inventory_strategy' => __('High Priority - Never Stock Out', 'wcar'),
                'stock_policy' => __('Maintain high safety stock levels (2-3 weeks of supply)', 'wcar'),
                'monitoring' => __('Daily monitoring recommended', 'wcar'),
                'ordering' => __('Use automatic reordering with aggressive reorder points', 'wcar'),
                'actions' => $this->get_class_a_actions($classified, $summaries['A'])
            ),
            'B' => array(
                'inventory_strategy' => __('Moderate Priority - Balance Service and Cost', 'wcar'),
                'stock_policy' => __('Maintain moderate safety stock (1-2 weeks of supply)', 'wcar'),
                'monitoring' => __('Weekly monitoring recommended', 'wcar'),
                'ordering' => __('Regular review with standard reorder points', 'wcar'),
                'actions' => $this->get_class_b_actions($classified, $summaries['B'])
            ),
            'C' => array(
                'inventory_strategy' => __('Low Priority - Minimize Investment', 'wcar'),
                'stock_policy' => __('Minimal safety stock or make-to-order', 'wcar'),
                'monitoring' => __('Monthly monitoring sufficient', 'wcar'),
                'ordering' => __('Order only when needed, consider discontinuation', 'wcar'),
                'actions' => $this->get_class_c_actions($classified, $summaries['C'])
            )
        );

        return $recommendations;
    }

    /**
     * Get specific actions for Class A products
     *
     * @param array $classified Classified products
     * @param array $summary Class summary
     * @return array Actions
     */
    private function get_class_a_actions($classified, $summary) {
        $actions = array();
        $class_a_products = array_filter($classified, function($p) { return $p['class'] === 'A'; });

        // Check for low stock
        $low_stock = array_filter($class_a_products, function($p) {
            return $p['stock_coverage_days'] < 14; // Less than 2 weeks
        });

        if (!empty($low_stock)) {
            $actions[] = array(
                'type' => 'urgent',
                'message' => sprintf(
                    __('%d Class A products have less than 2 weeks of stock. Immediate reordering required.', 'wcar'),
                    count($low_stock)
                ),
                'products' => array_slice($low_stock, 0, 5) // Top 5
            );
        }

        // Check for stockouts
        $out_of_stock = array_filter($class_a_products, function($p) {
            return $p['current_stock'] <= 0;
        });

        if (!empty($out_of_stock)) {
            $actions[] = array(
                'type' => 'critical',
                'message' => sprintf(
                    __('%d Class A products are out of stock. This is causing significant revenue loss!', 'wcar'),
                    count($out_of_stock)
                ),
                'products' => $out_of_stock
            );
        }

        return $actions;
    }

    /**
     * Get specific actions for Class B products
     *
     * @param array $classified Classified products
     * @param array $summary Class summary
     * @return array Actions
     */
    private function get_class_b_actions($classified, $summary) {
        $actions = array();
        $class_b_products = array_filter($classified, function($p) { return $p['class'] === 'B'; });

        // Check for optimization opportunities
        $high_stock = array_filter($class_b_products, function($p) {
            return $p['stock_coverage_days'] > 60; // More than 2 months
        });

        if (!empty($high_stock)) {
            $actions[] = array(
                'type' => 'optimization',
                'message' => sprintf(
                    __('%d Class B products have excess inventory (>60 days). Consider reducing order quantities.', 'wcar'),
                    count($high_stock)
                ),
                'products' => array_slice($high_stock, 0, 5)
            );
        }

        return $actions;
    }

    /**
     * Get specific actions for Class C products
     *
     * @param array $classified Classified products
     * @param array $summary Class summary
     * @return array Actions
     */
    private function get_class_c_actions($classified, $summary) {
        $actions = array();
        $class_c_products = array_filter($classified, function($p) { return $p['class'] === 'C'; });

        // Identify candidates for discontinuation
        $slow_movers = array_filter($class_c_products, function($p) {
            return $p['total_quantity'] < 10 && $p['current_stock'] > 0;
        });

        if (!empty($slow_movers)) {
            $tied_up_value = array_sum(array_column($slow_movers, 'stock_value'));
            $actions[] = array(
                'type' => 'cost_reduction',
                'message' => sprintf(
                    __('%d Class C products are slow-moving with $%.2f tied up in inventory. Consider clearance sale or discontinuation.', 'wcar'),
                    count($slow_movers),
                    $tied_up_value
                ),
                'products' => array_slice($slow_movers, 0, 10)
            );
        }

        // Check for excess inventory
        $excess_stock = array_filter($class_c_products, function($p) {
            return $p['stock_coverage_days'] > 180; // More than 6 months
        });

        if (!empty($excess_stock)) {
            $actions[] = array(
                'type' => 'markdown',
                'message' => sprintf(
                    __('%d Class C products have more than 6 months of inventory. Implement markdown strategy.', 'wcar'),
                    count($excess_stock)
                ),
                'products' => array_slice($excess_stock, 0, 10)
            );
        }

        return $actions;
    }

    /**
     * Calculate stock coverage in days
     *
     * @param array $product Product data
     * @return int Coverage days
     */
    private function calculate_stock_coverage($product) {
        if ($product['current_stock'] <= 0 || $product['total_quantity'] <= 0) {
            return 0;
        }

        // Simple calculation: assume last 30 days sales rate
        $daily_sales = $product['total_quantity'] / 365; // Assuming annual data

        if ($daily_sales > 0) {
            return round($product['current_stock'] / $daily_sales);
        }

        return 999; // No sales = infinite coverage
    }

    /**
     * Initialize empty class summary
     *
     * @param string $class Class name
     * @return array Empty summary
     */
    private function initialize_class_summary($class) {
        return array(
            'class' => $class,
            'count' => 0,
            'revenue' => 0,
            'quantity' => 0,
            'stock_value' => 0,
            'current_stock' => 0,
            'revenue_percentage' => 0,
            'product_percentage' => 0,
            'avg_revenue_per_product' => 0,
            'avg_stock_value' => 0
        );
    }

    /**
     * Get empty result structure
     *
     * @return array Empty result
     */
    private function get_empty_result() {
        return array(
            'products' => array(),
            'summaries' => array(
                'A' => $this->initialize_class_summary('A'),
                'B' => $this->initialize_class_summary('B'),
                'C' => $this->initialize_class_summary('C')
            ),
            'recommendations' => array(),
            'total_revenue' => 0,
            'analysis_date' => current_time('Y-m-d'),
            'parameters' => array()
        );
    }

    /**
     * Export ABC analysis to CSV
     *
     * @param array $analysis Analysis results
     * @return string CSV content
     */
    public function export_to_csv($analysis) {
        $csv = array();

        // Headers
        $csv[] = array(
            'Product ID',
            'Product Name',
            'SKU',
            'Class',
            'Revenue',
            'Revenue %',
            'Quantity Sold',
            'Current Stock',
            'Stock Value',
            'Coverage Days',
            'Rank'
        );

        // Data rows
        foreach ($analysis['products'] as $product) {
            $csv[] = array(
                $product['product_id'],
                $product['product_name'],
                $product['sku'],
                $product['class'],
                number_format($product['total_revenue'], 2),
                number_format($product['revenue_percentage'], 2) . '%',
                $product['total_quantity'],
                $product['current_stock'],
                number_format($product['stock_value'], 2),
                $product['stock_coverage_days'],
                $product['rank']
            );
        }

        // Convert to CSV string
        $output = '';
        foreach ($csv as $row) {
            $output .= '"' . implode('","', $row) . '"' . "\n";
        }

        return $output;
    }
}