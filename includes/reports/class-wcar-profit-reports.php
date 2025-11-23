<?php
/**
 * Profit Reports Class
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WCAR_Profit_Reports Class
 *
 * Handles profit analytics and calculations
 */
class WCAR_Profit_Reports {

    /**
     * Cost manager instance
     *
     * @var WCAR_Cost_Manager
     */
    private $cost_manager;

    /**
     * Constructor
     */
    public function __construct() {
        $this->cost_manager = new WCAR_Cost_Manager();
    }

    /**
     * Get profit summary for date range
     *
     * @param array $date_range Array with 'start' and 'end' dates
     * @return array Profit summary data
     */
    public function get_profit_summary($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get total revenue
        $revenue = $this->calculate_total_revenue($start_date, $end_date);

        // Get costs
        $cogs = $this->calculate_total_cogs($start_date, $end_date);
        $shipping_costs = $this->calculate_shipping_costs($start_date, $end_date);
        $gateway_fees = $this->calculate_gateway_fees($start_date, $end_date);
        $taxes = $this->calculate_taxes($start_date, $end_date);

        // Calculate profits
        $gross_profit = $revenue - $cogs;
        $total_costs = $cogs + $shipping_costs + $gateway_fees + $taxes;
        $net_profit = $revenue - $total_costs;

        // Calculate margins
        $gross_margin = $revenue > 0 ? ($gross_profit / $revenue) * 100 : 0;
        $net_margin = $revenue > 0 ? ($net_profit / $revenue) * 100 : 0;

        return array(
            'revenue' => round($revenue, 2),
            'cogs' => round($cogs, 2),
            'shipping_costs' => round($shipping_costs, 2),
            'gateway_fees' => round($gateway_fees, 2),
            'taxes' => round($taxes, 2),
            'gross_profit' => round($gross_profit, 2),
            'net_profit' => round($net_profit, 2),
            'gross_margin' => round($gross_margin, 2),
            'net_margin' => round($net_margin, 2),
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get profit by product
     *
     * @param array $date_range Date range
     * @param array $filters Additional filters
     * @return array Product profit data
     */
    public function get_profit_by_product($date_range, $filters = array()) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        $query = "
            SELECT
                oi.order_item_id,
                oi.order_item_name as product_name,
                oim_product.meta_value as product_id,
                oim_variation.meta_value as variation_id,
                SUM(oim_qty.meta_value) as quantity,
                SUM(oim_total.meta_value) as revenue,
                SUM(oim_tax.meta_value) as tax,
                SUM(oim_shipping.meta_value) as shipping
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product
                ON oi.order_item_id = oim_product.order_item_id
                AND oim_product.meta_key = '_product_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_variation
                ON oi.order_item_id = oim_variation.order_item_id
                AND oim_variation.meta_key = '_variation_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty
                ON oi.order_item_id = oim_qty.order_item_id
                AND oim_qty.meta_key = '_qty'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total
                ON oi.order_item_id = oim_total.order_item_id
                AND oim_total.meta_key = '_line_total'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_tax
                ON oi.order_item_id = oim_tax.order_item_id
                AND oim_tax.meta_key = '_line_tax'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_shipping
                ON oi.order_item_id = oim_shipping.order_item_id
                AND oim_shipping.meta_key = '_line_shipping'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
        ";

        $params = array($start_date, $end_date);

        // Apply category filter if provided
        if (!empty($filters['category_id'])) {
            $query .= " AND oim_product.meta_value IN (
                SELECT object_id FROM {$wpdb->term_relationships}
                WHERE term_taxonomy_id = %d
            )";
            $params[] = $filters['category_id'];
        }

        $query .= " GROUP BY oim_product.meta_value, oim_variation.meta_value
                   ORDER BY revenue DESC";

        $results = $wpdb->get_results($wpdb->prepare($query, $params), ARRAY_A);

        $products_profit = array();

        foreach ($results as $row) {
            $product_id = !empty($row['variation_id']) ? $row['variation_id'] : $row['product_id'];
            $cost_per_unit = $this->cost_manager->get_product_cost($product_id);
            $total_cost = $cost_per_unit * $row['quantity'];
            $gross_profit = $row['revenue'] - $total_cost;
            $margin = $row['revenue'] > 0 ? ($gross_profit / $row['revenue']) * 100 : 0;

            // Account for refunds
            $refunds = $this->get_product_refunds($product_id, $start_date, $end_date);
            $net_revenue = $row['revenue'] - $refunds;
            $net_profit = $net_revenue - $total_cost;

            $products_profit[] = array(
                'product_id' => $product_id,
                'product_name' => $row['product_name'],
                'quantity' => intval($row['quantity']),
                'revenue' => round($row['revenue'], 2),
                'cogs' => round($total_cost, 2),
                'gross_profit' => round($gross_profit, 2),
                'margin_percent' => round($margin, 2),
                'refunds' => round($refunds, 2),
                'net_profit' => round($net_profit, 2),
                'tax' => round($row['tax'], 2),
                'shipping' => round($row['shipping'], 2)
            );
        }

        return $products_profit;
    }

