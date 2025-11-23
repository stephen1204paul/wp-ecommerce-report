<?php
/**
 * Cost Manager Class
 *
 * @package WooCommerce_Advanced_Reporting
 * @subpackage Core
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WCAR_Cost_Manager Class
 *
 * Manages product costs, COGS, and gateway fees
 */
class WCAR_Cost_Manager {

    /**
     * Meta key for product cost
     */
    const COST_META_KEY = '_wcar_product_cost';

    /**
     * Meta key for gateway fees configuration
     */
    const GATEWAY_FEES_OPTION = 'wcar_gateway_fees';

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Add cost field to product edit page
        add_action('woocommerce_product_options_general_product_data', array($this, 'add_cost_field'));
        add_action('woocommerce_process_product_meta', array($this, 'save_cost_field'));

        // Add cost field for variations
        add_action('woocommerce_variation_options_pricing', array($this, 'add_variation_cost_field'), 10, 3);
        add_action('woocommerce_save_product_variation', array($this, 'save_variation_cost_field'), 10, 2);

        // AJAX handlers
        add_action('wp_ajax_wcar_update_product_cost', array($this, 'ajax_update_product_cost'));
        add_action('wp_ajax_wcar_import_costs', array($this, 'ajax_import_costs'));
        add_action('wp_ajax_wcar_export_costs', array($this, 'ajax_export_costs'));
    }

    /**
     * Get product cost
     *
     * @param int $product_id Product or variation ID
     * @return float Product cost
     */
    public function get_product_cost($product_id) {
        if (!$product_id) {
            return 0;
        }

        // Check if it's a variation
        $product = wc_get_product($product_id);
        if (!$product) {
            return 0;
        }

        // Get cost from meta
        $cost = get_post_meta($product_id, self::COST_META_KEY, true);

        // If variation and no cost set, try parent product
        if (empty($cost) && $product->is_type('variation')) {
            $parent_id = $product->get_parent_id();
            $cost = get_post_meta($parent_id, self::COST_META_KEY, true);
        }

        // If still no cost, try to calculate based on price and default margin
        if (empty($cost)) {
            $cost = $this->estimate_cost_from_price($product);
        }

        return floatval($cost);
    }

    /**
     * Set product cost
     *
     * @param int $product_id Product ID
     * @param float $cost Cost value
     * @return bool Success
     */
    public function set_product_cost($product_id, $cost) {
        if (!$product_id || !is_numeric($cost)) {
            return false;
        }

        return update_post_meta($product_id, self::COST_META_KEY, floatval($cost));
    }

    /**
     * Bulk update costs
     *
     * @param array $data Array of product_id => cost pairs
     * @return array Results
     */
    public function bulk_update_costs($data) {
        $results = array(
            'updated' => 0,
            'failed' => 0,
            'errors' => array()
        );

        foreach ($data as $product_id => $cost) {
            if ($this->set_product_cost($product_id, $cost)) {
                $results['updated']++;
            } else {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    __('Failed to update cost for product ID %d', 'wc-advanced-reporting'),
                    $product_id
                );
            }
        }

        return $results;
    }

    /**
     * Import costs from CSV
     *
     * @param string $file CSV file path
     * @return array Import results
     */
    public function import_costs_from_csv($file) {
        $results = array(
            'imported' => 0,
            'skipped' => 0,
            'errors' => array()
        );

        if (!file_exists($file) || !is_readable($file)) {
            $results['errors'][] = __('File not found or not readable', 'wc-advanced-reporting');
            return $results;
        }

        $handle = fopen($file, 'r');
        if (!$handle) {
            $results['errors'][] = __('Could not open file', 'wc-advanced-reporting');
            return $results;
        }

        // Skip header row
        $header = fgetcsv($handle);

        // Validate header
        $expected_headers = array('sku', 'product_id', 'product_name', 'cost');
        $header_lower = array_map('strtolower', $header);

        $sku_index = array_search('sku', $header_lower);
        $id_index = array_search('product_id', $header_lower);
        $cost_index = array_search('cost', $header_lower);

        if ($cost_index === false || ($sku_index === false && $id_index === false)) {
            fclose($handle);
            $results['errors'][] = __('Invalid CSV format. Required columns: SKU or Product_ID, and Cost', 'wc-advanced-reporting');
            return $results;
        }

        // Process rows
        while (($row = fgetcsv($handle)) !== false) {
            $product_id = null;

            // Try to find product by ID first
            if ($id_index !== false && !empty($row[$id_index])) {
                $product_id = intval($row[$id_index]);
                if (!wc_get_product($product_id)) {
                    $product_id = null;
                }
            }

            // Try to find by SKU if ID not found
            if (!$product_id && $sku_index !== false && !empty($row[$sku_index])) {
                $product_id = wc_get_product_id_by_sku($row[$sku_index]);
            }

            if (!$product_id) {
                $results['skipped']++;
                continue;
            }

            $cost = floatval($row[$cost_index]);
            if ($this->set_product_cost($product_id, $cost)) {
                $results['imported']++;
            } else {
                $results['errors'][] = sprintf(
                    __('Failed to import cost for product ID %d', 'wc-advanced-reporting'),
                    $product_id
                );
            }
        }

        fclose($handle);
        return $results;
    }

    /**
     * Export costs to CSV
     *
     * @return string CSV content
     */
    public function export_costs_to_csv() {
        global $wpdb;

        // Get all products with costs
        $products = $wpdb->get_results("
            SELECT
                p.ID,
                p.post_title,
                pm_sku.meta_value as sku,
                pm_cost.meta_value as cost,
                pm_price.meta_value as price
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm_sku ON p.ID = pm_sku.post_id AND pm_sku.meta_key = '_sku'
            LEFT JOIN {$wpdb->postmeta} pm_cost ON p.ID = pm_cost.post_id AND pm_cost.meta_key = '" . self::COST_META_KEY . "'
            LEFT JOIN {$wpdb->postmeta} pm_price ON p.ID = pm_price.post_id AND pm_price.meta_key = '_price'
            WHERE p.post_type IN ('product', 'product_variation')
                AND p.post_status = 'publish'
            ORDER BY p.ID
        ", ARRAY_A);

        // Create CSV content
        $csv = array();
        $csv[] = array('Product_ID', 'SKU', 'Product_Name', 'Cost', 'Price', 'Margin_%');

        foreach ($products as $product) {
            $cost = floatval($product['cost']);
            $price = floatval($product['price']);
            $margin = $price > 0 ? round((($price - $cost) / $price) * 100, 2) : 0;

            $csv[] = array(
                $product['ID'],
                $product['sku'] ?: '',
                $product['post_title'],
                $cost,
                $price,
                $margin
            );
        }

        // Convert to CSV string
        $output = '';
        foreach ($csv as $row) {
            $output .= $this->array_to_csv_line($row) . "\n";
        }

        return $output;
    }

    /**
     * Calculate gateway fee for an order
     *
     * @param string $payment_method Payment method
     * @param float $order_total Order total
     * @return float Gateway fee
     */
    public function calculate_gateway_fee($payment_method, $order_total) {
        $fees = get_option(self::GATEWAY_FEES_OPTION, array());

        if (!isset($fees[$payment_method])) {
            // Default fees for common gateways
            $default_fees = $this->get_default_gateway_fees();
            if (isset($default_fees[$payment_method])) {
                $fee_config = $default_fees[$payment_method];
            } else {
                return 0;
            }
        } else {
            $fee_config = $fees[$payment_method];
        }

        $percentage = isset($fee_config['percentage']) ? floatval($fee_config['percentage']) : 0;
        $fixed = isset($fee_config['fixed']) ? floatval($fee_config['fixed']) : 0;

        $fee = ($order_total * $percentage / 100) + $fixed;

        return round($fee, 2);
    }

    /**
     * Get gateway fees configuration
     *
     * @return array Gateway fees
     */
    public function get_gateway_fees_config() {
        $saved_fees = get_option(self::GATEWAY_FEES_OPTION, array());
        $default_fees = $this->get_default_gateway_fees();

        // Merge with defaults
        $gateways = WC()->payment_gateways()->get_available_payment_gateways();
        $fees_config = array();

        foreach ($gateways as $gateway) {
            $id = $gateway->id;
            $title = $gateway->get_title();

            if (isset($saved_fees[$id])) {
                $fees_config[$id] = array_merge(
                    array('title' => $title),
                    $saved_fees[$id]
                );
            } elseif (isset($default_fees[$id])) {
                $fees_config[$id] = array_merge(
                    array('title' => $title),
                    $default_fees[$id]
                );
            } else {
                $fees_config[$id] = array(
                    'title' => $title,
                    'percentage' => 0,
                    'fixed' => 0
                );
            }
        }

        return $fees_config;
    }

    /**
     * Update gateway fees configuration
     *
     * @param array $fees Gateway fees data
     * @return bool Success
     */
    public function update_gateway_fees($fees) {
        $sanitized = array();

        foreach ($fees as $gateway => $config) {
            $sanitized[$gateway] = array(
                'percentage' => isset($config['percentage']) ? floatval($config['percentage']) : 0,
                'fixed' => isset($config['fixed']) ? floatval($config['fixed']) : 0
            );
        }

        return update_option(self::GATEWAY_FEES_OPTION, $sanitized);
    }

    /**
     * Calculate cost for variable product
     *
     * @param int $product_id Variable product ID
     * @return float Average cost of variations
     */
    public function calculate_variable_product_cost($product_id) {
        $product = wc_get_product($product_id);

        if (!$product || !$product->is_type('variable')) {
            return $this->get_product_cost($product_id);
        }

        $variations = $product->get_available_variations();
        $total_cost = 0;
        $count = 0;

        foreach ($variations as $variation) {
            $variation_cost = $this->get_product_cost($variation['variation_id']);
            if ($variation_cost > 0) {
                $total_cost += $variation_cost;
                $count++;
            }
        }

        return $count > 0 ? round($total_cost / $count, 2) : 0;
    }

    /**
     * Get shipping cost allocation for an order
     *
     * @param int $order_id Order ID
     * @param string $method Allocation method (proportional, equal, weight)
     * @return array Shipping costs allocated to products
     */
    public function allocate_shipping_costs($order_id, $method = 'proportional') {
        $order = wc_get_order($order_id);
        if (!$order) {
            return array();
        }

        $shipping_total = $order->get_shipping_total();
        $items = $order->get_items();
        $allocations = array();

        if ($shipping_total <= 0 || empty($items)) {
            return array();
        }

        switch ($method) {
            case 'equal':
                // Divide equally among items
                $per_item = $shipping_total / count($items);
                foreach ($items as $item_id => $item) {
                    $allocations[$item_id] = round($per_item * $item->get_quantity(), 2);
                }
                break;

            case 'weight':
                // Allocate by weight
                $total_weight = 0;
                foreach ($items as $item) {
                    $product = $item->get_product();
                    if ($product) {
                        $total_weight += $product->get_weight() * $item->get_quantity();
                    }
                }

                if ($total_weight > 0) {
                    foreach ($items as $item_id => $item) {
                        $product = $item->get_product();
                        if ($product) {
                            $item_weight = $product->get_weight() * $item->get_quantity();
                            $allocations[$item_id] = round(($item_weight / $total_weight) * $shipping_total, 2);
                        } else {
                            $allocations[$item_id] = 0;
                        }
                    }
                }
                break;

            case 'proportional':
            default:
                // Allocate proportionally to item value
                $order_subtotal = $order->get_subtotal();
                if ($order_subtotal > 0) {
                    foreach ($items as $item_id => $item) {
                        $item_total = $item->get_subtotal();
                        $allocations[$item_id] = round(($item_total / $order_subtotal) * $shipping_total, 2);
                    }
                }
                break;
        }

        return $allocations;
    }

    /**
     * Add cost field to product general tab
     */
    public function add_cost_field() {
        global $post;

        echo '<div class="options_group">';

        woocommerce_wp_text_input(array(
            'id' => self::COST_META_KEY,
            'label' => __('Cost of Goods Sold (COGS)', 'wc-advanced-reporting'),
            'placeholder' => '',
            'desc_tip' => true,
            'description' => __('Enter the cost per unit for this product. Used for profit calculations.', 'wc-advanced-reporting'),
            'type' => 'number',
            'custom_attributes' => array(
                'step' => '0.01',
                'min' => '0'
            )
        ));

        // Show margin calculation
        $product = wc_get_product($post->ID);
        if ($product) {
            $price = $product->get_price();
            $cost = $this->get_product_cost($post->ID);
            if ($price > 0 && $cost > 0) {
                $margin = (($price - $cost) / $price) * 100;
                echo '<p class="form-field"><label>' . __('Profit Margin', 'wc-advanced-reporting') . '</label>';
                echo '<span class="wcar-margin-display" style="color: ' . ($margin < 20 ? 'red' : 'green') . ';">';
                echo sprintf(__('%s%% margin', 'wc-advanced-reporting'), round($margin, 2));
                echo '</span></p>';
            }
        }

        echo '</div>';
    }

    /**
     * Save cost field
     */
    public function save_cost_field($post_id) {
        if (isset($_POST[self::COST_META_KEY])) {
            $cost = sanitize_text_field($_POST[self::COST_META_KEY]);
            update_post_meta($post_id, self::COST_META_KEY, $cost);
        }
    }

    /**
     * Add variation cost field
     */
    public function add_variation_cost_field($loop, $variation_data, $variation) {
        woocommerce_wp_text_input(array(
            'id' => self::COST_META_KEY . '[' . $variation->ID . ']',
            'label' => __('Cost (COGS)', 'wc-advanced-reporting'),
            'desc_tip' => true,
            'description' => __('Cost per unit for this variation', 'wc-advanced-reporting'),
            'value' => get_post_meta($variation->ID, self::COST_META_KEY, true),
            'type' => 'number',
            'custom_attributes' => array(
                'step' => '0.01',
                'min' => '0'
            ),
            'wrapper_class' => 'form-row form-row-first'
        ));
    }

    /**
     * Save variation cost field
     */
    public function save_variation_cost_field($variation_id, $i) {
        if (isset($_POST[self::COST_META_KEY][$variation_id])) {
            $cost = sanitize_text_field($_POST[self::COST_META_KEY][$variation_id]);
            update_post_meta($variation_id, self::COST_META_KEY, $cost);
        }
    }

    /**
     * AJAX handler for updating product cost
     */
    public function ajax_update_product_cost() {
        check_ajax_referer('wcar_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Unauthorized', 'wc-advanced-reporting'));
        }

        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
        $cost = isset($_POST['cost']) ? floatval($_POST['cost']) : 0;

        if (!$product_id) {
            wp_send_json_error(__('Invalid product ID', 'wc-advanced-reporting'));
        }

        if ($this->set_product_cost($product_id, $cost)) {
            // Calculate new margin
            $product = wc_get_product($product_id);
            $price = $product ? $product->get_price() : 0;
            $margin = $price > 0 ? (($price - $cost) / $price) * 100 : 0;

            wp_send_json_success(array(
                'message' => __('Cost updated successfully', 'wc-advanced-reporting'),
                'margin' => round($margin, 2)
            ));
        } else {
            wp_send_json_error(__('Failed to update cost', 'wc-advanced-reporting'));
        }
    }

    /**
     * AJAX handler for importing costs
     */
    public function ajax_import_costs() {
        check_ajax_referer('wcar_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Unauthorized', 'wc-advanced-reporting'));
        }

        if (!isset($_FILES['csv_file'])) {
            wp_send_json_error(__('No file uploaded', 'wc-advanced-reporting'));
        }

        $file = $_FILES['csv_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(__('File upload failed', 'wc-advanced-reporting'));
        }

        $results = $this->import_costs_from_csv($file['tmp_name']);

        if (!empty($results['errors'])) {
            wp_send_json_error(array(
                'message' => implode(', ', $results['errors']),
                'results' => $results
            ));
        } else {
            wp_send_json_success(array(
                'message' => sprintf(
                    __('Import complete. %d imported, %d skipped', 'wc-advanced-reporting'),
                    $results['imported'],
                    $results['skipped']
                ),
                'results' => $results
            ));
        }
    }

    /**
     * AJAX handler for exporting costs
     */
    public function ajax_export_costs() {
        check_ajax_referer('wcar_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Unauthorized', 'wc-advanced-reporting'));
        }

        $csv_content = $this->export_costs_to_csv();

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="product-costs-' . date('Y-m-d') . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $csv_content;
        exit;
    }

    /**
     * Estimate cost from price using default margin
     */
    private function estimate_cost_from_price($product) {
        $price = $product->get_price();
        $default_margin = get_option('wcar_default_margin', 30); // Default 30% margin

        if ($price > 0) {
            return round($price * (1 - $default_margin / 100), 2);
        }

        return 0;
    }

    /**
     * Get default gateway fees
     */
    private function get_default_gateway_fees() {
        return array(
            'stripe' => array('percentage' => 2.9, 'fixed' => 0.30),
            'paypal' => array('percentage' => 2.9, 'fixed' => 0.30),
            'square' => array('percentage' => 2.6, 'fixed' => 0.10),
            'authorize_net' => array('percentage' => 2.9, 'fixed' => 0.30),
            'woocommerce_payments' => array('percentage' => 2.9, 'fixed' => 0.30),
            'cod' => array('percentage' => 0, 'fixed' => 0),
            'bacs' => array('percentage' => 0, 'fixed' => 0),
            'cheque' => array('percentage' => 0, 'fixed' => 0)
        );
    }

    /**
     * Convert array to CSV line
     */
    private function array_to_csv_line($array) {
        $line = '';
        foreach ($array as $value) {
            if (strpos($value, ',') !== false || strpos($value, '"') !== false || strpos($value, "\n") !== false) {
                $value = '"' . str_replace('"', '""', $value) . '"';
            }
            $line .= ($line ? ',' : '') . $value;
        }
        return $line;
    }
}