<?php
/**
 * CSV Exporter Class
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Export
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

/**
 * WCAR_CSV_Exporter class
 */
class WCAR_CSV_Exporter {
    /**
     * Memory limit for streaming
     *
     * @var int
     */
    private $memory_limit = 134217728; // 128MB

    /**
     * Stream chunk size
     *
     * @var int
     */
    private $stream_chunk_size = 1000;

    /**
     * Column mapping
     *
     * @var array
     */
    private $column_map = array();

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
        $this->currency_settings = array(
            'symbol' => get_woocommerce_currency_symbol(),
            'decimals' => wc_get_price_decimals(),
            'decimal_separator' => wc_get_price_decimal_separator(),
            'thousand_separator' => wc_get_price_thousand_separator(),
            'position' => get_option('woocommerce_currency_pos')
        );

        $this->date_format = get_option('date_format') . ' ' . get_option('time_format');
    }

    /**
     * Export data to CSV
     *
     * @param array  $data     Data to export
     * @param string $filename Filename or filepath
     * @param array  $headers  Column headers
     * @return bool
     */
    public function export($data, $filename, $headers = array()) {
        try {
            // Check if filename is a path or just a name
            $is_file_path = strpos($filename, '/') !== false;

            if ($is_file_path) {
                // Write to file
                return $this->write_to_file($data, $filename, $headers);
            } else {
                // Stream for download
                return $this->stream_download($data, $filename, $headers);
            }
        } catch (Exception $e) {
            error_log('WCAR CSV Export Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Export chunked data to CSV (for large datasets)
     *
     * @param array  $data       Data to export
     * @param string $filename   Filename
     * @param array  $headers    Column headers
     * @param int    $chunk_size Chunk size
     * @return bool
     */
    public function export_chunked($data, $filename, $headers = array(), $chunk_size = 1000) {
        try {
            // Check memory usage
            if (memory_get_usage() > $this->memory_limit) {
                return $this->stream_large_dataset($data, $filename, $headers, $chunk_size);
            }

            return $this->export($data, $filename, $headers);
        } catch (Exception $e) {
            error_log('WCAR CSV Export Chunked Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Stream large dataset
     *
     * @param array  $data       Data
     * @param string $filename   Filename
     * @param array  $headers    Headers
     * @param int    $chunk_size Chunk size
     * @return bool
     */
    private function stream_large_dataset($data, $filename, $headers, $chunk_size) {
        // Set headers for download
        $this->set_download_headers($filename);

        // Open output stream
        $output = fopen('php://output', 'w');

        // Add BOM for Excel UTF-8 compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

        // Write headers
        if (!empty($headers)) {
            fputcsv($output, $this->prepare_headers($headers));
        } elseif (!empty($data) && is_array($data[0])) {
            fputcsv($output, array_keys($data[0]));
        }

        // Process data in chunks
        $chunks = array_chunk($data, $chunk_size);
        foreach ($chunks as $chunk) {
            foreach ($chunk as $row) {
                fputcsv($output, $this->format_row($row));
            }
            // Clear memory
            unset($chunk);
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }

        fclose($output);
        exit;
    }

    /**
     * Write to file
     *
     * @param array  $data     Data
     * @param string $filepath File path
     * @param array  $headers  Headers
     * @return bool
     */
    private function write_to_file($data, $filepath, $headers) {
        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new Exception('Cannot create file: ' . $filepath);
        }

        // Add BOM for Excel UTF-8 compatibility
        fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

        // Write headers
        if (!empty($headers)) {
            fputcsv($handle, $this->prepare_headers($headers));
        } elseif (!empty($data) && is_array($data[0])) {
            fputcsv($handle, array_keys($data[0]));
        }

        // Write data
        foreach ($data as $row) {
            fputcsv($handle, $this->format_row($row));
        }

        fclose($handle);
        return true;
    }

    /**
     * Stream for download
     *
     * @param array  $data     Data
     * @param string $filename Filename
     * @param array  $headers  Headers
     * @return bool
     */
    private function stream_download($data, $filename, $headers) {
        $this->set_download_headers($filename);

        // Open output stream
        $output = fopen('php://output', 'w');

        // Add BOM for Excel UTF-8 compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

        // Write headers
        if (!empty($headers)) {
            fputcsv($output, $this->prepare_headers($headers));
        } elseif (!empty($data) && is_array($data[0])) {
            fputcsv($output, array_keys($data[0]));
        }

        // Write data
        foreach ($data as $row) {
            fputcsv($output, $this->format_row($row));
        }

        fclose($output);
        exit;
    }

    /**
     * Download data
     *
     * @param array  $data     Data
     * @param string $filename Filename
     */
    public function download($data, $filename) {
        $this->stream_download($data, $filename, array());
    }

    /**
     * Set download headers
     *
     * @param string $filename Filename
     */
    private function set_download_headers($filename) {
        // Clean any output buffers
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Ensure filename has .csv extension
        if (!preg_match('/\.csv$/i', $filename)) {
            $filename .= '.csv';
        }

        // Set headers
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Transfer-Encoding: binary');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    }

    /**
     * Prepare headers
     *
     * @param array $headers Headers
     * @return array
     */
    private function prepare_headers($headers) {
        if (is_array($headers) && !empty($headers)) {
            // If headers is associative array, use keys as column IDs and values as labels
            if (array_keys($headers) !== range(0, count($headers) - 1)) {
                $this->column_map = $headers;
                return array_values($headers);
            }
        }
        return $headers;
    }

    /**
     * Format row
     *
     * @param array $row Row data
     * @return array
     */
    private function format_row($row) {
        $formatted = array();

        foreach ($row as $key => $value) {
            // Apply column mapping if exists
            if (!empty($this->column_map) && isset($this->column_map[$key])) {
                $key = $this->column_map[$key];
            }

            // Format value based on type
            $formatted_value = $this->format_value($value, $key);
            $formatted[] = $formatted_value;
        }

        return $formatted;
    }

    /**
     * Format value
     *
     * @param mixed  $value Value
     * @param string $key   Column key
     * @return string
     */
    private function format_value($value, $key = '') {
        // Handle null values
        if (is_null($value)) {
            return '';
        }

        // Handle boolean values
        if (is_bool($value)) {
            return $value ? __('Yes', 'woocommerce-advanced-reports') : __('No', 'woocommerce-advanced-reports');
        }

        // Handle arrays and objects
        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }

        // Check if it's a date field
        if ($this->is_date_field($key)) {
            return $this->format_date($value);
        }

        // Check if it's a currency field
        if ($this->is_currency_field($key)) {
            return $this->format_currency($value);
        }

        // Escape special characters
        return $this->escape_value($value);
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
     * @param string $date Date string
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
     * @return string
     */
    private function format_currency($amount) {
        if (!is_numeric($amount)) {
            return $amount;
        }

        // Format number
        $formatted = number_format(
            $amount,
            $this->currency_settings['decimals'],
            $this->currency_settings['decimal_separator'],
            $this->currency_settings['thousand_separator']
        );

        // Add currency symbol
        switch ($this->currency_settings['position']) {
            case 'left':
                return $this->currency_settings['symbol'] . $formatted;
            case 'right':
                return $formatted . $this->currency_settings['symbol'];
            case 'left_space':
                return $this->currency_settings['symbol'] . ' ' . $formatted;
            case 'right_space':
                return $formatted . ' ' . $this->currency_settings['symbol'];
            default:
                return $formatted;
        }
    }

    /**
     * Escape value for CSV
     *
     * @param string $value Value
     * @return string
     */
    private function escape_value($value) {
        // Remove any control characters
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);

        // Escape formula injection
        if (preg_match('/^[=+\-@]/', $value)) {
            $value = "'" . $value;
        }

        return $value;
    }

    /**
     * Set column mapping
     *
     * @param array $map Column map (key => label)
     */
    public function set_column_map($map) {
        $this->column_map = $map;
    }

    /**
     * Set date format
     *
     * @param string $format Date format
     */
    public function set_date_format($format) {
        $this->date_format = $format;
    }

    /**
     * Set currency settings
     *
     * @param array $settings Currency settings
     */
    public function set_currency_settings($settings) {
        $this->currency_settings = array_merge($this->currency_settings, $settings);
    }
}