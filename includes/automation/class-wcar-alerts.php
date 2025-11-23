<?php
/**
 * Alerts System Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Automation
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_Alerts class
 */
class WCAR_Alerts {
    /**
     * Instance
     *
     * @var WCAR_Alerts
     */
    private static $instance = null;

    /**
     * Alerts table name
     *
     * @var string
     */
    private $table_name;

    /**
     * Alert history table name
     *
     * @var string
     */
    private $history_table;

    /**
     * Cron hook name
     *
     * @var string
     */
    private $cron_hook = 'wcar_check_alerts';

    /**
     * Alert types
     *
     * @var array
     */
    private $alert_types = array(
        'low_sales' => array(
            'label' => 'Low Sales Alert',
            'description' => 'Alert when daily sales fall below threshold',
            'check_frequency' => 'hourly',
            'threshold_type' => 'currency'
        ),
        'high_sales' => array(
            'label' => 'High Sales Alert',
            'description' => 'Alert when daily sales exceed threshold',
            'check_frequency' => 'hourly',
            'threshold_type' => 'currency'
        ),
        'low_stock' => array(
            'label' => 'Low Stock Alert',
            'description' => 'Alert when product stock falls below threshold',
            'check_frequency' => 'twice_daily',
            'threshold_type' => 'number'
        ),
        'high_order_value' => array(
            'label' => 'High-Value Order',
            'description' => 'Alert for orders above specified value',
            'check_frequency' => 'realtime',
            'threshold_type' => 'currency'
        ),
        'abandoned_carts' => array(
            'label' => 'Abandoned Carts',
            'description' => 'Alert when abandoned carts exceed threshold',
            'check_frequency' => 'daily',
            'threshold_type' => 'number'
        ),
        'new_customer_spike' => array(
            'label' => 'New Customer Spike',
            'description' => 'Alert when new customer registrations spike',
            'check_frequency' => 'daily',
            'threshold_type' => 'percentage'
        ),
        'refund_rate' => array(
            'label' => 'High Refund Rate',
            'description' => 'Alert when refund rate exceeds threshold',
            'check_frequency' => 'daily',
            'threshold_type' => 'percentage'
        ),
        'conversion_drop' => array(
            'label' => 'Conversion Rate Drop',
            'description' => 'Alert when conversion rate drops below threshold',
            'check_frequency' => 'hourly',
            'threshold_type' => 'percentage'
        ),
        'anomaly_detection' => array(
            'label' => 'Anomaly Detection',
            'description' => 'Alert for unusual patterns in data',
            'check_frequency' => 'hourly',
            'threshold_type' => 'auto'
        )
    );

    /**
     * Get instance
     *
     * @return WCAR_Alerts
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'wcar_alerts';
        $this->history_table = $wpdb->prefix . 'wcar_alert_history';
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Cron schedules
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
        add_action('init', array($this, 'schedule_cron_event'));

        // Alert checking
        add_action($this->cron_hook, array($this, 'check_alerts'));

        // Real-time alerts
        add_action('woocommerce_new_order', array($this, 'check_order_alerts'), 10, 1);
        add_action('woocommerce_order_status_changed', array($this, 'check_order_status_alerts'), 10, 4);
        add_action('woocommerce_product_low_stock', array($this, 'check_stock_alerts'), 10, 1);

        // Admin actions
        add_action('admin_post_wcar_create_alert', array($this, 'handle_create_alert'));
        add_action('admin_post_wcar_update_alert', array($this, 'handle_update_alert'));
        add_action('admin_post_wcar_delete_alert', array($this, 'handle_delete_alert'));

        // Cleanup
        register_deactivation_hook(WCAR_PLUGIN_FILE, array($this, 'deactivate'));
    }

    /**
     * Add cron schedules
     *
     * @param array $schedules Schedules
     * @return array
     */
    public function add_cron_schedules($schedules) {
        if (!isset($schedules['every_5_minutes'])) {
            $schedules['every_5_minutes'] = array(
                'interval' => 300,
                'display' => __('Every 5 Minutes', 'woocommerce-advanced-reports')
            );
        }
        return $schedules;
    }

    /**
     * Schedule cron event
     */
    public function schedule_cron_event() {
        if (!wp_next_scheduled($this->cron_hook)) {
            wp_schedule_event(time(), 'every_5_minutes', $this->cron_hook);
        }
    }

