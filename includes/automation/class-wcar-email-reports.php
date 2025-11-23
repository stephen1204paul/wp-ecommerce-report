<?php
/**
 * Email Reports Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Automation
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_Email_Reports class
 */
class WCAR_Email_Reports {
    /**
     * Instance
     *
     * @var WCAR_Email_Reports
     */
    private static $instance = null;

    /**
     * Email template directory
     *
     * @var string
     */
    private $template_dir;

    /**
     * Delivery log table
     *
     * @var string
     */
    private $log_table;

    /**
     * Maximum attachment size (10MB)
     *
     * @var int
     */
    private $max_attachment_size = 10485760;

    /**
     * Get instance
     *
     * @return WCAR_Email_Reports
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
        $this->template_dir = WCAR_PLUGIN_DIR . 'templates/emails/';
        $this->log_table = $wpdb->prefix . 'wcar_email_logs';
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Email customization
        add_filter('wp_mail_content_type', array($this, 'set_html_content_type'));
        add_filter('wp_mail_from', array($this, 'set_mail_from'));
        add_filter('wp_mail_from_name', array($this, 'set_mail_from_name'));
    }

    /**
     * Create log table
     */
    public function create_log_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$this->log_table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            report_id bigint(20) DEFAULT NULL,
            recipients text NOT NULL,
            subject varchar(500) DEFAULT NULL,
            status varchar(20) DEFAULT NULL,
            error_message text DEFAULT NULL,
            attachment_path text DEFAULT NULL,
            sent_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_report_id (report_id),
            KEY idx_status (status),
            KEY idx_sent_at (sent_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Send scheduled report
     *
     * @param int  $report_id Report ID
     * @param bool $is_test   Is test send
     * @return bool
     */
    public function send_scheduled_report($report_id, $is_test = false) {
        try {
            // Get report configuration
            $scheduler = WCAR_Scheduler::get_instance();
            $report = $scheduler->get_scheduled_report($report_id);

            if (!$report) {
                throw new Exception('Report not found');
            }

            // Check if report is active (unless it's a test)
            if (!$is_test && $report['status'] !== 'active') {
                throw new Exception('Report is not active');
            }

            // Generate report data
            $report_data = $this->generate_report_data($report);

            if (empty($report_data)) {
                throw new Exception('No data to report');
            }

            // Export report to file
            $attachment_path = $this->export_report_to_file($report, $report_data);

            if (!$attachment_path) {
                throw new Exception('Failed to generate report file');
            }

            // Check file size
            if (filesize($attachment_path) > $this->max_attachment_size) {
                // File too large, create download link instead
                $download_url = $this->create_download_link($attachment_path, $report_id);
                $attachment_path = null;
            } else {
                $download_url = null;
            }

            // Prepare email
            $email_data = $this->prepare_email_data($report, $report_data, $download_url, $is_test);

            // Send email
            $sent = $this->send_email(
                $report['recipients'],
                $email_data['subject'],
                $email_data['body'],
                $attachment_path ? array($attachment_path) : array()
            );

            // Log delivery
            $this->log_delivery($report_id, $report['recipients'], $email_data['subject'],
                               $sent ? 'success' : 'failed', $attachment_path);

            // Clean up temporary file if needed
            if ($attachment_path && file_exists($attachment_path)) {
                // Schedule cleanup after 1 hour
                wp_schedule_single_event(time() + HOUR_IN_SECONDS, 'wcar_cleanup_temp_file',
                                       array($attachment_path));
            }

            return $sent;

        } catch (Exception $e) {
            error_log('WCAR Email Report Error: ' . $e->getMessage());
            $this->log_delivery($report_id, $report['recipients'] ?? array(), '', 'error',
                              null, $e->getMessage());
            return false;
        }
    }

    /**
     * Generate report data
     *
     * @param array $report Report configuration
     * @return array
     */
    private function generate_report_data($report) {
        $data = array();

        // Parse parameters
        $params = $report['parameters'] ?? array();
        $start_date = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
        $end_date = $params['end_date'] ?? date('Y-m-d');

        // Get report data based on type
        switch ($report['report_type']) {
            case 'sales':
                $report_obj = new WCAR_Sales_Report();
                $data = $report_obj->get_report_data($start_date, $end_date);
                break;

            case 'customers':
                $report_obj = new WCAR_Customer_Report();
                $data = $report_obj->get_report_data($start_date, $end_date);
                break;

            case 'products':
                $report_obj = new WCAR_Product_Report();
                $data = $report_obj->get_report_data($start_date, $end_date);
                break;

            case 'revenue':
                $report_obj = new WCAR_Revenue_Report();
                $data = $report_obj->get_report_data($start_date, $end_date);
                break;

            case 'summary':
                // Generate summary report combining multiple reports
                $data = $this->generate_summary_report($start_date, $end_date);
                break;

            default:
                $data = apply_filters('wcar_email_report_data_' . $report['report_type'],
                                    array(), $params);
                break;
        }

        return $data;
    }

    /**
     * Generate summary report
     *
     * @param string $start_date Start date
     * @param string $end_date   End date
     * @return array
     */
    private function generate_summary_report($start_date, $end_date) {
        $summary = array();

        // Sales summary
        $sales_report = new WCAR_Sales_Report();
        $sales_data = $sales_report->get_summary($start_date, $end_date);
        $summary['sales'] = array(
            'total_orders' => $sales_data['total_orders'] ?? 0,
            'total_revenue' => $sales_data['total_revenue'] ?? 0,
            'average_order_value' => $sales_data['average_order_value'] ?? 0
        );

        // Customer summary
        $customer_report = new WCAR_Customer_Report();
        $customer_data = $customer_report->get_summary($start_date, $end_date);
        $summary['customers'] = array(
            'new_customers' => $customer_data['new_customers'] ?? 0,
            'returning_customers' => $customer_data['returning_customers'] ?? 0,
            'customer_lifetime_value' => $customer_data['average_ltv'] ?? 0
        );

        // Product summary
        $product_report = new WCAR_Product_Report();
        $product_data = $product_report->get_top_products($start_date, $end_date, 5);
        $summary['top_products'] = $product_data;

        return $summary;
    }

    /**
     * Export report to file
     *
     * @param array $report      Report configuration
     * @param array $report_data Report data
     * @return string|false File path or false
     */
    private function export_report_to_file($report, $report_data) {
        try {
            $upload_dir = wp_upload_dir();
            $temp_dir = $upload_dir['basedir'] . '/wcar-temp';

            // Create temp directory if not exists
            if (!file_exists($temp_dir)) {
                wp_mkdir_p($temp_dir);
                file_put_contents($temp_dir . '/.htaccess', 'deny from all');
            }

            // Generate filename
            $filename = sprintf(
                '%s-%s-%s.%s',
                sanitize_title($report['name']),
                $report['report_type'],
                date('Y-m-d'),
                $report['format']
            );

            $filepath = $temp_dir . '/' . $filename;

            // Export based on format
            require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-export.php';
            $exporter = WCAR_Export::get_instance();

            switch ($report['format']) {
                case 'csv':
                    $result = $exporter->export_to_csv($report_data, $filepath);
                    break;

                case 'xlsx':
                    $result = $exporter->export_to_xlsx($report_data, $filepath);
                    break;

                case 'pdf':
                    $options = array(
                        'title' => $report['name'],
                        'subtitle' => sprintf('Report Period: %s to %s',
                                            $report['parameters']['start_date'] ?? 'N/A',
                                            $report['parameters']['end_date'] ?? 'N/A')
                    );
                    $result = $exporter->export_to_pdf($report_data, $filepath, 'default', $options);
                    break;

                default:
                    return false;
            }

            return $result && file_exists($filepath) ? $filepath : false;

        } catch (Exception $e) {
            error_log('Export to file error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Create download link for large files
     *
     * @param string $filepath  File path
     * @param int    $report_id Report ID
     * @return string
     */
    private function create_download_link($filepath, $report_id) {
        // Generate secure download token
        $token = wp_generate_password(32, false);

        // Store token with expiration (24 hours)
        set_transient(
            'wcar_download_' . $token,
            array(
                'filepath' => $filepath,
                'report_id' => $report_id,
                'expires' => time() + DAY_IN_SECONDS
            ),
            DAY_IN_SECONDS
        );

        // Return download URL
        return add_query_arg(
            array(
                'action' => 'wcar_download_report',
                'token' => $token
            ),
            admin_url('admin-ajax.php')
        );
    }

    /**
     * Prepare email data
     *
     * @param array  $report       Report configuration
     * @param array  $report_data  Report data
     * @param string $download_url Download URL (if file too large)
     * @param bool   $is_test      Is test send
     * @return array
     */
    private function prepare_email_data($report, $report_data, $download_url = null, $is_test = false) {
        $subject_prefix = $is_test ? '[TEST] ' : '';
        $subject = $subject_prefix . sprintf(
            '%s - %s Report - %s',
            get_bloginfo('name'),
            ucwords(str_replace('_', ' ', $report['report_type'])),
            date('F j, Y')
        );

        // Build email body
        $body = $this->get_email_template($report, $report_data, $download_url, $is_test);

        return array(
            'subject' => $subject,
            'body' => $body
        );
    }

    /**
     * Get email template
     *
     * @param array  $report       Report configuration
     * @param array  $report_data  Report data
     * @param string $download_url Download URL
     * @param bool   $is_test      Is test
     * @return string
     */
    private function get_email_template($report, $report_data, $download_url = null, $is_test = false) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html($report['name']); ?></title>
            <style>
                body {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    max-width: 600px;
                    margin: 0 auto;
                    padding: 20px;
                }
                .header {
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    color: white;
                    padding: 30px;
                    text-align: center;
                    border-radius: 10px 10px 0 0;
                }
                .header h1 {
                    margin: 0;
                    font-size: 24px;
                }
                .header p {
                    margin: 10px 0 0 0;
                    opacity: 0.9;
                }
                .content {
                    background: white;
                    padding: 30px;
                    border: 1px solid #e1e8ed;
                    border-top: none;
                }
                .test-notice {
                    background: #fff3cd;
                    border: 1px solid #ffc107;
                    color: #856404;
                    padding: 10px;
                    border-radius: 5px;
                    margin-bottom: 20px;
                }
                .summary-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
                    gap: 20px;
                    margin: 20px 0;
                }
                .summary-item {
                    background: #f8f9fa;
                    padding: 15px;
                    border-radius: 5px;
                    text-align: center;
                }
                .summary-value {
                    font-size: 24px;
                    font-weight: bold;
                    color: #667eea;
                }
                .summary-label {
                    font-size: 12px;
                    color: #6c757d;
                    margin-top: 5px;
                }
                .button {
                    display: inline-block;
                    padding: 12px 30px;
                    background: #667eea;
                    color: white;
                    text-decoration: none;
                    border-radius: 5px;
                    margin: 20px 0;
                }
                .button:hover {
                    background: #5a67d8;
                }
                .data-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin: 20px 0;
                }
                .data-table th {
                    background: #f8f9fa;
                    padding: 10px;
                    text-align: left;
                    font-weight: 600;
                    border-bottom: 2px solid #dee2e6;
                }
                .data-table td {
                    padding: 10px;
                    border-bottom: 1px solid #dee2e6;
                }
                .footer {
                    background: #f8f9fa;
                    padding: 20px;
                    text-align: center;
                    border-radius: 0 0 10px 10px;
                    border: 1px solid #e1e8ed;
                    border-top: none;
                    color: #6c757d;
                    font-size: 14px;
                }
                .footer a {
                    color: #667eea;
                    text-decoration: none;
                }
            </style>
        </head>
        <body>
            <div class="header">
                <h1><?php echo esc_html(get_bloginfo('name')); ?></h1>
                <p><?php echo esc_html($report['name']); ?></p>
            </div>

            <div class="content">
                <?php if ($is_test): ?>
                <div class="test-notice">
                    <strong>Test Report:</strong> This is a test email for your scheduled report.
                </div>
                <?php endif; ?>

                <h2>Report Summary</h2>
                <p>Report Period: <?php
                    echo esc_html($report['parameters']['start_date'] ?? 'N/A');
                    echo ' to ';
                    echo esc_html($report['parameters']['end_date'] ?? 'N/A');
                ?></p>

                <?php if ($report['report_type'] === 'summary' && is_array($report_data)): ?>
                    <!-- Summary Report Display -->
                    <?php if (isset($report_data['sales'])): ?>
                    <h3>Sales Overview</h3>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-value">
                                <?php echo esc_html($report_data['sales']['total_orders']); ?>
                            </div>
                            <div class="summary-label">Total Orders</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-value">
                                <?php echo wc_price($report_data['sales']['total_revenue']); ?>
                            </div>
                            <div class="summary-label">Total Revenue</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-value">
                                <?php echo wc_price($report_data['sales']['average_order_value']); ?>
                            </div>
                            <div class="summary-label">Average Order Value</div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($report_data['customers'])): ?>
                    <h3>Customer Insights</h3>
                    <div class="summary-grid">
                        <div class="summary-item">
                            <div class="summary-value">
                                <?php echo esc_html($report_data['customers']['new_customers']); ?>
                            </div>
                            <div class="summary-label">New Customers</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-value">
                                <?php echo esc_html($report_data['customers']['returning_customers']); ?>
                            </div>
                            <div class="summary-label">Returning Customers</div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($report_data['top_products'])): ?>
                    <h3>Top Products</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($report_data['top_products'], 0, 5) as $product): ?>
                            <tr>
                                <td><?php echo esc_html($product['name'] ?? 'N/A'); ?></td>
                                <td><?php echo esc_html($product['quantity'] ?? 0); ?></td>
                                <td><?php echo wc_price($product['revenue'] ?? 0); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- Generic Report Display -->
                    <p>Your <?php echo esc_html($report['report_type']); ?> report has been generated
                       with <?php echo count($report_data); ?> records.</p>
                <?php endif; ?>

                <?php if ($download_url): ?>
                    <p><strong>Note:</strong> The report file was too large to attach to this email.
                       Please use the link below to download your report.</p>
                    <p style="text-align: center;">
                        <a href="<?php echo esc_url($download_url); ?>" class="button">
                            Download Report
                        </a>
                    </p>
                    <p style="font-size: 12px; color: #6c757d;">
                        This download link will expire in 24 hours.
                    </p>
                <?php else: ?>
                    <p>The full report is attached to this email in <?php
                       echo strtoupper($report['format']); ?> format.</p>
                <?php endif; ?>
            </div>

            <div class="footer">
                <p>
                    This automated report was generated by WooCommerce Advanced Reports.<br>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wcar-scheduled-reports')); ?>">
                        Manage Your Scheduled Reports
                    </a>
                </p>
                <p style="font-size: 12px; margin-top: 10px;">
                    To unsubscribe from this report, please contact your administrator.
                </p>
            </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    /**
     * Send email
     *
     * @param array  $recipients  Recipients
     * @param string $subject     Subject
     * @param string $body        Body
     * @param array  $attachments Attachments
     * @return bool
     */
    private function send_email($recipients, $subject, $body, $attachments = array()) {
        // Ensure recipients is an array
        if (!is_array($recipients)) {
            $recipients = array($recipients);
        }

        // Filter valid email addresses
        $recipients = array_filter($recipients, 'is_email');

        if (empty($recipients)) {
            return false;
        }

        // Set up headers
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $this->get_from_name() . ' <' . $this->get_from_email() . '>'
        );

        // Send email
        $sent = wp_mail($recipients, $subject, $body, $headers, $attachments);

        // Reset content type
        remove_filter('wp_mail_content_type', array($this, 'set_html_content_type'));

        return $sent;
    }

    /**
     * Set HTML content type
     *
     * @return string
     */
    public function set_html_content_type() {
        return 'text/html';
    }

    /**
     * Set mail from
     *
     * @param string $from_email From email
     * @return string
     */
    public function set_mail_from($from_email) {
        $admin_email = get_option('admin_email');
        return $admin_email ?: $from_email;
    }

    /**
     * Set mail from name
     *
     * @param string $from_name From name
     * @return string
     */
    public function set_mail_from_name($from_name) {
        return get_bloginfo('name') . ' Reports';
    }

    /**
     * Get from email
     *
     * @return string
     */
    private function get_from_email() {
        return get_option('admin_email');
    }

    /**
     * Get from name
     *
     * @return string
     */
    private function get_from_name() {
        return get_bloginfo('name') . ' Reports';
    }

    /**
     * Log delivery
     *
     * @param int    $report_id       Report ID
     * @param array  $recipients      Recipients
     * @param string $subject         Subject
     * @param string $status          Status
     * @param string $attachment_path Attachment path
     * @param string $error_message   Error message
     */
    private function log_delivery($report_id, $recipients, $subject, $status,
                                 $attachment_path = null, $error_message = null) {
        global $wpdb;

        $wpdb->insert(
            $this->log_table,
            array(
                'report_id' => $report_id,
                'recipients' => is_array($recipients) ? implode(',', $recipients) : $recipients,
                'subject' => $subject,
                'status' => $status,
                'attachment_path' => $attachment_path,
                'error_message' => $error_message
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s')
        );
    }

    /**
     * Get delivery logs
     *
     * @param int $report_id Report ID (optional)
     * @param int $limit     Limit
     * @return array
     */
    public function get_delivery_logs($report_id = null, $limit = 50) {
        global $wpdb;

        $sql = "SELECT * FROM {$this->log_table}";

        if ($report_id) {
            $sql .= $wpdb->prepare(" WHERE report_id = %d", $report_id);
        }

        $sql .= " ORDER BY sent_at DESC";

        if ($limit > 0) {
            $sql .= $wpdb->prepare(" LIMIT %d", $limit);
        }

        return $wpdb->get_results($sql, ARRAY_A);
    }

    /**
     * Clean old logs
     *
     * @param int $days Days to keep logs
     */
    public function clean_old_logs($days = 30) {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->log_table}
                WHERE sent_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
                $days
            )
        );
    }

    /**
     * Send multiple reports
     *
     * @param array $report_ids Report IDs
     * @return array Results
     */
    public function send_multiple_reports($report_ids) {
        $results = array();

        foreach ($report_ids as $report_id) {
            $results[$report_id] = $this->send_scheduled_report($report_id);

            // Add delay to prevent rate limiting
            if (count($report_ids) > 1) {
                sleep(2);
            }
        }

        return $results;
    }
}

// Initialize
WCAR_Email_Reports::get_instance();