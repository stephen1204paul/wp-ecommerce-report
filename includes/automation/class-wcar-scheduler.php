<?php
/**
 * Report Scheduler Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Automation
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_Scheduler class
 */
class WCAR_Scheduler {
    /**
     * Instance
     *
     * @var WCAR_Scheduler
     */
    private static $instance = null;

    /**
     * Table name
     *
     * @var string
     */
    private $table_name;

    /**
     * Cron hook name
     *
     * @var string
     */
    private $cron_hook = 'wcar_process_scheduled_reports';

    /**
     * Available frequencies
     *
     * @var array
     */
    private $frequencies = array(
        'daily' => array(
            'label' => 'Daily',
            'interval' => DAY_IN_SECONDS,
            'display' => 'Once Daily'
        ),
        'weekly' => array(
            'label' => 'Weekly',
            'interval' => WEEK_IN_SECONDS,
            'display' => 'Once Weekly'
        ),
        'monthly' => array(
            'label' => 'Monthly',
            'interval' => MONTH_IN_SECONDS,
            'display' => 'Once Monthly'
        ),
        'twice_daily' => array(
            'label' => 'Twice Daily',
            'interval' => 12 * HOUR_IN_SECONDS,
            'display' => 'Twice Daily'
        ),
        'hourly' => array(
            'label' => 'Hourly',
            'interval' => HOUR_IN_SECONDS,
            'display' => 'Once Hourly'
        )
    );

    /**
     * Get instance
     *
     * @return WCAR_Scheduler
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
        $this->table_name = $wpdb->prefix . 'wcar_scheduled_reports';
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Add custom cron schedules
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));

        // Schedule cron event
        add_action('init', array($this, 'schedule_cron_event'));

        // Process scheduled reports
        add_action($this->cron_hook, array($this, 'process_scheduled_reports'));

        // Admin actions
        add_action('admin_post_wcar_schedule_report', array($this, 'handle_schedule_report'));
        add_action('admin_post_wcar_delete_scheduled_report', array($this, 'handle_delete_scheduled_report'));
        add_action('admin_post_wcar_test_scheduled_report', array($this, 'handle_test_scheduled_report'));

        // Cleanup on deactivation
        register_deactivation_hook(WCAR_PLUGIN_FILE, array($this, 'deactivate'));
    }

    /**
     * Add custom cron schedules
     *
     * @param array $schedules Existing schedules
     * @return array
     */
    public function add_cron_schedules($schedules) {
        foreach ($this->frequencies as $key => $frequency) {
            if (!isset($schedules[$key])) {
                $schedules[$key] = array(
                    'interval' => $frequency['interval'],
                    'display' => $frequency['display']
                );
            }
        }
        return $schedules;
    }

    /**
     * Schedule cron event
     */
    public function schedule_cron_event() {
        if (!wp_next_scheduled($this->cron_hook)) {
            wp_schedule_event(time(), 'hourly', $this->cron_hook);
        }
    }

    /**
     * Create database table
     */
    public function create_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            name varchar(200) NOT NULL,
            report_type varchar(50) NOT NULL,
            frequency varchar(20) NOT NULL,
            next_run datetime DEFAULT NULL,
            last_run datetime DEFAULT NULL,
            recipients text NOT NULL,
            format varchar(10) NOT NULL DEFAULT 'csv',
            parameters longtext DEFAULT NULL,
            status varchar(20) DEFAULT 'active',
            created_by bigint(20) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_next_run (next_run),
            KEY idx_report_type (report_type)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Schedule a report
     *
     * @param array $config Report configuration
     * @return int|false Report ID or false on failure
     */
    public function schedule_report($config) {
        global $wpdb;

        // Validate required fields
        if (empty($config['name']) || empty($config['report_type']) ||
            empty($config['frequency']) || empty($config['recipients'])) {
            return false;
        }

        // Validate frequency
        if (!isset($this->frequencies[$config['frequency']])) {
            return false;
        }

        // Prepare data
        $data = array(
            'name' => sanitize_text_field($config['name']),
            'report_type' => sanitize_text_field($config['report_type']),
            'frequency' => sanitize_text_field($config['frequency']),
            'recipients' => is_array($config['recipients']) ?
                          implode(',', array_map('sanitize_email', $config['recipients'])) :
                          sanitize_email($config['recipients']),
            'format' => isset($config['format']) ? sanitize_text_field($config['format']) : 'csv',
            'parameters' => isset($config['parameters']) ? json_encode($config['parameters']) : null,
            'status' => isset($config['status']) ? sanitize_text_field($config['status']) : 'active',
            'created_by' => get_current_user_id(),
            'next_run' => $this->calculate_next_run($config['frequency'], $config['start_time'] ?? null)
        );

        // Insert into database
        $result = $wpdb->insert(
            $this->table_name,
            $data,
            array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s')
        );

        if ($result) {
            $report_id = $wpdb->insert_id;

            // Log the scheduling
            $this->log_activity($report_id, 'scheduled', 'Report scheduled successfully');

            return $report_id;
        }

        return false;
    }

