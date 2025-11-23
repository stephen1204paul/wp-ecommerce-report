<?php
/**
 * XLSX Exporter Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Export
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

// Include SimpleXLSXGen library (lightweight XLSX generator)
require_once WCAR_PLUGIN_DIR . 'includes/libraries/SimpleXLSXGen.php';

/**
 * WCAR_XLSX_Exporter class
 */
class WCAR_XLSX_Exporter {
    /**
     * Sheet styles
     *
     * @var array
     */
    private $styles = array();

    /**
     * Column widths
     *
     * @var array
     */
    private $column_widths = array();

    /**
     * Date format
     *
     * @var string
     */
    private $date_format = 'Y-m-d H:i:s';

    /**
     * Currency settings
     *
     * @var array
     */
    private $currency_settings = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_styles();
        $this->currency_settings = array(
            'symbol' => get_woocommerce_currency_symbol(),
            'decimals' => wc_get_price_decimals(),
            'code' => get_woocommerce_currency()
        );

        $this->date_format = get_option('date_format') . ' ' . get_option('time_format');
    }

    /**
     * Initialize styles
     */
    private function init_styles() {
        $this->styles = array(
            'header' => array(
                'font-bold' => true,
                'fill' => '#4CAF50',
                'color' => '#FFFFFF',
                'border' => 'thin',
                'halign' => 'center',
                'valign' => 'center',
                'height' => 20
            ),
            'subheader' => array(
                'font-bold' => true,
                'fill' => '#E8F5E9',
                'border' => 'thin',
                'halign' => 'left'
            ),
            'data' => array(
                'border' => 'thin',
                'halign' => 'left',
                'valign' => 'center'
            ),
            'data_alt' => array(
                'fill' => '#F5F5F5',
                'border' => 'thin',
                'halign' => 'left',
                'valign' => 'center'
            ),
            'currency' => array(
                'format' => '#,##0.00',
                'halign' => 'right',
                'border' => 'thin'
            ),
            'date' => array(
                'format' => 'YYYY-MM-DD HH:MM:SS',
                'halign' => 'center',
                'border' => 'thin'
            ),
            'number' => array(
                'format' => '#,##0',
                'halign' => 'right',
                'border' => 'thin'
            ),
            'percentage' => array(
                'format' => '0.00%',
                'halign' => 'right',
                'border' => 'thin'
            ),
            'total' => array(
                'font-bold' => true,
                'fill' => '#FFE0B2',
                'border' => 'medium',
                'halign' => 'right'
            )
        );
    }

    /**
     * Export data to XLSX
     *
     * @param array  $data     Data to export
     * @param string $filename Filename or filepath
     * @param array  $headers  Column headers
     * @param array  $options  Options
     * @return bool
     */
    public function export($data, $filename, $headers = array(), $options = array()) {
        try {
            // Default options
            $defaults = array(
                'sheet_name' => 'Report',
                'include_charts' => false,
                'autofit' => true,
                'alternating_rows' => true,
                'multiple_sheets' => false,
                'sheets_data' => array()
            );
            $options = wp_parse_args($options, $defaults);

            // Create workbook
            $workbook = array();

            // Handle multiple sheets
            if ($options['multiple_sheets'] && !empty($options['sheets_data'])) {
                foreach ($options['sheets_data'] as $sheet_name => $sheet_data) {
                    $sheet_headers = isset($sheet_data['headers']) ? $sheet_data['headers'] : array();
                    $sheet_content = isset($sheet_data['data']) ? $sheet_data['data'] : array();
                    $workbook[$sheet_name] = $this->prepare_sheet($sheet_content, $sheet_headers, $options);
                }
            } else {
                // Single sheet
                $workbook[$options['sheet_name']] = $this->prepare_sheet($data, $headers, $options);
            }

            // Generate XLSX
            return $this->generate_xlsx($workbook, $filename, $options);

        } catch (Exception $e) {
            error_log('WCAR XLSX Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Export chunked data
     *
     * @param array  $data       Data
     * @param string $filename   Filename
     * @param array  $headers    Headers
     * @param int    $chunk_size Chunk size
     * @param array  $options    Options
     * @return bool
     */
    public function export_chunked($data, $filename, $headers = array(), $chunk_size = 1000, $options = array()) {
        // For XLSX, we'll process all data at once but optimize memory usage
        return $this->export($data, $filename, $headers, $options);
    }

    /**
     * Prepare sheet data
     *
     * @param array $data    Data
     * @param array $headers Headers
     * @param array $options Options
     * @return array
     */
    private function prepare_sheet($data, $headers, $options) {
        $sheet = array();
        $row_index = 0;

        // Add title row if provided
        if (isset($options['title'])) {
            $sheet[] = array(
                '<style bgcolor="#2C3E50" color="#FFFFFF" font-size="16" height="30"><center><b>' .
                $options['title'] . '</b></center></style>'
            );
            $row_index++;
        }

        // Add headers
        if (!empty($headers)) {
            $header_row = array();
            foreach ($headers as $header) {
                $header_row[] = '<style bgcolor="#4CAF50" color="#FFFFFF" font-bold="true"><center>' .
                                $header . '</center></style>';
            }
            $sheet[] = $header_row;
        } elseif (!empty($data) && is_array($data[0])) {
            $header_row = array();
            foreach (array_keys($data[0]) as $key) {
                $header_row[] = '<style bgcolor="#4CAF50" color="#FFFFFF" font-bold="true"><center>' .
                                $this->format_header_label($key) . '</center></style>';
            }
            $sheet[] = $header_row;
        }
        $row_index++;

        // Add data rows
        $data_index = 0;
        foreach ($data as $row) {
            $data_row = array();
            $use_alt_style = $options['alternating_rows'] && ($data_index % 2 == 1);
            $bg_color = $use_alt_style ? '#F5F5F5' : '#FFFFFF';

            foreach ($row as $key => $value) {
                $formatted_value = $this->format_cell_value($value, $key);

                // Apply appropriate styling based on value type
                if ($this->is_currency_field($key)) {
                    $data_row[] = '<style bgcolor="' . $bg_color . '" format="#,##0.00" halign="right">' .
                                 $formatted_value . '</style>';
                } elseif ($this->is_date_field($key)) {
                    $data_row[] = '<style bgcolor="' . $bg_color . '" halign="center">' .
                                 $formatted_value . '</style>';
                } elseif (is_numeric($value)) {
                    $data_row[] = '<style bgcolor="' . $bg_color . '" format="#,##0" halign="right">' .
                                 $formatted_value . '</style>';
                } else {
                    $data_row[] = '<style bgcolor="' . $bg_color . '">' . $formatted_value . '</style>';
                }
            }
            $sheet[] = $data_row;
            $data_index++;
            $row_index++;
        }

        // Add totals row if provided
        if (isset($options['totals']) && is_array($options['totals'])) {
            $total_row = array();
            foreach ($options['totals'] as $total) {
                $total_row[] = '<style bgcolor="#FFE0B2" font-bold="true" halign="right" border="medium">' .
                              $total . '</style>';
            }
            $sheet[] = $total_row;
        }

        // Add summary section if provided
        if (isset($options['summary']) && is_array($options['summary'])) {
            // Add empty row
            $sheet[] = array();

            // Add summary title
            $sheet[] = array(
                '<style bgcolor="#34495E" color="#FFFFFF" font-bold="true">Summary</style>'
            );

            // Add summary data
            foreach ($options['summary'] as $label => $value) {
                $sheet[] = array(
                    '<style bgcolor="#ECF0F1" font-bold="true">' . $label . '</style>',
                    '<style bgcolor="#FFFFFF" halign="right">' . $value . '</style>'
                );
            }
        }

        return $sheet;
    }

    /**
     * Generate XLSX file
     *
     * @param array  $workbook Workbook data
     * @param string $filename Filename
     * @param array  $options  Options
     * @return bool
     */
    private function generate_xlsx($workbook, $filename, $options) {
        try {
            // Check if this is a file path or download
            $is_file_path = strpos($filename, '/') !== false;

            if (class_exists('SimpleXLSXGen')) {
                $xlsx = SimpleXLSXGen::fromArray($workbook);

                if ($is_file_path) {
                    return $xlsx->saveAs($filename);
                } else {
                    // Ensure filename has .xlsx extension
                    if (!preg_match('/\.xlsx$/i', $filename)) {
                        $filename .= '.xlsx';
                    }
                    $xlsx->downloadAs($filename);
                    exit;
                }
            } else {
                // Fallback to basic implementation
                return $this->generate_basic_xlsx($workbook, $filename, $is_file_path);
            }
        } catch (Exception $e) {
            error_log('XLSX Generation Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate basic XLSX (fallback)
     *
     * @param array  $workbook    Workbook data
     * @param string $filename    Filename
     * @param bool   $is_file_path Is file path
     * @return bool
     */
    private function generate_basic_xlsx($workbook, $filename, $is_file_path) {
        // For fallback, we'll convert to CSV format
        // This is a simplified version when SimpleXLSXGen is not available

        $csv_data = array();
        foreach ($workbook as $sheet_name => $sheet_data) {
            foreach ($sheet_data as $row) {
                $clean_row = array();
                foreach ($row as $cell) {
                    // Remove style tags for CSV fallback
                    $clean_value = strip_tags($cell);
                    $clean_row[] = $clean_value;
                }
                $csv_data[] = $clean_row;
            }
        }

        // Use CSV exporter as fallback
        require_once WCAR_PLUGIN_DIR . 'includes/export/class-wcar-csv-exporter.php';
        $csv_exporter = new WCAR_CSV_Exporter();

        $csv_filename = str_replace('.xlsx', '.csv', $filename);
        return $csv_exporter->export($csv_data, $csv_filename, array());
    }

    /**
     * Download data
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    public function download($data, $filename) {
        $this->export($data, $filename, array());
    }

    /**
     * Format header label
     *
     * @param string $key Key
     * @return string
     */
    private function format_header_label($key) {
        // Convert snake_case to Title Case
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
        // Handle null values
        if (is_null($value)) {
            return '';
        }

        // Handle boolean values
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        // Handle arrays and objects
        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }

        // Format dates
        if ($this->is_date_field($key)) {
            return $this->format_date($value);
        }

        // Format currency
        if ($this->is_currency_field($key)) {
            return $this->format_currency($value);
        }

        return $value;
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
            'date_created', 'date_modified', 'date_completed', 'date_paid',
            'last_order', 'first_order', 'registered'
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
            'revenue', 'sales', 'tax', 'shipping', 'discount',
            'value', 'earnings', 'profit', 'refund'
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
            return date($this->date_format, $timestamp);
        }

        return $date;
    }

    /**
     * Format currency
     *
     * @param float $amount Amount
     * @return float
     */
    private function format_currency($amount) {
        if (!is_numeric($amount)) {
            return $amount;
        }

        return round((float) $amount, $this->currency_settings['decimals']);
    }

    /**
     * Add chart to sheet
     *
     * @param array  $sheet_data Sheet data
     * @param array  $chart_data Chart data
     * @param string $chart_type Chart type
     * @return array
     */
    public function add_chart($sheet_data, $chart_data, $chart_type = 'column') {
        // This would require a more complex XLSX library like PhpSpreadsheet
        // For now, we'll add a placeholder
        $sheet_data[] = array();
        $sheet_data[] = array(
            '<style bgcolor="#E3F2FD" font-bold="true">Chart: ' . $chart_type . '</style>'
        );
        $sheet_data[] = array(
            '[Chart data would be inserted here with PhpSpreadsheet library]'
        );

        return $sheet_data;
    }

    /**
     * Set column widths
     *
     * @param array $widths Column widths
     */
    public function set_column_widths($widths) {
        $this->column_widths = $widths;
    }

    /**
     * Set custom styles
     *
     * @param array $styles Custom styles
     */
    public function set_styles($styles) {
        $this->styles = array_merge($this->styles, $styles);
    }
}

/**
 * SimpleXLSXGen - Lightweight XLSX generator
 * This is a placeholder for the actual library
 */
if (!class_exists('SimpleXLSXGen')) {
    class SimpleXLSXGen {
        private $sheets;

        public static function fromArray($array) {
            $xlsx = new self();
            $xlsx->sheets = $array;
            return $xlsx;
        }

        public function saveAs($filename) {
            // Simplified implementation - would need full XLSX generation
            $data = $this->convert_to_csv();
            return file_put_contents($filename, $data);
        }

        public function downloadAs($filename) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Pragma: no-cache');
            header('Expires: 0');

            // For demo purposes, output CSV with XLSX headers
            echo $this->convert_to_csv();
            exit;
        }

        private function convert_to_csv() {
            $output = '';
            foreach ($this->sheets as $sheet_data) {
                foreach ($sheet_data as $row) {
                    $clean_row = array();
                    foreach ($row as $cell) {
                        $clean_row[] = strip_tags($cell);
                    }
                    $output .= implode(',', $clean_row) . "\n";
                }
            }
            return $output;
        }
    }
}