    /**
     * Get profit by category
     *
     * @param array $date_range Date range
     * @return array Category profit data
     */
    public function get_profit_by_category($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        $query = "
            SELECT
                t.term_id,
                t.name as category_name,
                COUNT(DISTINCT oim_product.meta_value) as product_count,
                SUM(oim_qty.meta_value) as quantity,
                SUM(oim_total.meta_value) as revenue
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product
                ON oi.order_item_id = oim_product.order_item_id
                AND oim_product.meta_key = '_product_id'
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty
                ON oi.order_item_id = oim_qty.order_item_id
                AND oim_qty.meta_key = '_qty'
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total
                ON oi.order_item_id = oim_total.order_item_id
                AND oim_total.meta_key = '_line_total'
            INNER JOIN {$wpdb->term_relationships} tr
                ON oim_product.meta_value = tr.object_id
            INNER JOIN {$wpdb->term_taxonomy} tt
                ON tr.term_taxonomy_id = tt.term_taxonomy_id
                AND tt.taxonomy = 'product_cat'
            INNER JOIN {$wpdb->terms} t
                ON tt.term_id = t.term_id
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
            GROUP BY t.term_id
            ORDER BY revenue DESC
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, $start_date, $end_date), ARRAY_A);

        $categories_profit = array();

        foreach ($results as $row) {
            // Calculate COGS for category
            $cogs = $this->calculate_category_cogs($row['term_id'], $start_date, $end_date);
            $gross_profit = $row['revenue'] - $cogs;
            $margin = $row['revenue'] > 0 ? ($gross_profit / $row['revenue']) * 100 : 0;

            $categories_profit[] = array(
                'category_id' => $row['term_id'],
                'category_name' => $row['category_name'],
                'product_count' => intval($row['product_count']),
                'quantity' => intval($row['quantity']),
                'revenue' => round($row['revenue'], 2),
                'cogs' => round($cogs, 2),
                'gross_profit' => round($gross_profit, 2),
                'margin_percent' => round($margin, 2)
            );
        }

        return $categories_profit;
    }

    /**
     * Get profit margins
     *
     * @param array $date_range Date range
     * @return array Margin data
     */
    public function get_profit_margins($date_range) {
        $summary = $this->get_profit_summary($date_range);

        // Calculate additional margin metrics
        $operating_expenses = $summary['shipping_costs'] + $summary['gateway_fees'];
        $operating_margin = $summary['revenue'] > 0 ?
            (($summary['gross_profit'] - $operating_expenses) / $summary['revenue']) * 100 : 0;

        return array(
            'gross_margin' => $summary['gross_margin'],
            'net_margin' => $summary['net_margin'],
            'operating_margin' => round($operating_margin, 2),
            'revenue' => $summary['revenue'],
            'gross_profit' => $summary['gross_profit'],
            'net_profit' => $summary['net_profit']
        );
    }

    /**
     * Get most profitable products
     *
     * @param int $limit Number of products to return
     * @return array Most profitable products
     */
    public function get_most_profitable_products($limit = 10) {
        $date_range = array(
            'start' => date('Y-m-d', strtotime('-30 days')),
            'end' => date('Y-m-d')
        );

        $products = $this->get_profit_by_product($date_range);

        // Sort by net profit descending
        usort($products, function($a, $b) {
            return $b['net_profit'] <=> $a['net_profit'];
        });

        return array_slice($products, 0, $limit);
    }

    /**
     * Get least profitable products
     *
     * @param int $limit Number of products to return
     * @return array Least profitable products
     */
    public function get_least_profitable_products($limit = 10) {
        $date_range = array(
            'start' => date('Y-m-d', strtotime('-30 days')),
            'end' => date('Y-m-d')
        );

        $products = $this->get_profit_by_product($date_range);

        // Filter out products with positive profit and sort by net profit ascending
        $low_profit = array_filter($products, function($product) {
            return $product['net_profit'] <= 0 || $product['margin_percent'] < 10;
        });

        usort($low_profit, function($a, $b) {
            return $a['net_profit'] <=> $b['net_profit'];
        });

        return array_slice($low_profit, 0, $limit);
    }

    /**
     * Get profit trends
     *
     * @param array $date_range Date range
     * @param string $interval Interval (daily, weekly, monthly)
     * @return array Profit trend data
     */
    public function get_profit_trends($date_range, $interval = 'daily') {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Determine date format based on interval
        $date_format = '%Y-%m-%d';
        if ($interval === 'weekly') {
            $date_format = '%Y-%u';
        } elseif ($interval === 'monthly') {
            $date_format = '%Y-%m';
        }

        $query = "
            SELECT
                DATE_FORMAT(p.post_date, '$date_format') as period,
                COUNT(DISTINCT p.ID) as order_count,
                SUM(om_total.meta_value) as revenue
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} om_total
                ON p.ID = om_total.post_id
                AND om_total.meta_key = '_order_total'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
            GROUP BY period
            ORDER BY period
        ";

        $results = $wpdb->get_results(
            $wpdb->prepare($query, $start_date . ' 00:00:00', $end_date . ' 23:59:59'),
            ARRAY_A
        );

        $trends = array();

        foreach ($results as $row) {
            // Calculate COGS for period
            $period_start = $row['period'];
            $period_end = $row['period'];

            if ($interval === 'weekly') {
                list($year, $week) = explode('-', $row['period']);
                $dto = new DateTime();
                $dto->setISODate($year, $week);
                $period_start = $dto->format('Y-m-d');
                $dto->modify('+6 days');
                $period_end = $dto->format('Y-m-d');
            } elseif ($interval === 'monthly') {
                $period_start = $row['period'] . '-01';
                $period_end = date('Y-m-t', strtotime($period_start));
            }

            $cogs = $this->calculate_total_cogs($period_start . ' 00:00:00', $period_end . ' 23:59:59');
            $gross_profit = $row['revenue'] - $cogs;
            $margin = $row['revenue'] > 0 ? ($gross_profit / $row['revenue']) * 100 : 0;

            $trends[] = array(
                'period' => $row['period'],
                'period_label' => $this->format_period_label($row['period'], $interval),
                'order_count' => intval($row['order_count']),
                'revenue' => round($row['revenue'], 2),
                'cogs' => round($cogs, 2),
                'gross_profit' => round($gross_profit, 2),
                'margin_percent' => round($margin, 2)
            );
        }

        return $trends;
    }

    /**
     * Get break-even analysis
     *
     * @param array $date_range Date range
     * @return array Break-even analysis data
     */
    public function get_break_even_analysis($date_range) {
        $summary = $this->get_profit_summary($date_range);

        // Calculate fixed and variable costs
        $fixed_costs = $this->estimate_fixed_costs($date_range);
        $variable_costs = $summary['cogs'] + $summary['shipping_costs'];

        // Calculate contribution margin
        $contribution_margin = $summary['revenue'] - $variable_costs;
        $contribution_margin_ratio = $summary['revenue'] > 0 ?
            $contribution_margin / $summary['revenue'] : 0;

        // Calculate break-even point
        $break_even_revenue = $contribution_margin_ratio > 0 ?
            $fixed_costs / $contribution_margin_ratio : 0;

        // Calculate margin of safety
        $margin_of_safety = $summary['revenue'] - $break_even_revenue;
        $margin_of_safety_percent = $summary['revenue'] > 0 ?
            ($margin_of_safety / $summary['revenue']) * 100 : 0;

        return array(
            'fixed_costs' => round($fixed_costs, 2),
            'variable_costs' => round($variable_costs, 2),
            'total_costs' => round($fixed_costs + $variable_costs, 2),
            'contribution_margin' => round($contribution_margin, 2),
            'contribution_margin_ratio' => round($contribution_margin_ratio * 100, 2),
            'break_even_revenue' => round($break_even_revenue, 2),
            'current_revenue' => $summary['revenue'],
            'margin_of_safety' => round($margin_of_safety, 2),
            'margin_of_safety_percent' => round($margin_of_safety_percent, 2),
            'is_profitable' => $summary['revenue'] > $break_even_revenue
        );
    }

    /**
     * Calculate total revenue
     */
    private function calculate_total_revenue($start_date, $end_date) {
        global $wpdb;

        $revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_total'
        ", $start_date, $end_date));

        return floatval($revenue);
    }

    /**
     * Calculate total COGS
     */
    private function calculate_total_cogs($start_date, $end_date) {
        global $wpdb;

        $query = "
            SELECT
                oim_product.meta_value as product_id,
                oim_variation.meta_value as variation_id,
                SUM(oim_qty.meta_value) as quantity
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product
                ON oi.order_item_id = oim_product.order_item_id
                AND oim_product.meta_key = '_product_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_variation
                ON oi.order_item_id = oim_variation.order_item_id
                AND oim_variation.meta_key = '_variation_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty
                ON oi.order_item_id = oim_qty.order_item_id
                AND oim_qty.meta_key = '_qty'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
            GROUP BY oim_product.meta_value, oim_variation.meta_value
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, $start_date, $end_date), ARRAY_A);

        $total_cogs = 0;
        foreach ($results as $row) {
            $product_id = !empty($row['variation_id']) ? $row['variation_id'] : $row['product_id'];
            $cost_per_unit = $this->cost_manager->get_product_cost($product_id);
            $total_cogs += $cost_per_unit * $row['quantity'];
        }

        return $total_cogs;
    }

    /**
     * Calculate category COGS
     */
    private function calculate_category_cogs($category_id, $start_date, $end_date) {
        global $wpdb;

        $query = "
            SELECT
                oim_product.meta_value as product_id,
                SUM(oim_qty.meta_value) as quantity
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product
                ON oi.order_item_id = oim_product.order_item_id
                AND oim_product.meta_key = '_product_id'
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty
                ON oi.order_item_id = oim_qty.order_item_id
                AND oim_qty.meta_key = '_qty'
            INNER JOIN {$wpdb->term_relationships} tr
                ON oim_product.meta_value = tr.object_id
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
                AND tr.term_taxonomy_id = %d
            GROUP BY oim_product.meta_value
        ";

        $results = $wpdb->get_results(
            $wpdb->prepare($query, $start_date, $end_date, $category_id),
            ARRAY_A
        );

        $total_cogs = 0;
        foreach ($results as $row) {
            $cost_per_unit = $this->cost_manager->get_product_cost($row['product_id']);
            $total_cogs += $cost_per_unit * $row['quantity'];
        }

        return $total_cogs;
    }

    /**
     * Calculate shipping costs
     */
    private function calculate_shipping_costs($start_date, $end_date) {
        global $wpdb;

        $shipping = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_shipping'
        ", $start_date, $end_date));

        return floatval($shipping);
    }

    /**
     * Calculate gateway fees
     */
    private function calculate_gateway_fees($start_date, $end_date) {
        global $wpdb;

        $orders = $wpdb->get_results($wpdb->prepare("
            SELECT p.ID, pm.meta_value as payment_method, pm2.meta_value as order_total
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_payment_method'
            INNER JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_order_total'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
        ", $start_date, $end_date), ARRAY_A);

        $total_fees = 0;
        foreach ($orders as $order) {
            $fee = $this->cost_manager->calculate_gateway_fee(
                $order['payment_method'],
                floatval($order['order_total'])
            );
            $total_fees += $fee;
        }

        return $total_fees;
    }

    /**
     * Calculate taxes
     */
    private function calculate_taxes($start_date, $end_date) {
        global $wpdb;

        $taxes = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_tax'
        ", $start_date, $end_date));

        return floatval($taxes);
    }

    /**
     * Get product refunds
     */
    private function get_product_refunds($product_id, $start_date, $end_date) {
        global $wpdb;

        $refunds = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(oim.meta_value)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
                ON oi.order_item_id = oim.order_item_id
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim2
                ON oi.order_item_id = oim2.order_item_id
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
                AND oim.meta_key = '_refunded_item_total'
                AND oim2.meta_key = '_product_id'
                AND oim2.meta_value = %d
        ", $start_date, $end_date, $product_id));

        return abs(floatval($refunds));
    }

    /**
     * Estimate fixed costs
     */
    private function estimate_fixed_costs($date_range) {
        // This would typically come from settings or a configuration table
        // For now, returning a placeholder value
        $days = (strtotime($date_range['end']) - strtotime($date_range['start'])) / 86400 + 1;
        $daily_fixed_cost = get_option('wcar_daily_fixed_costs', 100);
        return $daily_fixed_cost * $days;
    }

    /**
     * Format period label
     */
    private function format_period_label($period, $interval) {
        if ($interval === 'daily') {
            return date('M j, Y', strtotime($period));
        } elseif ($interval === 'weekly') {
            list($year, $week) = explode('-', $period);
            $dto = new DateTime();
            $dto->setISODate($year, $week);
            return 'Week of ' . $dto->format('M j, Y');
        } elseif ($interval === 'monthly') {
            return date('F Y', strtotime($period . '-01'));
        }
        return $period;
    }
}