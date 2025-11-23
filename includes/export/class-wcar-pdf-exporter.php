<?php
/**
 * PDF Exporter Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Export
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_PDF_Exporter class
 */
class WCAR_PDF_Exporter {
    /**
     * PDF templates directory
     *
     * @var string
     */
    private $templates_dir;

    /**
     * Default template
     *
     * @var string
     */
    private $default_template = 'default';

    /**
     * Page settings
     *
     * @var array
     */
    private $page_settings = array(
        'orientation' => 'P', // Portrait
        'unit' => 'mm',
        'size' => 'A4',
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 20,
        'margin_bottom' => 20
    );

    /**
     * Logo settings
     *
     * @var array
     */
    private $logo_settings = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->templates_dir = WCAR_PLUGIN_DIR . 'templates/pdf/';
        $this->init_logo_settings();
    }

    /**
     * Initialize logo settings
     */
    private function init_logo_settings() {
        $custom_logo_id = get_theme_mod('custom_logo');
        if ($custom_logo_id) {
            $logo_url = wp_get_attachment_url($custom_logo_id);
            if ($logo_url) {
                $this->logo_settings = array(
                    'url' => $logo_url,
                    'width' => 40,
                    'height' => 0 // Auto height
                );
            }
        }
    }

    /**
     * Export data to PDF
     *
     * @param array  $data     Data to export
     * @param string $filename Filename or filepath
     * @param string $template Template name
     * @param array  $options  Options
     * @return bool|string
     */
    public function export($data, $filename, $template = 'default', $options = array()) {
        try {
            // Default options
            $defaults = array(
                'title' => get_bloginfo('name') . ' - Report',
                'subtitle' => date('F Y'),
                'show_logo' => true,
                'show_header' => true,
                'show_footer' => true,
                'orientation' => 'P', // P = Portrait, L = Landscape
                'include_charts' => false,
                'charts_data' => array(),
                'summary' => array(),
                'branding' => array(
                    'primary_color' => '#4CAF50',
                    'secondary_color' => '#2C3E50',
                    'text_color' => '#333333'
                )
            );
            $options = wp_parse_args($options, $defaults);

            // Update orientation if needed
            if ($options['orientation'] !== 'P') {
                $this->page_settings['orientation'] = 'L';
            }

            // Generate PDF
            $pdf_content = $this->generate_pdf($data, $template, $options);

            // Check if this is a file path or download
            $is_file_path = strpos($filename, '/') !== false;

            if ($is_file_path) {
                return file_put_contents($filename, $pdf_content) !== false;
            } else {
                $this->send_download($pdf_content, $filename);
                return true;
            }

        } catch (Exception $e) {
            error_log('WCAR PDF Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate PDF content
     *
     * @param array  $data     Data
     * @param string $template Template
     * @param array  $options  Options
     * @return string
     */
    private function generate_pdf($data, $template, $options) {
        // Start output buffer
        ob_start();

        // Generate HTML content
        $html = $this->generate_html($data, $template, $options);

        // Use WordPress PDF generation or fallback to HTML
        if (class_exists('TCPDF') || class_exists('Dompdf\Dompdf')) {
            $pdf_content = $this->generate_with_library($html, $options);
        } else {
            // Fallback to HTML-based PDF
            $pdf_content = $this->generate_html_pdf($html, $options);
        }

        ob_end_clean();

        return $pdf_content;
    }

    /**
     * Generate HTML content
     *
     * @param array  $data     Data
     * @param string $template Template
     * @param array  $options  Options
     * @return string
     */
    private function generate_html($data, $template, $options) {
        $html = '<!DOCTYPE html>';
        $html .= '<html>';
        $html .= '<head>';
        $html .= '<meta charset="UTF-8">';
        $html .= '<title>' . esc_html($options['title']) . '</title>';
        $html .= $this->get_pdf_styles($options);
        $html .= '</head>';
        $html .= '<body>';

        // Header
        if ($options['show_header']) {
            $html .= $this->generate_header($options);
        }

        // Content
        $html .= '<div class="content">';

        // Title section
        $html .= '<div class="report-title">';
        $html .= '<h1>' . esc_html($options['title']) . '</h1>';
        if (!empty($options['subtitle'])) {
            $html .= '<h2>' . esc_html($options['subtitle']) . '</h2>';
        }
        $html .= '</div>';

        // Summary section
        if (!empty($options['summary'])) {
            $html .= $this->generate_summary($options['summary']);
        }

        // Charts section
        if ($options['include_charts'] && !empty($options['charts_data'])) {
            $html .= $this->generate_charts_section($options['charts_data']);
        }

        // Data table
        $html .= $this->generate_data_table($data);

        $html .= '</div>'; // content

        // Footer
        if ($options['show_footer']) {
            $html .= $this->generate_footer($options);
        }

        $html .= '</body>';
        $html .= '</html>';

        return $html;
    }

    /**
     * Get PDF styles
     *
     * @param array $options Options
     * @return string
     */
    private function get_pdf_styles($options) {
        $primary_color = $options['branding']['primary_color'];
        $secondary_color = $options['branding']['secondary_color'];
        $text_color = $options['branding']['text_color'];

        $styles = '<style>
            @page { margin: 20mm; }
            body {
                font-family: Arial, sans-serif;
                font-size: 10pt;
                color: ' . $text_color . ';
                line-height: 1.6;
            }
            .header {
                border-bottom: 2px solid ' . $primary_color . ';
                padding-bottom: 10px;
                margin-bottom: 20px;
            }
            .logo {
                float: left;
                max-width: 150px;
                max-height: 60px;
            }
            .company-info {
                float: right;
                text-align: right;
                font-size: 9pt;
                color: #666;
            }
            .report-title {
                text-align: center;
                margin: 30px 0;
            }
            .report-title h1 {
                color: ' . $secondary_color . ';
                font-size: 24pt;
                margin: 0 0 10px 0;
            }
            .report-title h2 {
                color: #666;
                font-size: 14pt;
                font-weight: normal;
                margin: 0;
            }
            .summary {
                background: #f9f9f9;
                border: 1px solid #ddd;
                border-radius: 5px;
                padding: 15px;
                margin: 20px 0;
            }
            .summary h3 {
                color: ' . $primary_color . ';
                margin-top: 0;
            }
            .summary-grid {
                display: table;
                width: 100%;
            }
            .summary-item {
                display: table-cell;
                text-align: center;
                padding: 10px;
            }
            .summary-value {
                font-size: 18pt;
                font-weight: bold;
                color: ' . $primary_color . ';
            }
            .summary-label {
                font-size: 10pt;
                color: #666;
                margin-top: 5px;
            }
            .chart-section {
                page-break-inside: avoid;
                margin: 20px 0;
            }
            .chart-container {
                text-align: center;
                padding: 20px;
                background: #fff;
                border: 1px solid #ddd;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
                page-break-inside: auto;
            }
            thead {
                background: ' . $primary_color . ';
                color: white;
            }
            th {
                padding: 10px;
                text-align: left;
                font-weight: bold;
            }
            td {
                padding: 8px;
                border-bottom: 1px solid #ddd;
            }
            tbody tr:nth-child(even) {
                background: #f9f9f9;
            }
            tbody tr:hover {
                background: #f0f0f0;
            }
            .number {
                text-align: right;
            }
            .currency {
                text-align: right;
                font-weight: bold;
            }
            .date {
                text-align: center;
            }
            .footer {
                margin-top: 30px;
                padding-top: 10px;
                border-top: 1px solid #ddd;
                font-size: 9pt;
                color: #666;
            }
            .footer-left {
                float: left;
            }
            .footer-right {
                float: right;
            }
            .page-break {
                page-break-before: always;
            }
            .clearfix::after {
                content: "";
                display: table;
                clear: both;
            }
        </style>';

        return $styles;
    }

    /**
     * Generate header
     *
     * @param array $options Options
     * @return string
     */
    private function generate_header($options) {
        $html = '<div class="header clearfix">';

        // Logo
        if ($options['show_logo'] && !empty($this->logo_settings['url'])) {
            $html .= '<img src="' . esc_url($this->logo_settings['url']) . '" class="logo" alt="Logo">';
        }

        // Company info
        $html .= '<div class="company-info">';
        $html .= '<strong>' . get_bloginfo('name') . '</strong><br>';
        $html .= get_bloginfo('description') . '<br>';
        $html .= 'Generated: ' . current_time('F j, Y g:i A');
        $html .= '</div>';

        $html .= '</div>';

        return $html;
    }

    /**
     * Generate summary
     *
     * @param array $summary Summary data
     * @return string
     */
    private function generate_summary($summary) {
        $html = '<div class="summary">';
        $html .= '<h3>Summary</h3>';
        $html .= '<div class="summary-grid">';

        foreach ($summary as $item) {
            $html .= '<div class="summary-item">';
            $html .= '<div class="summary-value">' . esc_html($item['value']) . '</div>';
            $html .= '<div class="summary-label">' . esc_html($item['label']) . '</div>';
            $html .= '</div>';
        }

        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Generate charts section
     *
     * @param array $charts_data Charts data
     * @return string
     */
    private function generate_charts_section($charts_data) {
        $html = '<div class="chart-section">';

        foreach ($charts_data as $chart) {
            $html .= '<div class="chart-container">';
            $html .= '<h3>' . esc_html($chart['title']) . '</h3>';

            // In a real implementation, we would convert chart data to image
            // For now, we'll create a simple table representation
            $html .= $this->generate_chart_table($chart['data']);

            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Generate chart table
     *
     * @param array $data Chart data
     * @return string
     */
    private function generate_chart_table($data) {
        $html = '<table style="width: auto; margin: 0 auto;">';
        $html .= '<thead><tr>';

        // Headers
        if (!empty($data) && is_array($data[0])) {
            foreach (array_keys($data[0]) as $key) {
                $html .= '<th>' . esc_html($this->format_header_label($key)) . '</th>';
            }
        }

        $html .= '</tr></thead>';
        $html .= '<tbody>';

        foreach ($data as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>' . esc_html($value) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody>';
        $html .= '</table>';

        return $html;
    }

    /**
     * Generate data table
     *
     * @param array $data Data
     * @return string
     */
    private function generate_data_table($data) {
        if (empty($data)) {
            return '<p>No data available</p>';
        }

        $html = '<table>';
        $html .= '<thead><tr>';

        // Headers
        if (is_array($data[0])) {
            foreach (array_keys($data[0]) as $key) {
                $class = $this->get_column_class($key);
                $html .= '<th class="' . $class . '">' . esc_html($this->format_header_label($key)) . '</th>';
            }
        }

        $html .= '</tr></thead>';
        $html .= '<tbody>';

        // Data rows
        foreach ($data as $row) {
            $html .= '<tr>';
            foreach ($row as $key => $value) {
                $class = $this->get_column_class($key);
                $formatted_value = $this->format_cell_value($value, $key);
                $html .= '<td class="' . $class . '">' . esc_html($formatted_value) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody>';
        $html .= '</table>';

        return $html;
    }

    /**
     * Generate footer
     *
     * @param array $options Options
     * @return string
     */
    private function generate_footer($options) {
        $html = '<div class="footer clearfix">';
        $html .= '<div class="footer-left">';
        $html .= 'Powered by WooCommerce Advanced Reports';
        $html .= '</div>';
        $html .= '<div class="footer-right">';
        $html .= 'Page <span class="pagenum"></span>';
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Format header label
     *
     * @param string $key Key
     * @return string
     */
    private function format_header_label($key) {
        $label = str_replace('_', ' ', $key);
        $label = ucwords($label);
        return $label;
    }

    /**
     * Format cell value
     *
     * @param mixed  $value Value
     * @param string $key   Key
     * @return string
     */
    private function format_cell_value($value, $key = '') {
        if (is_null($value)) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }

        // Format dates
        if ($this->is_date_field($key)) {
            return $this->format_date($value);
        }

        // Format currency
        if ($this->is_currency_field($key)) {
            return wc_price($value);
        }

        return $value;
    }

    /**
     * Get column class
     *
     * @param string $key Key
     * @return string
     */
    private function get_column_class($key) {
        if ($this->is_currency_field($key)) {
            return 'currency';
        }

        if ($this->is_date_field($key)) {
            return 'date';
        }

        if (is_numeric($key)) {
            return 'number';
        }

        return 'text';
    }

    /**
     * Check if field is a date field
     *
     * @param string $key Field key
     * @return bool
     */
    private function is_date_field($key) {
        $date_fields = array(
            'date', 'created', 'modified', 'completed', 'paid',
            'date_created', 'date_modified', 'date_completed', 'date_paid'
        );

        foreach ($date_fields as $field) {
            if (stripos($key, $field) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if field is a currency field
     *
     * @param string $key Field key
     * @return bool
     */
    private function is_currency_field($key) {
        $currency_fields = array(
            'total', 'subtotal', 'amount', 'price', 'cost',
            'revenue', 'sales', 'tax', 'shipping', 'discount'
        );

        foreach ($currency_fields as $field) {
            if (stripos($key, $field) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format date
     *
     * @param string $date Date
     * @return string
     */
    private function format_date($date) {
        if (empty($date) || $date === '0000-00-00 00:00:00') {
            return '';
        }

        $timestamp = is_numeric($date) ? $date : strtotime($date);
        if ($timestamp) {
            return date(get_option('date_format'), $timestamp);
        }

        return $date;
    }

    /**
     * Generate with library
     *
     * @param string $html    HTML
     * @param array  $options Options
     * @return string
     */
    private function generate_with_library($html, $options) {
        // This would use TCPDF or Dompdf if available
        // For now, return HTML as fallback
        return $html;
    }

    /**
     * Generate HTML PDF (fallback)
     *
     * @param string $html    HTML
     * @param array  $options Options
     * @return string
     */
    private function generate_html_pdf($html, $options) {
        // This is a simplified version that returns HTML
        // In production, you would use a proper PDF library
        return $html;
    }

    /**
     * Send download
     *
     * @param string $content  Content
     * @param string $filename Filename
     */
    private function send_download($content, $filename) {
        // Ensure filename has .pdf extension
        if (!preg_match('/\.pdf$/i', $filename)) {
            $filename .= '.pdf';
        }

        // For demo, we'll send as HTML with PDF headers
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $content;
        exit;
    }

    /**
     * Download data
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    public function download($data, $filename) {
        $this->export($data, $filename, 'default', array());
    }

    /**
     * Set page settings
     *
     * @param array $settings Page settings
     */
    public function set_page_settings($settings) {
        $this->page_settings = array_merge($this->page_settings, $settings);
    }

    /**
     * Set logo
     *
     * @param string $url    Logo URL
     * @param int    $width  Width
     * @param int    $height Height
     */
    public function set_logo($url, $width = 40, $height = 0) {
        $this->logo_settings = array(
            'url' => $url,
            'width' => $width,
            'height' => $height
        );
    }
}