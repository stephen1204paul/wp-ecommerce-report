<?php
/**
 * Financial Reports Class
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Reports
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WCAR_Financial_Reports Class
 *
 * Handles comprehensive financial reporting and analytics
 */
class WCAR_Financial_Reports {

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
     * Get revenue breakdown
     *
     * @param array $date_range Date range
     * @return array Revenue breakdown data
     */
    public function get_revenue_breakdown($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get product revenue
        $product_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(oim.meta_value)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
                ON oi.order_item_id = oim.order_item_id
                AND oim.meta_key = '_line_total'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
        ", $start_date, $end_date));

        // Get shipping revenue
        $shipping_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(oim.meta_value)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
                ON oi.order_item_id = oim.order_item_id
                AND oim.meta_key = 'cost'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'shipping'
        ", $start_date, $end_date));

        // Get tax revenue
        $tax_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(pm.meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_tax'
        ", $start_date, $end_date));

        // Get fees
        $fees_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(oim.meta_value)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim
                ON oi.order_item_id = oim.order_item_id
                AND oim.meta_key = '_fee_amount'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'fee'
        ", $start_date, $end_date));

        // Get discounts
        $discounts = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(pm.meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_cart_discount'
        ", $start_date, $end_date));

        // Calculate total revenue
        $total_revenue = floatval($product_revenue) + floatval($shipping_revenue) +
                        floatval($tax_revenue) + floatval($fees_revenue) - floatval($discounts);

        return array(
            'product_revenue' => round(floatval($product_revenue), 2),
            'shipping_revenue' => round(floatval($shipping_revenue), 2),
            'tax_revenue' => round(floatval($tax_revenue), 2),
            'fees_revenue' => round(floatval($fees_revenue), 2),
            'discounts' => round(floatval($discounts), 2),
            'total_revenue' => round($total_revenue, 2),
            'breakdown_percentage' => array(
                'products' => $total_revenue > 0 ? round((floatval($product_revenue) / $total_revenue) * 100, 2) : 0,
                'shipping' => $total_revenue > 0 ? round((floatval($shipping_revenue) / $total_revenue) * 100, 2) : 0,
                'taxes' => $total_revenue > 0 ? round((floatval($tax_revenue) / $total_revenue) * 100, 2) : 0,
                'fees' => $total_revenue > 0 ? round((floatval($fees_revenue) / $total_revenue) * 100, 2) : 0
            ),
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get refund analysis
     *
     * @param array $date_range Date range
     * @return array Refund analysis data
     */
    public function get_refund_analysis($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get total refunds
        $total_refunds = $wpdb->get_results($wpdb->prepare("
            SELECT
                COUNT(DISTINCT p.ID) as refund_count,
                SUM(ABS(pm.meta_value)) as refund_amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_refund_amount'
        ", $start_date, $end_date), ARRAY_A);

        // Get total orders for refund rate calculation
        $total_orders = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(ID)
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
                AND post_status IN ('wc-completed', 'wc-processing', 'wc-refunded')
                AND post_date BETWEEN %s AND %s
        ", $start_date, $end_date));

        // Get total revenue for refund percentage
        $total_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_total'
        ", $start_date, $end_date));

        // Get refunds by reason (if tracked)
        $refunds_by_reason = $this->get_refunds_by_reason($start_date, $end_date);

        // Get refunds by product
        $refunds_by_product = $wpdb->get_results($wpdb->prepare("
            SELECT
                oim_name.meta_value as product_name,
                oim_product.meta_value as product_id,
                COUNT(DISTINCT p.post_parent) as refund_count,
                SUM(ABS(oim_amount.meta_value)) as refund_amount,
                SUM(oim_qty.meta_value) as refunded_qty
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON oi.order_id = p.ID
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_amount
                ON oi.order_item_id = oim_amount.order_item_id
                AND oim_amount.meta_key = '_refunded_item_total'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_product
                ON oi.order_item_id = oim_product.order_item_id
                AND oim_product.meta_key = '_product_id'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_name
                ON oi.order_item_id = oim_name.order_item_id
                AND oim_name.meta_key = '_name'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_qty
                ON oi.order_item_id = oim_qty.order_item_id
                AND oim_qty.meta_key = '_qty'
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'line_item'
                AND oim_amount.meta_value < 0
            GROUP BY oim_product.meta_value
            ORDER BY refund_amount DESC
            LIMIT 10
        ", $start_date, $end_date), ARRAY_A);

        // Calculate refund metrics
        $refund_count = isset($total_refunds[0]['refund_count']) ? intval($total_refunds[0]['refund_count']) : 0;
        $refund_amount = isset($total_refunds[0]['refund_amount']) ? floatval($total_refunds[0]['refund_amount']) : 0;
        $refund_rate = $total_orders > 0 ? ($refund_count / $total_orders) * 100 : 0;
        $refund_percentage = $total_revenue > 0 ? ($refund_amount / $total_revenue) * 100 : 0;

        // Get partial vs full refunds
        $refund_types = $this->analyze_refund_types($start_date, $end_date);

        return array(
            'total_refunds' => $refund_count,
            'refund_amount' => round($refund_amount, 2),
            'refund_rate' => round($refund_rate, 2),
            'refund_percentage' => round($refund_percentage, 2),
            'average_refund' => $refund_count > 0 ? round($refund_amount / $refund_count, 2) : 0,
            'refunds_by_reason' => $refunds_by_reason,
            'refunds_by_product' => array_map(function($item) {
                return array(
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'] ?: 'Product #' . $item['product_id'],
                    'refund_count' => intval($item['refund_count']),
                    'refund_amount' => round(floatval($item['refund_amount']), 2),
                    'refunded_qty' => intval($item['refunded_qty'])
                );
            }, $refunds_by_product),
            'refund_types' => $refund_types,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get gateway fees
     *
     * @param array $date_range Date range
     * @return array Gateway fees data
     */
    public function get_gateway_fees($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get orders by payment method
        $orders = $wpdb->get_results($wpdb->prepare("
            SELECT
                pm.meta_value as payment_method,
                pm_title.meta_value as payment_method_title,
                COUNT(p.ID) as order_count,
                SUM(pm_total.meta_value) as total_amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_payment_method'
            LEFT JOIN {$wpdb->postmeta} pm_title ON p.ID = pm_title.post_id AND pm_title.meta_key = '_payment_method_title'
            INNER JOIN {$wpdb->postmeta} pm_total ON p.ID = pm_total.post_id AND pm_total.meta_key = '_order_total'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
            GROUP BY pm.meta_value
        ", $start_date, $end_date), ARRAY_A);

        $gateway_fees = array();
        $total_fees = 0;
        $total_volume = 0;

        foreach ($orders as $gateway) {
            $method = $gateway['payment_method'];
            $amount = floatval($gateway['total_amount']);
            $fees = $this->calculate_gateway_fees_total($method, $amount, intval($gateway['order_count']));

            $gateway_fees[] = array(
                'payment_method' => $method,
                'payment_method_title' => $gateway['payment_method_title'] ?: ucfirst($method),
                'order_count' => intval($gateway['order_count']),
                'total_amount' => round($amount, 2),
                'total_fees' => round($fees, 2),
                'effective_rate' => $amount > 0 ? round(($fees / $amount) * 100, 3) : 0
            );

            $total_fees += $fees;
            $total_volume += $amount;
        }

        // Sort by fees descending
        usort($gateway_fees, function($a, $b) {
            return $b['total_fees'] <=> $a['total_fees'];
        });

        return array(
            'gateway_fees' => $gateway_fees,
            'total_fees' => round($total_fees, 2),
            'total_volume' => round($total_volume, 2),
            'average_rate' => $total_volume > 0 ? round(($total_fees / $total_volume) * 100, 3) : 0,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get tax collected
     *
     * @param array $date_range Date range
     * @return array Tax collection data
     */
    public function get_tax_collected($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get total tax
        $total_tax = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_tax'
        ", $start_date, $end_date));

        // Get shipping tax
        $shipping_tax = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_shipping_tax'
        ", $start_date, $end_date));

        // Get tax by jurisdiction (rate)
        $tax_by_rate = $wpdb->get_results($wpdb->prepare("
            SELECT
                oim_label.meta_value as tax_label,
                oim_code.meta_value as tax_code,
                COUNT(DISTINCT oi.order_id) as order_count,
                SUM(oim_amount.meta_value) as tax_amount,
                SUM(oim_shipping.meta_value) as shipping_tax
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_label
                ON oi.order_item_id = oim_label.order_item_id
                AND oim_label.meta_key = 'label'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_code
                ON oi.order_item_id = oim_code.order_item_id
                AND oim_code.meta_key = 'rate_code'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_amount
                ON oi.order_item_id = oim_amount.order_item_id
                AND oim_amount.meta_key = 'tax_amount'
            LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_shipping
                ON oi.order_item_id = oim_shipping.order_item_id
                AND oim_shipping.meta_key = 'shipping_tax_amount'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND oi.order_item_type = 'tax'
            GROUP BY oim_code.meta_value
            ORDER BY tax_amount DESC
        ", $start_date, $end_date), ARRAY_A);

        // Get tax by country
        $tax_by_country = $wpdb->get_results($wpdb->prepare("
            SELECT
                pm_country.meta_value as country,
                COUNT(DISTINCT p.ID) as order_count,
                SUM(pm_tax.meta_value) as tax_amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_tax ON p.ID = pm_tax.post_id AND pm_tax.meta_key = '_order_tax'
            LEFT JOIN {$wpdb->postmeta} pm_country ON p.ID = pm_country.post_id AND pm_country.meta_key = '_billing_country'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm_tax.meta_value > 0
            GROUP BY pm_country.meta_value
            ORDER BY tax_amount DESC
        ", $start_date, $end_date), ARRAY_A);

        // Format country names
        $countries = WC()->countries->get_countries();
        foreach ($tax_by_country as &$row) {
            $row['country_name'] = isset($countries[$row['country']]) ?
                $countries[$row['country']] : $row['country'];
            $row['tax_amount'] = round(floatval($row['tax_amount']), 2);
            $row['order_count'] = intval($row['order_count']);
        }

        return array(
            'total_tax' => round(floatval($total_tax), 2),
            'shipping_tax' => round(floatval($shipping_tax), 2),
            'product_tax' => round(floatval($total_tax) - floatval($shipping_tax), 2),
            'tax_by_rate' => array_map(function($item) {
                return array(
                    'tax_label' => $item['tax_label'] ?: 'Tax',
                    'tax_code' => $item['tax_code'],
                    'order_count' => intval($item['order_count']),
                    'tax_amount' => round(floatval($item['tax_amount']), 2),
                    'shipping_tax' => round(floatval($item['shipping_tax']), 2),
                    'total_tax' => round(floatval($item['tax_amount']) + floatval($item['shipping_tax']), 2)
                );
            }, $tax_by_rate),
            'tax_by_country' => $tax_by_country,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get net revenue
     *
     * @param array $date_range Date range
     * @return array Net revenue data
     */
    public function get_net_revenue($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get gross revenue
        $gross_revenue = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(meta_value)
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_total'
        ", $start_date, $end_date));

        // Get refunds
        $refunds = $wpdb->get_var($wpdb->prepare("
            SELECT SUM(ABS(pm.meta_value))
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_refund_amount'
        ", $start_date, $end_date));

        // Calculate gateway fees
        $gateway_fees = $this->get_gateway_fees($date_range);

        // Get COGS
        $profit_reports = new WCAR_Profit_Reports();
        $profit_summary = $profit_reports->get_profit_summary($date_range);

        // Calculate net revenue
        $net_revenue = floatval($gross_revenue) - floatval($refunds) -
                      $gateway_fees['total_fees'] - $profit_summary['cogs'];

        // Get daily net revenue trend
        $daily_trend = $wpdb->get_results($wpdb->prepare("
            SELECT
                DATE(p.post_date) as date,
                SUM(pm.meta_value) as revenue
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_total'
            GROUP BY DATE(p.post_date)
            ORDER BY date
        ", $start_date, $end_date), ARRAY_A);

        // Calculate daily net revenue
        foreach ($daily_trend as &$day) {
            // Get daily refunds
            $daily_refunds = $wpdb->get_var($wpdb->prepare("
                SELECT SUM(ABS(pm.meta_value))
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                WHERE p.post_type = 'shop_order_refund'
                    AND DATE(p.post_date) = %s
                    AND pm.meta_key = '_refund_amount'
            ", $day['date']));

            $day['gross_revenue'] = round(floatval($day['revenue']), 2);
            $day['refunds'] = round(floatval($daily_refunds), 2);
            $day['net_revenue'] = round($day['gross_revenue'] - $day['refunds'], 2);
            unset($day['revenue']);
        }

        return array(
            'gross_revenue' => round(floatval($gross_revenue), 2),
            'refunds' => round(floatval($refunds), 2),
            'gateway_fees' => round($gateway_fees['total_fees'], 2),
            'cogs' => round($profit_summary['cogs'], 2),
            'taxes' => round($profit_summary['taxes'], 2),
            'net_revenue' => round($net_revenue, 2),
            'net_margin' => floatval($gross_revenue) > 0 ?
                round(($net_revenue / floatval($gross_revenue)) * 100, 2) : 0,
            'daily_trend' => $daily_trend,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get payment status summary
     *
     * @param array $date_range Date range
     * @return array Payment status data
     */
    public function get_payment_status_summary($date_range) {
        global $wpdb;

        $start_date = $date_range['start'] . ' 00:00:00';
        $end_date = $date_range['end'] . ' 23:59:59';

        // Get orders by status
        $statuses = $wpdb->get_results($wpdb->prepare("
            SELECT
                p.post_status as status,
                COUNT(p.ID) as order_count,
                SUM(pm.meta_value) as total_amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
            WHERE p.post_type = 'shop_order'
                AND p.post_date BETWEEN %s AND %s
            GROUP BY p.post_status
        ", $start_date, $end_date), ARRAY_A);

        $status_summary = array();
        $total_orders = 0;
        $total_amount = 0;

        // Define status categories
        $paid_statuses = array('wc-completed', 'wc-processing');
        $pending_statuses = array('wc-pending', 'wc-on-hold');
        $failed_statuses = array('wc-failed', 'wc-cancelled');

        $paid = array('count' => 0, 'amount' => 0);
        $pending = array('count' => 0, 'amount' => 0);
        $failed = array('count' => 0, 'amount' => 0);
        $other = array('count' => 0, 'amount' => 0);

        foreach ($statuses as $status) {
            $status_name = str_replace('wc-', '', $status['status']);
            $count = intval($status['order_count']);
            $amount = floatval($status['total_amount']);

            $total_orders += $count;
            $total_amount += $amount;

            if (in_array($status['status'], $paid_statuses)) {
                $paid['count'] += $count;
                $paid['amount'] += $amount;
            } elseif (in_array($status['status'], $pending_statuses)) {
                $pending['count'] += $count;
                $pending['amount'] += $amount;
            } elseif (in_array($status['status'], $failed_statuses)) {
                $failed['count'] += $count;
                $failed['amount'] += $amount;
            } else {
                $other['count'] += $count;
                $other['amount'] += $amount;
            }

            $status_summary[] = array(
                'status' => $status_name,
                'status_label' => ucfirst($status_name),
                'order_count' => $count,
                'total_amount' => round($amount, 2),
                'percentage' => 0 // Will calculate after total
            );
        }

        // Calculate percentages
        foreach ($status_summary as &$item) {
            $item['percentage'] = $total_orders > 0 ?
                round(($item['order_count'] / $total_orders) * 100, 2) : 0;
        }

        // Get average days to payment
        $avg_days_to_payment = $this->calculate_avg_days_to_payment($start_date, $end_date);

        return array(
            'status_breakdown' => $status_summary,
            'summary' => array(
                'paid' => array(
                    'count' => $paid['count'],
                    'amount' => round($paid['amount'], 2),
                    'percentage' => $total_orders > 0 ?
                        round(($paid['count'] / $total_orders) * 100, 2) : 0
                ),
                'pending' => array(
                    'count' => $pending['count'],
                    'amount' => round($pending['amount'], 2),
                    'percentage' => $total_orders > 0 ?
                        round(($pending['count'] / $total_orders) * 100, 2) : 0
                ),
                'failed' => array(
                    'count' => $failed['count'],
                    'amount' => round($failed['amount'], 2),
                    'percentage' => $total_orders > 0 ?
                        round(($failed['count'] / $total_orders) * 100, 2) : 0
                ),
                'other' => array(
                    'count' => $other['count'],
                    'amount' => round($other['amount'], 2),
                    'percentage' => $total_orders > 0 ?
                        round(($other['count'] / $total_orders) * 100, 2) : 0
                )
            ),
            'total_orders' => $total_orders,
            'total_amount' => round($total_amount, 2),
            'avg_days_to_payment' => $avg_days_to_payment,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get cash flow data
     *
     * @param array $date_range Date range
     * @return array Cash flow visualization data
     */
    public function get_cash_flow($date_range) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Calculate interval based on date range
        $days_diff = (strtotime($end_date) - strtotime($start_date)) / 86400;
        $interval = $days_diff <= 31 ? 'daily' : ($days_diff <= 365 ? 'weekly' : 'monthly');

        $date_format = '%Y-%m-%d';
        if ($interval === 'weekly') {
            $date_format = '%Y-%u';
        } elseif ($interval === 'monthly') {
            $date_format = '%Y-%m';
        }

        // Get inflows (revenue)
        $inflows = $wpdb->get_results($wpdb->prepare("
            SELECT
                DATE_FORMAT(p.post_date, '$date_format') as period,
                SUM(pm.meta_value) as amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_order_total'
            GROUP BY period
            ORDER BY period
        ", $start_date . ' 00:00:00', $end_date . ' 23:59:59'), ARRAY_A);

        // Get outflows (refunds)
        $outflows = $wpdb->get_results($wpdb->prepare("
            SELECT
                DATE_FORMAT(p.post_date, '$date_format') as period,
                SUM(ABS(pm.meta_value)) as amount
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_key = '_refund_amount'
            GROUP BY period
            ORDER BY period
        ", $start_date . ' 00:00:00', $end_date . ' 23:59:59'), ARRAY_A);

        // Merge inflows and outflows
        $cash_flow = array();
        $running_balance = 0;

        // Create period array
        $periods = array();
        foreach ($inflows as $inflow) {
            $periods[$inflow['period']] = array(
                'inflow' => floatval($inflow['amount']),
                'outflow' => 0
            );
        }

        foreach ($outflows as $outflow) {
            if (!isset($periods[$outflow['period']])) {
                $periods[$outflow['period']] = array(
                    'inflow' => 0,
                    'outflow' => 0
                );
            }
            $periods[$outflow['period']]['outflow'] = floatval($outflow['amount']);
        }

        // Sort periods
        ksort($periods);

        // Calculate net cash flow and running balance
        foreach ($periods as $period => $data) {
            $net_flow = $data['inflow'] - $data['outflow'];
            $running_balance += $net_flow;

            $cash_flow[] = array(
                'period' => $period,
                'period_label' => $this->format_cash_flow_period($period, $interval),
                'inflow' => round($data['inflow'], 2),
                'outflow' => round($data['outflow'], 2),
                'net_flow' => round($net_flow, 2),
                'running_balance' => round($running_balance, 2)
            );
        }

        // Calculate summary metrics
        $total_inflow = array_sum(array_column($cash_flow, 'inflow'));
        $total_outflow = array_sum(array_column($cash_flow, 'outflow'));
        $net_cash_flow = $total_inflow - $total_outflow;

        return array(
            'cash_flow' => $cash_flow,
            'summary' => array(
                'total_inflow' => round($total_inflow, 2),
                'total_outflow' => round($total_outflow, 2),
                'net_cash_flow' => round($net_cash_flow, 2),
                'final_balance' => round($running_balance, 2),
                'average_daily_flow' => round($net_cash_flow / max($days_diff, 1), 2)
            ),
            'interval' => $interval,
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => get_woocommerce_currency_symbol()
        );
    }

    /**
     * Get refunds by reason
     */
    private function get_refunds_by_reason($start_date, $end_date) {
        global $wpdb;

        // Check if reason is tracked (might be in order notes or custom meta)
        $reasons = $wpdb->get_results($wpdb->prepare("
            SELECT
                pm.meta_value as reason,
                COUNT(DISTINCT p.ID) as count,
                SUM(ABS(pm_amount.meta_value)) as amount
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_refund_reason'
            INNER JOIN {$wpdb->postmeta} pm_amount ON p.ID = pm_amount.post_id AND pm_amount.meta_key = '_refund_amount'
            WHERE p.post_type = 'shop_order_refund'
                AND p.post_date BETWEEN %s AND %s
            GROUP BY pm.meta_value
        ", $start_date, $end_date), ARRAY_A);

        if (empty($reasons) || (count($reasons) === 1 && empty($reasons[0]['reason']))) {
            // Try to extract from order notes
            $reasons = array(
                array('reason' => 'Product Issue', 'count' => 0, 'amount' => 0),
                array('reason' => 'Shipping Issue', 'count' => 0, 'amount' => 0),
                array('reason' => 'Customer Request', 'count' => 0, 'amount' => 0),
                array('reason' => 'Other', 'count' => 0, 'amount' => 0)
            );
        }

        return array_map(function($item) {
            return array(
                'reason' => $item['reason'] ?: 'Not Specified',
                'count' => intval($item['count']),
                'amount' => round(floatval($item['amount']), 2)
            );
        }, $reasons);
    }

    /**
     * Analyze refund types
     */
    private function analyze_refund_types($start_date, $end_date) {
        global $wpdb;

        // Get full vs partial refunds
        $refund_orders = $wpdb->get_results($wpdb->prepare("
            SELECT
                r.ID as refund_id,
                r.post_parent as order_id,
                ABS(rm.meta_value) as refund_amount,
                om.meta_value as order_total
            FROM {$wpdb->posts} r
            INNER JOIN {$wpdb->postmeta} rm ON r.ID = rm.post_id AND rm.meta_key = '_refund_amount'
            INNER JOIN {$wpdb->postmeta} om ON r.post_parent = om.post_id AND om.meta_key = '_order_total'
            WHERE r.post_type = 'shop_order_refund'
                AND r.post_date BETWEEN %s AND %s
        ", $start_date, $end_date), ARRAY_A);

        $full_refunds = 0;
        $partial_refunds = 0;
        $full_amount = 0;
        $partial_amount = 0;

        foreach ($refund_orders as $refund) {
            $refund_amount = floatval($refund['refund_amount']);
            $order_total = floatval($refund['order_total']);

            if ($refund_amount >= $order_total * 0.95) { // Consider 95%+ as full refund
                $full_refunds++;
                $full_amount += $refund_amount;
            } else {
                $partial_refunds++;
                $partial_amount += $refund_amount;
            }
        }

        return array(
            'full_refunds' => array(
                'count' => $full_refunds,
                'amount' => round($full_amount, 2)
            ),
            'partial_refunds' => array(
                'count' => $partial_refunds,
                'amount' => round($partial_amount, 2)
            )
        );
    }

    /**
     * Calculate gateway fees total
     */
    private function calculate_gateway_fees_total($method, $amount, $count) {
        $settings = get_option('wcar_gateway_fees', array());

        if (!isset($settings[$method])) {
            // Default fees if not configured
            $default_fees = array(
                'stripe' => array('percentage' => 2.9, 'fixed' => 0.30),
                'paypal' => array('percentage' => 2.9, 'fixed' => 0.30),
                'square' => array('percentage' => 2.6, 'fixed' => 0.10),
                'cod' => array('percentage' => 0, 'fixed' => 0),
                'bacs' => array('percentage' => 0, 'fixed' => 0),
                'cheque' => array('percentage' => 0, 'fixed' => 0)
            );

            $fee_config = isset($default_fees[$method]) ? $default_fees[$method] : array('percentage' => 0, 'fixed' => 0);
        } else {
            $fee_config = $settings[$method];
        }

        $percentage_fee = ($amount * $fee_config['percentage']) / 100;
        $fixed_fee = $count * $fee_config['fixed'];

        return $percentage_fee + $fixed_fee;
    }

    /**
     * Calculate average days to payment
     */
    private function calculate_avg_days_to_payment($start_date, $end_date) {
        global $wpdb;

        $orders = $wpdb->get_results($wpdb->prepare("
            SELECT
                p.ID,
                p.post_date as order_date,
                pm.meta_value as paid_date
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_paid_date'
            WHERE p.post_type = 'shop_order'
                AND p.post_status IN ('wc-completed', 'wc-processing')
                AND p.post_date BETWEEN %s AND %s
                AND pm.meta_value IS NOT NULL
        ", $start_date, $end_date), ARRAY_A);

        if (empty($orders)) {
            return 0;
        }

        $total_days = 0;
        $count = 0;

        foreach ($orders as $order) {
            $order_time = strtotime($order['order_date']);
            $paid_time = is_numeric($order['paid_date']) ? $order['paid_date'] : strtotime($order['paid_date']);

            if ($paid_time && $order_time) {
                $days = ($paid_time - $order_time) / 86400;
                $total_days += max(0, $days);
                $count++;
            }
        }

        return $count > 0 ? round($total_days / $count, 1) : 0;
    }

    /**
     * Format cash flow period label
     */
    private function format_cash_flow_period($period, $interval) {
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