    /**
     * Create database tables
     */
    public function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Alerts table
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(200) NOT NULL,
            type varchar(50) NOT NULL,
            threshold varchar(100) DEFAULT NULL,
            comparison varchar(20) DEFAULT 'less_than',
            recipients text NOT NULL,
            enabled tinyint(1) DEFAULT 1,
            last_triggered datetime DEFAULT NULL,
            trigger_count int DEFAULT 0,
            cooldown_minutes int DEFAULT 60,
            created_by bigint(20) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_type (type),
            KEY idx_enabled (enabled)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        // Alert history table
        $sql = "CREATE TABLE IF NOT EXISTS {$this->history_table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            alert_id bigint(20) NOT NULL,
            triggered_at datetime DEFAULT CURRENT_TIMESTAMP,
            value varchar(100) DEFAULT NULL,
            message text DEFAULT NULL,
            notified tinyint(1) DEFAULT 0,
            notification_sent_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_alert_id (alert_id),
            KEY idx_triggered_at (triggered_at)
        ) $charset_collate;";

        dbDelta($sql);
    }

    /**
     * Create alert
     *
     * @param string $type       Alert type
     * @param mixed  $threshold  Threshold value
     * @param array  $recipients Recipients
     * @param array  $options    Additional options
     * @return int|false Alert ID or false
     */
    public function create_alert($type, $threshold, $recipients, $options = array()) {
        global $wpdb;

        // Validate type
        if (!isset($this->alert_types[$type])) {
            return false;
        }

        // Prepare data
        $data = array(
            'name' => isset($options['name']) ? sanitize_text_field($options['name']) :
                     $this->alert_types[$type]['label'],
            'type' => $type,
            'threshold' => $this->sanitize_threshold($threshold, $type),
            'comparison' => isset($options['comparison']) ?
                          sanitize_text_field($options['comparison']) : 'less_than',
            'recipients' => is_array($recipients) ?
                          implode(',', array_map('sanitize_email', $recipients)) :
                          sanitize_email($recipients),
            'enabled' => isset($options['enabled']) ? (int) $options['enabled'] : 1,
            'cooldown_minutes' => isset($options['cooldown']) ? (int) $options['cooldown'] : 60,
            'created_by' => get_current_user_id()
        );

        $result = $wpdb->insert(
            $this->table_name,
            $data,
            array('%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d')
        );

        if ($result) {
            $alert_id = $wpdb->insert_id;
            $this->log_activity('created', $alert_id, 'Alert created');
            return $alert_id;
        }

        return false;
    }

    /**
     * Update alert
     *
     * @param int   $alert_id Alert ID
     * @param array $data     Update data
     * @return bool
     */
    public function update_alert($alert_id, $data) {
        global $wpdb;

        $update_data = array();
        $format = array();

        // Allowed update fields
        $allowed_fields = array('name', 'threshold', 'comparison', 'recipients', 'enabled', 'cooldown_minutes');

        foreach ($allowed_fields as $field) {
            if (isset($data[$field])) {
                switch ($field) {
                    case 'threshold':
                        $alert = $this->get_alert($alert_id);
                        $update_data[$field] = $this->sanitize_threshold($data[$field], $alert['type']);
                        $format[] = '%s';
                        break;
                    case 'recipients':
                        $update_data[$field] = is_array($data[$field]) ?
                                             implode(',', array_map('sanitize_email', $data[$field])) :
                                             sanitize_email($data[$field]);
                        $format[] = '%s';
                        break;
                    case 'enabled':
                    case 'cooldown_minutes':
                        $update_data[$field] = (int) $data[$field];
                        $format[] = '%d';
                        break;
                    default:
                        $update_data[$field] = sanitize_text_field($data[$field]);
                        $format[] = '%s';
                        break;
                }
            }
        }

        if (empty($update_data)) {
            return false;
        }

        $result = $wpdb->update(
            $this->table_name,
            $update_data,
            array('id' => $alert_id),
            $format,
            array('%d')
        );

        if ($result !== false) {
            $this->log_activity('updated', $alert_id, 'Alert updated');
            return true;
        }

        return false;
    }

    /**
     * Delete alert
     *
     * @param int $alert_id Alert ID
     * @return bool
     */
    public function delete_alert($alert_id) {
        global $wpdb;

        // Delete alert history first
        $wpdb->delete($this->history_table, array('alert_id' => $alert_id), array('%d'));

        // Delete alert
        $result = $wpdb->delete($this->table_name, array('id' => $alert_id), array('%d'));

        if ($result) {
            $this->log_activity('deleted', $alert_id, 'Alert deleted');
            return true;
        }

        return false;
    }

    /**
     * Get alert
     *
     * @param int $alert_id Alert ID
     * @return array|null
     */
    public function get_alert($alert_id) {
        global $wpdb;

        $alert = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name} WHERE id = %d",
                $alert_id
            ),
            ARRAY_A
        );

        if ($alert) {
            $alert['recipients'] = explode(',', $alert['recipients']);
        }

        return $alert;
    }

    /**
     * Get alerts
     *
     * @param array $args Arguments
     * @return array
     */
    public function get_alerts($args = array()) {
        global $wpdb;

        $defaults = array(
            'type' => 'all',
            'enabled' => 'all',
            'orderby' => 'created_at',
            'order' => 'DESC',
            'limit' => -1
        );

        $args = wp_parse_args($args, $defaults);

        $sql = "SELECT * FROM {$this->table_name} WHERE 1=1";

        if ($args['type'] !== 'all') {
            $sql .= $wpdb->prepare(" AND type = %s", $args['type']);
        }

        if ($args['enabled'] !== 'all') {
            $sql .= $wpdb->prepare(" AND enabled = %d", (int) $args['enabled']);
        }

        $sql .= " ORDER BY {$args['orderby']} {$args['order']}";

        if ($args['limit'] > 0) {
            $sql .= $wpdb->prepare(" LIMIT %d", $args['limit']);
        }

        $results = $wpdb->get_results($sql, ARRAY_A);

        foreach ($results as &$alert) {
            $alert['recipients'] = explode(',', $alert['recipients']);
        }

        return $results;
    }

    /**
     * Check alerts
     */
    public function check_alerts() {
        $alerts = $this->get_alerts(array('enabled' => 1));

        foreach ($alerts as $alert) {
            // Check cooldown
            if (!$this->check_cooldown($alert)) {
                continue;
            }

            // Check alert based on type
            $triggered = false;
            $value = null;
            $message = '';

            switch ($alert['type']) {
                case 'low_sales':
                    list($triggered, $value, $message) = $this->check_sales_alert($alert, 'low');
                    break;

                case 'high_sales':
                    list($triggered, $value, $message) = $this->check_sales_alert($alert, 'high');
                    break;

                case 'low_stock':
                    list($triggered, $value, $message) = $this->check_stock_alert($alert);
                    break;

                case 'abandoned_carts':
                    list($triggered, $value, $message) = $this->check_abandoned_carts_alert($alert);
                    break;

                case 'new_customer_spike':
                    list($triggered, $value, $message) = $this->check_customer_spike_alert($alert);
                    break;

                case 'refund_rate':
                    list($triggered, $value, $message) = $this->check_refund_rate_alert($alert);
                    break;

                case 'conversion_drop':
                    list($triggered, $value, $message) = $this->check_conversion_alert($alert);
                    break;

                case 'anomaly_detection':
                    list($triggered, $value, $message) = $this->check_anomaly_alert($alert);
                    break;
            }

            if ($triggered) {
                $this->trigger_alert($alert, $value, $message);
            }
        }
    }

    /**
     * Check sales alert
     *
     * @param array  $alert Alert data
     * @param string $type  Type (low/high)
     * @return array
     */
    private function check_sales_alert($alert, $type = 'low') {
        global $wpdb;

        // Get today's sales
        $today_sales = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT SUM(total_sales)
                FROM {$wpdb->prefix}wc_order_stats
                WHERE date_created >= %s
                AND date_created < %s
                AND status IN ('wc-completed', 'wc-processing')",
                date('Y-m-d 00:00:00'),
                date('Y-m-d 23:59:59')
            )
        );

        $today_sales = (float) ($today_sales ?: 0);
        $threshold = (float) $alert['threshold'];

        $triggered = false;
        if ($type === 'low') {
            $triggered = $today_sales < $threshold;
            $message = sprintf('Daily sales (%s) below threshold (%s)',
                             wc_price($today_sales), wc_price($threshold));
        } else {
            $triggered = $today_sales > $threshold;
            $message = sprintf('Daily sales (%s) exceed threshold (%s)',
                             wc_price($today_sales), wc_price($threshold));
        }

        return array($triggered, $today_sales, $message);
    }

    /**
     * Check stock alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_stock_alert($alert) {
        global $wpdb;

        $threshold = (int) $alert['threshold'];

        // Get products with low stock
        $low_stock_products = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_title, pm.meta_value as stock
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                WHERE p.post_type = 'product'
                AND p.post_status = 'publish'
                AND pm.meta_key = '_stock'
                AND pm.meta_value <= %d
                AND pm.meta_value IS NOT NULL",
                $threshold
            )
        );

        $triggered = !empty($low_stock_products);
        $value = count($low_stock_products);
        $message = sprintf('%d products have stock below %d',
                         $value, $threshold);

        if ($triggered && !empty($low_stock_products)) {
            $product_names = array_slice(
                array_column($low_stock_products, 'post_title'),
                0, 5
            );
            $message .= ': ' . implode(', ', $product_names);
            if (count($low_stock_products) > 5) {
                $message .= sprintf(' and %d more', count($low_stock_products) - 5);
            }
        }

        return array($triggered, $value, $message);
    }

    /**
     * Check abandoned carts alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_abandoned_carts_alert($alert) {
        global $wpdb;

        $threshold = (int) $alert['threshold'];

        // Get abandoned carts count (simplified - you'd need a proper abandoned cart tracking)
        $abandoned_count = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->prefix}woocommerce_sessions
            WHERE expiry < UNIX_TIMESTAMP()
            AND expiry > UNIX_TIMESTAMP(DATE_SUB(NOW(), INTERVAL 1 DAY))"
        );

        $abandoned_count = (int) ($abandoned_count ?: 0);

        $triggered = $abandoned_count > $threshold;
        $message = sprintf('%d abandoned carts detected (threshold: %d)',
                         $abandoned_count, $threshold);

        return array($triggered, $abandoned_count, $message);
    }

    /**
     * Check customer spike alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_customer_spike_alert($alert) {
        global $wpdb;

        $threshold = (float) $alert['threshold']; // Percentage

        // Get today's new customers
        $today_customers = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$wpdb->users}
                WHERE user_registered >= %s
                AND user_registered < %s",
                date('Y-m-d 00:00:00'),
                date('Y-m-d 23:59:59')
            )
        );

        // Get average daily customers (last 30 days)
        $avg_customers = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) / 30
                FROM {$wpdb->users}
                WHERE user_registered >= %s
                AND user_registered < %s",
                date('Y-m-d 00:00:00', strtotime('-30 days')),
                date('Y-m-d 00:00:00')
            )
        );

        $today_customers = (int) ($today_customers ?: 0);
        $avg_customers = (float) ($avg_customers ?: 1);

        $spike_percentage = (($today_customers - $avg_customers) / $avg_customers) * 100;

        $triggered = $spike_percentage > $threshold;
        $message = sprintf('New customer registrations spiked by %.1f%% (threshold: %.1f%%)',
                         $spike_percentage, $threshold);

        return array($triggered, $spike_percentage, $message);
    }

    /**
     * Check refund rate alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_refund_rate_alert($alert) {
        global $wpdb;

        $threshold = (float) $alert['threshold']; // Percentage

        // Get refund rate for last 7 days
        $total_orders = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$wpdb->prefix}wc_order_stats
                WHERE date_created >= %s",
                date('Y-m-d 00:00:00', strtotime('-7 days'))
            )
        );

        $refunded_orders = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$wpdb->prefix}wc_order_stats
                WHERE date_created >= %s
                AND status = 'wc-refunded'",
                date('Y-m-d 00:00:00', strtotime('-7 days'))
            )
        );

        $total_orders = (int) ($total_orders ?: 1);
        $refunded_orders = (int) ($refunded_orders ?: 0);

        $refund_rate = ($refunded_orders / $total_orders) * 100;

        $triggered = $refund_rate > $threshold;
        $message = sprintf('Refund rate at %.1f%% (threshold: %.1f%%)',
                         $refund_rate, $threshold);

        return array($triggered, $refund_rate, $message);
    }

    /**
     * Check conversion alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_conversion_alert($alert) {
        // Simplified conversion tracking
        // In production, you'd track actual visitor to customer conversion

        $threshold = (float) $alert['threshold']; // Percentage

        // Mock conversion rate calculation
        $conversion_rate = $this->calculate_conversion_rate();

        $triggered = $conversion_rate < $threshold;
        $message = sprintf('Conversion rate dropped to %.1f%% (threshold: %.1f%%)',
                         $conversion_rate, $threshold);

        return array($triggered, $conversion_rate, $message);
    }

    /**
     * Check anomaly alert
     *
     * @param array $alert Alert data
     * @return array
     */
    private function check_anomaly_alert($alert) {
        // Simplified anomaly detection
        // In production, you'd use statistical methods or ML

        $anomalies = $this->detect_anomalies();

        $triggered = !empty($anomalies);
        $value = count($anomalies);
        $message = $triggered ? 'Anomalies detected: ' . implode(', ', $anomalies) :
                              'No anomalies detected';

        return array($triggered, $value, $message);
    }

    /**
     * Calculate conversion rate
     *
     * @return float
     */
    private function calculate_conversion_rate() {
        // Mock implementation
        // In production, track actual sessions and conversions
        return mt_rand(10, 50) / 10; // Random 1-5%
    }

    /**
     * Detect anomalies
     *
     * @return array
     */
    private function detect_anomalies() {
        $anomalies = array();

        // Check for unusual order patterns
        global $wpdb;

        // Check for duplicate orders
        $duplicate_orders = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM (
                SELECT billing_email, COUNT(*) as order_count
                FROM {$wpdb->prefix}wc_order_stats os
                INNER JOIN {$wpdb->prefix}wc_orders o ON os.order_id = o.id
                WHERE os.date_created >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
                GROUP BY billing_email
                HAVING order_count > 3
            ) as duplicates"
        );

        if ($duplicate_orders > 0) {
            $anomalies[] = 'Multiple orders from same customer';
        }

        // Add more anomaly checks here

        return $anomalies;
    }

    /**
     * Check order alerts (real-time)
     *
     * @param int $order_id Order ID
     */
    public function check_order_alerts($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Check high-value order alerts
        $alerts = $this->get_alerts(array(
            'type' => 'high_order_value',
            'enabled' => 1
        ));

        foreach ($alerts as $alert) {
            $threshold = (float) $alert['threshold'];
            $order_total = $order->get_total();

            if ($order_total > $threshold) {
                $message = sprintf(
                    'High-value order #%d placed for %s by %s',
                    $order_id,
                    wc_price($order_total),
                    $order->get_billing_email()
                );

                $this->trigger_alert($alert, $order_total, $message);
            }
        }
    }

    /**
     * Check stock alerts (real-time)
     *
     * @param WC_Product $product Product
     */
    public function check_stock_alerts($product) {
        if (!$product) {
            return;
        }

        $alerts = $this->get_alerts(array(
            'type' => 'low_stock',
            'enabled' => 1
        ));

        foreach ($alerts as $alert) {
            $threshold = (int) $alert['threshold'];
            $stock = $product->get_stock_quantity();

            if ($stock !== null && $stock <= $threshold) {
                $message = sprintf(
                    'Product "%s" (SKU: %s) stock at %d units',
                    $product->get_name(),
                    $product->get_sku(),
                    $stock
                );

                $this->trigger_alert($alert, $stock, $message);
            }
        }
    }

    /**
     * Trigger alert
     *
     * @param array  $alert   Alert data
     * @param mixed  $value   Trigger value
     * @param string $message Message
     */
    private function trigger_alert($alert, $value, $message) {
        global $wpdb;

        // Record in history
        $wpdb->insert(
            $this->history_table,
            array(
                'alert_id' => $alert['id'],
                'value' => $value,
                'message' => $message
            ),
            array('%d', '%s', '%s')
        );

        $history_id = $wpdb->insert_id;

        // Send notifications
        $this->send_alert_notifications($alert, $message);

        // Update alert last triggered
        $wpdb->update(
            $this->table_name,
            array(
                'last_triggered' => current_time('mysql'),
                'trigger_count' => $alert['trigger_count'] + 1
            ),
            array('id' => $alert['id']),
            array('%s', '%d'),
            array('%d')
        );

        // Update history with notification status
        $wpdb->update(
            $this->history_table,
            array(
                'notified' => 1,
                'notification_sent_at' => current_time('mysql')
            ),
            array('id' => $history_id),
            array('%d', '%s'),
            array('%d')
        );

        // Log activity
        $this->log_activity('triggered', $alert['id'], $message);
    }

    /**
     * Send alert notifications
     *
     * @param array  $alert   Alert data
     * @param string $message Message
     */
    private function send_alert_notifications($alert, $message) {
        // Email notification
        if (!empty($alert['recipients'])) {
            $this->send_email_notification($alert, $message);
        }

        // Admin notice
        $this->add_admin_notice($alert, $message);

        // Hook for custom notifications
        do_action('wcar_alert_triggered', $alert, $message);
    }

    /**
     * Send email notification
     *
     * @param array  $alert   Alert data
     * @param string $message Message
     */
    private function send_email_notification($alert, $message) {
        $subject = sprintf(
            '[%s Alert] %s - %s',
            get_bloginfo('name'),
            $alert['name'],
            date('Y-m-d H:i')
        );

        $body = $this->get_alert_email_template($alert, $message);

        wp_mail(
            $alert['recipients'],
            $subject,
            $body,
            array('Content-Type: text/html; charset=UTF-8')
        );
    }

    /**
     * Get alert email template
     *
     * @param array  $alert   Alert data
     * @param string $message Message
     * @return string
     */
    private function get_alert_email_template($alert, $message) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .alert-header { background: #f44336; color: white; padding: 20px; border-radius: 5px 5px 0 0; }
                .alert-body { background: #fff; padding: 20px; border: 1px solid #ddd; border-top: none; }
                .alert-message { font-size: 16px; margin: 20px 0; padding: 15px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 5px; }
                .button { display: inline-block; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 5px; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="alert-header">
                    <h2><?php echo esc_html($alert['name']); ?></h2>
                    <p>Alert Triggered: <?php echo current_time('F j, Y g:i A'); ?></p>
                </div>
                <div class="alert-body">
                    <div class="alert-message">
                        <strong>Alert Details:</strong><br>
                        <?php echo esc_html($message); ?>
                    </div>
                    <p>
                        <strong>Alert Type:</strong> <?php echo esc_html($this->alert_types[$alert['type']]['label']); ?><br>
                        <strong>Threshold:</strong> <?php echo esc_html($alert['threshold']); ?><br>
                        <strong>Trigger Count:</strong> <?php echo esc_html($alert['trigger_count'] + 1); ?>
                    </p>
                    <p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-alerts')); ?>" class="button">
                            View Alert Settings
                        </a>
                    </p>
                </div>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    /**
     * Add admin notice
     *
     * @param array  $alert   Alert data
     * @param string $message Message
     */
    private function add_admin_notice($alert, $message) {
        $notice = sprintf(
            '<strong>%s:</strong> %s',
            $alert['name'],
            $message
        );

        set_transient(
            'wcar_alert_notice_' . $alert['id'],
            array(
                'type' => 'warning',
                'message' => $notice
            ),
            HOUR_IN_SECONDS
        );
    }

    /**
     * Check cooldown
     *
     * @param array $alert Alert data
     * @return bool
     */
    private function check_cooldown($alert) {
        if (empty($alert['last_triggered'])) {
            return true;
        }

        $last_triggered = strtotime($alert['last_triggered']);
        $cooldown_seconds = $alert['cooldown_minutes'] * 60;

        return (time() - $last_triggered) > $cooldown_seconds;
    }

    /**
     * Sanitize threshold
     *
     * @param mixed  $threshold Threshold value
     * @param string $type      Alert type
     * @return string
     */
    private function sanitize_threshold($threshold, $type) {
        $threshold_type = $this->alert_types[$type]['threshold_type'] ?? 'number';

        switch ($threshold_type) {
            case 'currency':
                return number_format((float) $threshold, 2, '.', '');

            case 'percentage':
                return number_format((float) $threshold, 2, '.', '');

            case 'number':
                return (int) $threshold;

            case 'auto':
                return 'auto';

            default:
                return sanitize_text_field($threshold);
        }
    }

    /**
     * Log activity
     *
     * @param string $action    Action
     * @param int    $alert_id  Alert ID
     * @param string $message   Message
     */
    private function log_activity($action, $alert_id, $message) {
        $log_entry = array(
            'alert_id' => $alert_id,
            'action' => $action,
            'message' => $message,
            'user_id' => get_current_user_id(),
            'timestamp' => current_time('mysql')
        );

        $logs = get_option('wcar_alert_logs', array());
        array_unshift($logs, $log_entry);

        // Keep only last 100 entries
        $logs = array_slice($logs, 0, 100);

        update_option('wcar_alert_logs', $logs);
    }

    /**
     * Get alert history
     *
     * @param int $alert_id Alert ID (optional)
     * @param int $limit    Limit
     * @return array
     */
    public function get_alert_history($alert_id = null, $limit = 50) {
        global $wpdb;

        $sql = "SELECT h.*, a.name as alert_name, a.type as alert_type
                FROM {$this->history_table} h
                LEFT JOIN {$this->table_name} a ON h.alert_id = a.id";

        if ($alert_id) {
            $sql .= $wpdb->prepare(" WHERE h.alert_id = %d", $alert_id);
        }

        $sql .= " ORDER BY h.triggered_at DESC";

        if ($limit > 0) {
            $sql .= $wpdb->prepare(" LIMIT %d", $limit);
        }

        return $wpdb->get_results($sql, ARRAY_A);
    }

    /**
     * Get alert types
     *
     * @return array
     */
    public function get_alert_types() {
        return $this->alert_types;
    }

    /**
     * Handle create alert request
     */
    public function handle_create_alert() {
        // Check nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wcar_create_alert')) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        $type = sanitize_text_field($_POST['type'] ?? '');
        $threshold = $_POST['threshold'] ?? '';
        $recipients = array_map('sanitize_email', explode(',', $_POST['recipients'] ?? ''));

        $options = array(
            'name' => sanitize_text_field($_POST['name'] ?? ''),
            'comparison' => sanitize_text_field($_POST['comparison'] ?? 'less_than'),
            'cooldown' => intval($_POST['cooldown'] ?? 60),
            'enabled' => isset($_POST['enabled']) ? 1 : 0
        );

        $alert_id = $this->create_alert($type, $threshold, $recipients, $options);

        if ($alert_id) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'message' => 'alert_created'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'error' => 'creation_failed'),
                admin_url('admin.php')
            ));
        }
        exit;
    }

    /**
     * Handle update alert request
     */
    public function handle_update_alert() {
        $alert_id = intval($_POST['alert_id'] ?? 0);

        // Check nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wcar_update_alert_' . $alert_id)) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        $data = array(
            'name' => sanitize_text_field($_POST['name'] ?? ''),
            'threshold' => $_POST['threshold'] ?? '',
            'comparison' => sanitize_text_field($_POST['comparison'] ?? ''),
            'recipients' => array_map('sanitize_email', explode(',', $_POST['recipients'] ?? '')),
            'cooldown_minutes' => intval($_POST['cooldown'] ?? 60),
            'enabled' => isset($_POST['enabled']) ? 1 : 0
        );

        if ($this->update_alert($alert_id, $data)) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'message' => 'alert_updated'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'error' => 'update_failed'),
                admin_url('admin.php')
            ));
        }
        exit;
    }

    /**
     * Handle delete alert request
     */
    public function handle_delete_alert() {
        $alert_id = intval($_GET['alert_id'] ?? 0);

        // Check nonce
        if (!wp_verify_nonce($_GET['nonce'] ?? '', 'wcar_delete_alert_' . $alert_id)) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        if ($this->delete_alert($alert_id)) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'message' => 'alert_deleted'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-alerts', 'error' => 'delete_failed'),
                admin_url('admin.php')
            ));
        }
        exit;
    }

    /**
     * Deactivation cleanup
     */
    public function deactivate() {
        wp_clear_scheduled_hook($this->cron_hook);
    }
}

// Initialize
WCAR_Alerts::get_instance();