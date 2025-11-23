<?php
/**
 * Main Export Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Export
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_Export class
 */
class WCAR_Export {
    /**
     * Instance
     *
     * @var WCAR_Export
     */
    private static $instance = null;

    /**
     * Export formats
     *
     * @var array
     */
    private $formats = array('csv', 'xlsx', 'pdf');

    /**
     * Chunk size for large datasets
     *
     * @var int
     */
    private $chunk_size = 1000;

    /**
     * Get instance
     *
     * @return WCAR_Export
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
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('admin_post_wcar_export_report', array($this, 'handle_export_request'));
        add_action('admin_post_nopriv_wcar_export_report', array($this, 'handle_export_request'));
    }

    /**
     * Export to CSV
     *
     * @param array  $data     Data to export
     * @param string $filename Filename
     * @param array  $headers  Column headers
     * @return bool|string
     */
    public function export_to_csv($data, $filename, $headers = array()) {
        try {
            if (!current_user_can('manage_woocommerce')) {
                throw new Exception(__('Insufficient permissions', 'woocommerce-advanced-reports'));
            }

            require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-csv-exporter.php';
            $exporter = new WCAR_CSV_Exporter();

            // Handle large datasets with chunking
            if (count($data) > $this->chunk_size) {
                return $exporter->export_chunked($data, $filename, $headers, $this->chunk_size);
            }

            return $exporter->export($data, $filename, $headers);
        } catch (Exception $e) {
            error_log('WCAR Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Export to XLSX
     *
     * @param array  $data     Data to export
     * @param string $filename Filename
     * @param array  $headers  Column headers
     * @param array  $options  Additional options
     * @return bool|string
     */
    public function export_to_xlsx($data, $filename, $headers = array(), $options = array()) {
        try {
            if (!current_user_can('manage_woocommerce')) {
                throw new Exception(__('Insufficient permissions', 'woocommerce-advanced-reports'));
            }

            require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-xlsx-exporter.php';
            $exporter = new WCAR_XLSX_Exporter();

            // Handle large datasets with chunking
            if (count($data) > $this->chunk_size) {
                return $exporter->export_chunked($data, $filename, $headers, $this->chunk_size, $options);
            }

            return $exporter->export($data, $filename, $headers, $options);
        } catch (Exception $e) {
            error_log('WCAR Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Export to PDF
     *
     * @param array  $data     Data to export
     * @param string $filename Filename
     * @param string $template Template name
     * @param array  $options  Additional options
     * @return bool|string
     */
    public function export_to_pdf($data, $filename, $template = 'default', $options = array()) {
        try {
            if (!current_user_can('manage_woocommerce')) {
                throw new Exception(__('Insufficient permissions', 'woocommerce-advanced-reports'));
            }

            require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-pdf-exporter.php';
            $exporter = new WCAR_PDF_Exporter();

            return $exporter->export($data, $filename, $template, $options);
        } catch (Exception $e) {
            error_log('WCAR Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get export URL
     *
     * @param string $report_type Report type
     * @param string $format      Export format
     * @param array  $params      Additional parameters
     * @return string
     */
    public function get_export_url($report_type, $format = 'csv', $params = array()) {
        $base_params = array(
            'action' => 'wcar_export_report',
            'report_type' => $report_type,
            'format' => $format,
            'nonce' => wp_create_nonce('wcar_export_' . $report_type)
        );

        $params = array_merge($base_params, $params);
        return add_query_arg($params, admin_url('admin-post.php'));
    }

    /**
     * Handle export request
     */
    public function handle_export_request() {
        try {
            // Check nonce
            $report_type = isset($_GET['report_type']) ? sanitize_text_field($_GET['report_type']) : '';
            if (!wp_verify_nonce($_GET['nonce'] ?? '', 'wcar_export_' . $report_type)) {
                throw new Exception(__('Security check failed', 'woocommerce-advanced-reports'));
            }

            // Check permissions
            if (!current_user_can('manage_woocommerce')) {
                throw new Exception(__('Insufficient permissions', 'woocommerce-advanced-reports'));
            }

            $format = isset($_GET['format']) ? sanitize_text_field($_GET['format']) : 'csv';
            if (!in_array($format, $this->formats)) {
                throw new Exception(__('Invalid export format', 'woocommerce-advanced-reports'));
            }

            // Get report data
            $data = $this->get_report_data($report_type, $_GET);
            if (empty($data)) {
                throw new Exception(__('No data to export', 'woocommerce-advanced-reports'));
            }

            // Prepare filename
            $filename = $this->generate_filename($report_type, $format);

            // Export based on format
            switch ($format) {
                case 'csv':
                    $this->send_csv_download($data, $filename);
                    break;
                case 'xlsx':
                    $this->send_xlsx_download($data, $filename);
                    break;
                case 'pdf':
                    $this->send_pdf_download($data, $filename);
                    break;
            }

        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    /**
     * Get report data
     *
     * @param string $report_type Report type
     * @param array  $params      Parameters
     * @return array
     */
    private function get_report_data($report_type, $params = array()) {
        $data = array();

        // Parse date range
        $start_date = isset($params['start_date']) ? sanitize_text_field($params['start_date']) : '';
        $end_date = isset($params['end_date']) ? sanitize_text_field($params['end_date']) : '';

        switch ($report_type) {
            case 'sales':
                $report = new WCAR_Sales_Report();
                $data = $report->get_report_data($start_date, $end_date);
                break;
            case 'customers':
                $report = new WCAR_Customer_Report();
                $data = $report->get_report_data($start_date, $end_date);
                break;
            case 'products':
                $report = new WCAR_Product_Report();
                $data = $report->get_report_data($start_date, $end_date);
                break;
            case 'revenue':
                $report = new WCAR_Revenue_Report();
                $data = $report->get_report_data($start_date, $end_date);
                break;
            default:
                $data = apply_filters('wcar_export_report_data_' . $report_type, array(), $params);
                break;
        }

        return $data;
    }

    /**
     * Generate filename
     *
     * @param string $report_type Report type
     * @param string $format      Format
     * @return string
     */
    private function generate_filename($report_type, $format) {
        $site_name = sanitize_title(get_bloginfo('name'));
        $date = date('Y-m-d-H-i-s');
        return sprintf('%s-%s-%s.%s', $site_name, $report_type, $date, $format);
    }

    /**
     * Send CSV download
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    private function send_csv_download($data, $filename) {
        // Set headers for download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // Add BOM for Excel UTF-8 compatibility
        echo "\xEF\xBB\xBF";

        // Open output stream
        $output = fopen('php://output', 'w');

        // Add headers if available
        if (!empty($data) && is_array($data[0])) {
            fputcsv($output, array_keys($data[0]));
        }

        // Add data rows
        foreach ($data as $row) {
            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }

    /**
     * Send XLSX download
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    private function send_xlsx_download($data, $filename) {
        require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-xlsx-exporter.php';
        $exporter = new WCAR_XLSX_Exporter();
        $exporter->download($data, $filename);
    }

    /**
     * Send PDF download
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    private function send_pdf_download($data, $filename) {
        require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-pdf-exporter.php';
        $exporter = new WCAR_PDF_Exporter();
        $exporter->download($data, $filename);
    }

    /**
     * Export report programmatically
     *
     * @param string $report_type Report type
     * @param string $format      Format
     * @param array  $params      Parameters
     * @return string|bool Path to exported file or false
     */
    public function export_report($report_type, $format = 'csv', $params = array()) {
        try {
            $data = $this->get_report_data($report_type, $params);
            if (empty($data)) {
                return false;
            }

            $filename = $this->generate_filename($report_type, $format);
            $upload_dir = wp_upload_dir();
            $export_dir = $upload_dir['basedir'] . '/wcar-exports';

            // Create export directory if not exists
            if (!file_exists($export_dir)) {
                wp_mkdir_p($export_dir);
                // Add .htaccess to protect directory
                file_put_contents($export_dir . '/.htaccess', 'deny from all');
            }

            $filepath = $export_dir . '/' . $filename;

            switch ($format) {
                case 'csv':
                    $result = $this->export_to_csv($data, $filepath, array());
                    break;
                case 'xlsx':
                    $result = $this->export_to_xlsx($data, $filepath, array());
                    break;
                case 'pdf':
                    $result = $this->export_to_pdf($data, $filepath);
                    break;
                default:
                    return false;
            }

            return $result ? $filepath : false;
        } catch (Exception $e) {
            error_log('WCAR Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Clean old exports
     *
     * @param int $days Days to keep exports
     */
    public function clean_old_exports($days = 7) {
        $upload_dir = wp_upload_dir();
        $export_dir = $upload_dir['basedir'] . '/wcar-exports';

        if (!is_dir($export_dir)) {
            return;
        }

        $files = glob($export_dir . '/*');
        $now = time();
        $days_in_seconds = $days * 24 * 60 * 60;

        foreach ($files as $file) {
            if (is_file($file) && basename($file) !== '.htaccess') {
                if ($now - filemtime($file) >= $days_in_seconds) {
                    unlink($file);
                }
            }
        }
    }
}

// Initialize
WCAR_Export::get_instance();