    /**
     * Get scheduled reports
     *
     * @param array $args Query arguments
     * @return array
     */
    public function get_scheduled_reports($args = array()) {
        global $wpdb;

        $defaults = array(
            'status' => 'all',
            'orderby' => 'created_at',
            'order' => 'DESC',
            'limit' => -1,
            'offset' => 0
        );

        $args = wp_parse_args($args, $defaults);

        $sql = "SELECT * FROM {$this->table_name}";

        // Add status filter
        if ($args['status'] !== 'all') {
            $sql .= $wpdb->prepare(" WHERE status = %s", $args['status']);
        }

        // Add ordering
        $allowed_orderby = array('id', 'name', 'created_at', 'next_run', 'last_run');
        if (in_array($args['orderby'], $allowed_orderby)) {
            $order = in_array(strtoupper($args['order']), array('ASC', 'DESC')) ? $args['order'] : 'DESC';
            $sql .= " ORDER BY {$args['orderby']} {$order}";
        }

        // Add limit
        if ($args['limit'] > 0) {
            $sql .= $wpdb->prepare(" LIMIT %d OFFSET %d", $args['limit'], $args['offset']);
        }

        $results = $wpdb->get_results($sql, ARRAY_A);

        // Decode parameters
        foreach ($results as &$report) {
            if (!empty($report['parameters'])) {
                $report['parameters'] = json_decode($report['parameters'], true);
            }
            $report['recipients'] = explode(',', $report['recipients']);
        }

        return $results;
    }

    /**
     * Get scheduled report by ID
     *
     * @param int $id Report ID
     * @return array|null
     */
    public function get_scheduled_report($id) {
        global $wpdb;

        $report = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );

        if ($report) {
            if (!empty($report['parameters'])) {
                $report['parameters'] = json_decode($report['parameters'], true);
            }
            $report['recipients'] = explode(',', $report['recipients']);
        }

        return $report;
    }

    /**
     * Update scheduled report
     *
     * @param int   $id     Report ID
     * @param array $config Updated configuration
     * @return bool
     */
    public function update_scheduled_report($id, $config) {
        global $wpdb;

        $data = array();
        $format = array();

        // Update allowed fields
        $allowed_fields = array('name', 'frequency', 'recipients', 'format', 'parameters', 'status');

        foreach ($allowed_fields as $field) {
            if (isset($config[$field])) {
                switch ($field) {
                    case 'recipients':
                        $data[$field] = is_array($config[$field]) ?
                                      implode(',', array_map('sanitize_email', $config[$field])) :
                                      sanitize_email($config[$field]);
                        $format[] = '%s';
                        break;
                    case 'parameters':
                        $data[$field] = json_encode($config[$field]);
                        $format[] = '%s';
                        break;
                    case 'frequency':
                        $data[$field] = sanitize_text_field($config[$field]);
                        $data['next_run'] = $this->calculate_next_run($config[$field]);
                        $format[] = '%s';
                        $format[] = '%s';
                        break;
                    default:
                        $data[$field] = sanitize_text_field($config[$field]);
                        $format[] = '%s';
                        break;
                }
            }
        }

        if (empty($data)) {
            return false;
        }

        $result = $wpdb->update(
            $this->table_name,
            $data,
            array('id' => $id),
            $format,
            array('%d')
        );

        if ($result !== false) {
            $this->log_activity($id, 'updated', 'Report configuration updated');
            return true;
        }

        return false;
    }

    /**
     * Delete scheduled report
     *
     * @param int $id Report ID
     * @return bool
     */
    public function delete_scheduled_report($id) {
        global $wpdb;

        $result = $wpdb->delete(
            $this->table_name,
            array('id' => $id),
            array('%d')
        );

        if ($result) {
            $this->log_activity($id, 'deleted', 'Scheduled report deleted');
            return true;
        }

        return false;
    }

    /**
     * Process scheduled reports
     */
    public function process_scheduled_reports() {
        global $wpdb;

        // Get reports due for execution
        $reports = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name}
                WHERE status = %s
                AND next_run <= %s",
                'active',
                current_time('mysql')
            ),
            ARRAY_A
        );

        if (empty($reports)) {
            return;
        }

        // Load email reports class
        require_once WCAR_PLUGIN_DIR . 'includes/automation/class-wcar-email-reports.php';
        $email_reports = WCAR_Email_Reports::get_instance();

        foreach ($reports as $report) {
            try {
                // Rate limiting check
                if (!$this->check_rate_limit($report['id'])) {
                    continue;
                }

                // Process the report
                $success = $email_reports->send_scheduled_report($report['id']);

                if ($success) {
                    // Update last run and calculate next run
                    $this->update_report_schedule($report['id'], $report['frequency']);
                    $this->log_activity($report['id'], 'sent', 'Report sent successfully');
                } else {
                    $this->log_activity($report['id'], 'failed', 'Failed to send report');
                }

            } catch (Exception $e) {
                error_log('WCAR Scheduler Error: ' . $e->getMessage());
                $this->log_activity($report['id'], 'error', $e->getMessage());
            }
        }
    }

    /**
     * Calculate next run time
     *
     * @param string $frequency Frequency
     * @param string $start_time Optional start time
     * @return string
     */
    private function calculate_next_run($frequency, $start_time = null) {
        $base_time = $start_time ? strtotime($start_time) : current_time('timestamp');

        if (!isset($this->frequencies[$frequency])) {
            return current_time('mysql');
        }

        $interval = $this->frequencies[$frequency]['interval'];
        $next_run = $base_time + $interval;

        return date('Y-m-d H:i:s', $next_run);
    }

    /**
     * Update report schedule after execution
     *
     * @param int    $id        Report ID
     * @param string $frequency Frequency
     * @return bool
     */
    private function update_report_schedule($id, $frequency) {
        global $wpdb;

        return $wpdb->update(
            $this->table_name,
            array(
                'last_run' => current_time('mysql'),
                'next_run' => $this->calculate_next_run($frequency)
            ),
            array('id' => $id),
            array('%s', '%s'),
            array('%d')
        );
    }

    /**
     * Check rate limit
     *
     * @param int $id Report ID
     * @return bool
     */
    private function check_rate_limit($id) {
        $last_sent = get_transient('wcar_report_sent_' . $id);

        if ($last_sent) {
            // Minimum 5 minutes between sends for the same report
            return false;
        }

        set_transient('wcar_report_sent_' . $id, true, 5 * MINUTE_IN_SECONDS);
        return true;
    }

    /**
     * Log activity
     *
     * @param int    $report_id Report ID
     * @param string $action    Action
     * @param string $message   Message
     */
    private function log_activity($report_id, $action, $message) {
        $log_entry = array(
            'report_id' => $report_id,
            'action' => $action,
            'message' => $message,
            'user_id' => get_current_user_id(),
            'timestamp' => current_time('mysql')
        );

        // Store in options or custom table
        $logs = get_option('wcar_scheduler_logs', array());
        array_unshift($logs, $log_entry);

        // Keep only last 100 entries
        $logs = array_slice($logs, 0, 100);

        update_option('wcar_scheduler_logs', $logs);
    }

    /**
     * Handle schedule report request
     */
    public function handle_schedule_report() {
        // Check nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wcar_schedule_report')) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        $config = array(
            'name' => sanitize_text_field($_POST['name'] ?? ''),
            'report_type' => sanitize_text_field($_POST['report_type'] ?? ''),
            'frequency' => sanitize_text_field($_POST['frequency'] ?? ''),
            'recipients' => array_map('sanitize_email', explode(',', $_POST['recipients'] ?? '')),
            'format' => sanitize_text_field($_POST['format'] ?? 'csv'),
            'parameters' => $_POST['parameters'] ?? array()
        );

        $report_id = $this->schedule_report($config);

        if ($report_id) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'message' => 'scheduled'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'error' => 'scheduling_failed'),
                admin_url('admin.php')
            ));
        }
        exit;
    }

    /**
     * Handle delete scheduled report request
     */
    public function handle_delete_scheduled_report() {
        // Check nonce
        $report_id = intval($_GET['report_id'] ?? 0);
        if (!wp_verify_nonce($_GET['nonce'] ?? '', 'wcar_delete_report_' . $report_id)) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        if ($this->delete_scheduled_report($report_id)) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'message' => 'deleted'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'error' => 'delete_failed'),
                admin_url('admin.php')
            ));
        }
        exit;
    }

    /**
     * Handle test scheduled report request
     */
    public function handle_test_scheduled_report() {
        // Check nonce
        $report_id = intval($_POST['report_id'] ?? 0);
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wcar_test_report_' . $report_id)) {
            wp_die(__('Security check failed', 'woocommerce-advanced-reports'));
        }

        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'woocommerce-advanced-reports'));
        }

        // Send test report
        require_once WCAR_PLUGIN_DIR . 'includes/automation/class-wcar-email-reports.php';
        $email_reports = WCAR_Email_Reports::get_instance();

        if ($email_reports->send_scheduled_report($report_id, true)) {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'message' => 'test_sent'),
                admin_url('admin.php')
            ));
        } else {
            wp_safe_redirect(add_query_arg(
                array('page' => 'wcar-scheduled-reports', 'error' => 'test_failed'),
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

    /**
     * Get available frequencies
     *
     * @return array
     */
    public function get_frequencies() {
        return $this->frequencies;
    }

    /**
     * Get activity logs
     *
     * @param int $limit Limit
     * @return array
     */
    public function get_activity_logs($limit = 50) {
        $logs = get_option('wcar_scheduler_logs', array());
        return array_slice($logs, 0, $limit);
    }
}

// Initialize
WCAR_Scheduler::get_instance();