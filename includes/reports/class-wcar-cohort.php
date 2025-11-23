<?php
/**
 * Cohort Analysis Class
 *
 * Handles cohort analysis and retention metrics
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Reports
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cohort Analysis Class
 */
class WCAR_Cohort {

    /**
     * Constructor
     */
    public function __construct() {
        // Initialize
    }

    /**
     * Build cohort retention matrix
     *
     * @param array $date_range Date range for analysis
     * @param string $period Period type (month, week, day)
     * @return array Cohort matrix data
     */
    public function build_cohort_matrix( $date_range, $period = 'month' ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Get first purchase date for each customer
        $first_purchases = $this->get_customer_first_purchases( $start_date, $end_date );

        // Group customers into cohorts by acquisition period
        $cohorts = $this->group_customers_by_cohort( $first_purchases, $period );

        // Calculate retention for each cohort
        $matrix = array();
        foreach ( $cohorts as $cohort_key => $cohort_data ) {
            $matrix[ $cohort_key ] = $this->calculate_cohort_retention(
                $cohort_data['customers'],
                $cohort_data['start_date'],
                $end_date,
                $period
            );
        }

        return array(
            'matrix' => $matrix,
            'periods' => $this->get_period_labels( $period ),
            'cohort_sizes' => array_map( function( $c ) {
                return $c['total'];
            }, $cohorts )
        );
    }

    /**
     * Get customer first purchases
     *
     * @param string $start_date Start date
     * @param string $end_date End date
     * @return array Customer first purchase data
     */
    private function get_customer_first_purchases( $start_date, $end_date ) {
        global $wpdb;

        $query = $wpdb->prepare( "
            SELECT
                post_author as customer_id,
                MIN(post_date) as first_purchase_date
            FROM {$wpdb->posts}
            WHERE post_type = 'shop_order'
            AND post_status IN ('wc-completed', 'wc-processing')
            GROUP BY post_author
            HAVING first_purchase_date BETWEEN %s AND %s
        ", $start_date, $end_date );

        return $wpdb->get_results( $query, ARRAY_A );
    }

    /**
     * Group customers by cohort period
     *
     * @param array $first_purchases First purchase data
     * @param string $period Period type
     * @return array Grouped cohort data
     */
    private function group_customers_by_cohort( $first_purchases, $period ) {
        $cohorts = array();

        foreach ( $first_purchases as $purchase ) {
            $cohort_key = $this->get_cohort_key( $purchase['first_purchase_date'], $period );

            if ( ! isset( $cohorts[ $cohort_key ] ) ) {
                $cohorts[ $cohort_key ] = array(
                    'customers' => array(),
                    'total' => 0,
                    'start_date' => $this->get_period_start( $purchase['first_purchase_date'], $period ),
                    'label' => $this->format_cohort_label( $purchase['first_purchase_date'], $period )
                );
            }

            $cohorts[ $cohort_key ]['customers'][] = $purchase['customer_id'];
            $cohorts[ $cohort_key ]['total']++;
        }

        ksort( $cohorts );
        return $cohorts;
    }

    /**
     * Calculate retention percentages for a cohort
     *
     * @param array $customer_ids Customer IDs in cohort
     * @param string $cohort_start Cohort start date
     * @param string $analysis_end Analysis end date
     * @param string $period Period type
     * @return array Retention percentages by period
     */
    private function calculate_cohort_retention( $customer_ids, $cohort_start, $analysis_end, $period ) {
        global $wpdb;

        if ( empty( $customer_ids ) ) {
            return array();
        }

        $retention = array(
            'period_0' => 100, // 100% in acquisition period
        );

        // Calculate periods between cohort start and analysis end
        $max_periods = $this->calculate_periods_between( $cohort_start, $analysis_end, $period );

        for ( $i = 1; $i <= min( $max_periods, 12 ); $i++ ) {
            $period_start = $this->add_periods( $cohort_start, $i, $period );
            $period_end = $this->add_periods( $cohort_start, $i + 1, $period );

            if ( $period_start > $analysis_end ) {
                break;
            }

            // Count customers who made purchases in this period
            $customer_list = implode( ',', array_map( 'intval', $customer_ids ) );
            $query = $wpdb->prepare( "
                SELECT COUNT(DISTINCT post_author) as retained
                FROM {$wpdb->posts}
                WHERE post_type = 'shop_order'
                AND post_status IN ('wc-completed', 'wc-processing')
                AND post_author IN ($customer_list)
                AND post_date >= %s
                AND post_date < %s
            ", $period_start, $period_end );

            $retained = $wpdb->get_var( $query );
            $retention_rate = count( $customer_ids ) > 0
                ? round( ( $retained / count( $customer_ids ) ) * 100, 1 )
                : 0;

            $retention[ 'period_' . $i ] = $retention_rate;
        }

        return $retention;
    }

    /**
     * Calculate revenue by cohort over time
     *
     * @param array $date_range Date range
     * @param string $period Period type
     * @return array Revenue data by cohort
     */
    public function get_revenue_by_cohort( $date_range, $period = 'month' ) {
        global $wpdb;

        $start_date = $date_range['start'];
        $end_date = $date_range['end'];

        // Get first purchases and group by cohort
        $first_purchases = $this->get_customer_first_purchases( $start_date, $end_date );
        $cohorts = $this->group_customers_by_cohort( $first_purchases, $period );

        $revenue_data = array();

        foreach ( $cohorts as $cohort_key => $cohort_data ) {
            $customer_list = implode( ',', array_map( 'intval', $cohort_data['customers'] ) );

            if ( empty( $customer_list ) ) {
                continue;
            }

            // Get revenue for this cohort over time
            $query = $wpdb->prepare( "
                SELECT
                    %s as cohort,
                    DATE_FORMAT(posts.post_date, %s) as period,
                    SUM(meta.meta_value) as revenue,
                    COUNT(*) as orders
                FROM {$wpdb->posts} AS posts
                LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
                WHERE posts.post_type = 'shop_order'
                AND posts.post_status IN ('wc-completed', 'wc-processing')
                AND meta.meta_key = '_order_total'
                AND posts.post_author IN ($customer_list)
                AND posts.post_date >= %s
                GROUP BY period
                ORDER BY period
            ",
                $cohort_key,
                $this->get_date_format( $period ),
                $cohort_data['start_date']
            );

            $results = $wpdb->get_results( $query, ARRAY_A );

            $revenue_data[ $cohort_key ] = array(
                'label' => $cohort_data['label'],
                'total_customers' => $cohort_data['total'],
                'periods' => $results
            );
        }

        return $revenue_data;
    }

    /**
     * Compare cohorts performance
     *
     * @param array $date_range Date range
     * @param string $metric Metric to compare (retention, revenue, ltv)
     * @return array Cohort comparison data
     */
    public function compare_cohorts( $date_range, $metric = 'retention' ) {
        $cohort_matrix = $this->build_cohort_matrix( $date_range, 'month' );
        $comparison = array();

        foreach ( $cohort_matrix['matrix'] as $cohort_key => $retention_data ) {
            $comparison[ $cohort_key ] = array(
                'cohort' => $cohort_key,
                'size' => $cohort_matrix['cohort_sizes'][ $cohort_key ] ?? 0
            );

            switch ( $metric ) {
                case 'retention':
                    // Compare 3-month retention rates
                    $comparison[ $cohort_key ]['month_1'] = $retention_data['period_1'] ?? 0;
                    $comparison[ $cohort_key ]['month_3'] = $retention_data['period_3'] ?? 0;
                    $comparison[ $cohort_key ]['month_6'] = $retention_data['period_6'] ?? 0;
                    break;

                case 'revenue':
                    $revenue_data = $this->get_revenue_by_cohort( $date_range, 'month' );
                    if ( isset( $revenue_data[ $cohort_key ] ) ) {
                        $total_revenue = array_sum( array_column( $revenue_data[ $cohort_key ]['periods'], 'revenue' ) );
                        $comparison[ $cohort_key ]['total_revenue'] = $total_revenue;
                        $comparison[ $cohort_key ]['revenue_per_customer'] = $comparison[ $cohort_key ]['size'] > 0
                            ? round( $total_revenue / $comparison[ $cohort_key ]['size'], 2 )
                            : 0;
                    }
                    break;

                case 'ltv':
                    // Calculate average LTV for cohort
                    $comparison[ $cohort_key ]['ltv'] = $this->calculate_cohort_ltv( $cohort_key, $date_range );
                    break;
            }
        }

        return $comparison;
    }

    /**
     * Calculate cohort lifetime value
     *
     * @param string $cohort_key Cohort identifier
     * @param array $date_range Date range
     * @return float Average LTV for cohort
     */
    private function calculate_cohort_ltv( $cohort_key, $date_range ) {
        global $wpdb;

        // This is a simplified LTV calculation
        // In production, you might want to use more sophisticated methods
        $revenue_data = $this->get_revenue_by_cohort( $date_range, 'month' );

        if ( ! isset( $revenue_data[ $cohort_key ] ) ) {
            return 0;
        }

        $cohort_data = $revenue_data[ $cohort_key ];
        $total_revenue = array_sum( array_column( $cohort_data['periods'], 'revenue' ) );
        $total_customers = $cohort_data['total_customers'];

        return $total_customers > 0 ? round( $total_revenue / $total_customers, 2 ) : 0;
    }

    /**
     * Get cohort key for a date
     *
     * @param string $date Date
     * @param string $period Period type
     * @return string Cohort key
     */
    private function get_cohort_key( $date, $period ) {
        switch ( $period ) {
            case 'week':
                return date( 'Y-W', strtotime( $date ) );
            case 'day':
                return date( 'Y-m-d', strtotime( $date ) );
            case 'month':
            default:
                return date( 'Y-m', strtotime( $date ) );
        }
    }

    /**
     * Get period start date
     *
     * @param string $date Date
     * @param string $period Period type
     * @return string Period start date
     */
    private function get_period_start( $date, $period ) {
        switch ( $period ) {
            case 'week':
                return date( 'Y-m-d', strtotime( 'monday this week', strtotime( $date ) ) );
            case 'day':
                return date( 'Y-m-d', strtotime( $date ) );
            case 'month':
            default:
                return date( 'Y-m-01', strtotime( $date ) );
        }
    }

    /**
     * Format cohort label
     *
     * @param string $date Date
     * @param string $period Period type
     * @return string Formatted label
     */
    private function format_cohort_label( $date, $period ) {
        switch ( $period ) {
            case 'week':
                return date( 'M d, Y', strtotime( $date ) ) . ' week';
            case 'day':
                return date( 'M d, Y', strtotime( $date ) );
            case 'month':
            default:
                return date( 'F Y', strtotime( $date ) );
        }
    }

    /**
     * Calculate periods between two dates
     *
     * @param string $start Start date
     * @param string $end End date
     * @param string $period Period type
     * @return int Number of periods
     */
    private function calculate_periods_between( $start, $end, $period ) {
        $start_time = strtotime( $start );
        $end_time = strtotime( $end );
        $diff = $end_time - $start_time;

        switch ( $period ) {
            case 'week':
                return floor( $diff / ( 7 * DAY_IN_SECONDS ) );
            case 'day':
                return floor( $diff / DAY_IN_SECONDS );
            case 'month':
            default:
                $start_date = new DateTime( $start );
                $end_date = new DateTime( $end );
                $interval = $start_date->diff( $end_date );
                return ( $interval->y * 12 ) + $interval->m;
        }
    }

    /**
     * Add periods to a date
     *
     * @param string $date Base date
     * @param int $count Number of periods to add
     * @param string $period Period type
     * @return string New date
     */
    private function add_periods( $date, $count, $period ) {
        switch ( $period ) {
            case 'week':
                return date( 'Y-m-d', strtotime( "+{$count} weeks", strtotime( $date ) ) );
            case 'day':
                return date( 'Y-m-d', strtotime( "+{$count} days", strtotime( $date ) ) );
            case 'month':
            default:
                return date( 'Y-m-d', strtotime( "+{$count} months", strtotime( $date ) ) );
        }
    }

    /**
     * Get date format for SQL
     *
     * @param string $period Period type
     * @return string Date format
     */
    private function get_date_format( $period ) {
        switch ( $period ) {
            case 'week':
                return '%Y-%u';
            case 'day':
                return '%Y-%m-%d';
            case 'month':
            default:
                return '%Y-%m';
        }
    }

    /**
     * Get period labels for display
     *
     * @param string $period Period type
     * @return array Period labels
     */
    private function get_period_labels( $period ) {
        $labels = array(
            'period_0' => 'Acquisition'
        );

        for ( $i = 1; $i <= 12; $i++ ) {
            switch ( $period ) {
                case 'week':
                    $labels[ 'period_' . $i ] = 'Week ' . $i;
                    break;
                case 'day':
                    $labels[ 'period_' . $i ] = 'Day ' . $i;
                    break;
                case 'month':
                default:
                    $labels[ 'period_' . $i ] = 'Month ' . $i;
                    break;
            }
        }

        return $labels;
    }

    /**
     * Export cohort data
     *
     * @param array $date_range Date range
     * @param string $format Export format (csv, json)
     * @return string Export data
     */
    public function export_cohort_data( $date_range, $format = 'csv' ) {
        $cohort_data = $this->build_cohort_matrix( $date_range );

        if ( $format === 'json' ) {
            return json_encode( $cohort_data, JSON_PRETTY_PRINT );
        }

        // CSV format
        $csv = "Cohort,Size,Month 0,Month 1,Month 2,Month 3,Month 4,Month 5,Month 6,Month 7,Month 8,Month 9,Month 10,Month 11,Month 12\n";

        foreach ( $cohort_data['matrix'] as $cohort_key => $retention ) {
            $row = array( $cohort_key );
            $row[] = $cohort_data['cohort_sizes'][ $cohort_key ] ?? 0;

            for ( $i = 0; $i <= 12; $i++ ) {
                $row[] = $retention[ 'period_' . $i ] ?? '';
            }

            $csv .= implode( ',', $row ) . "\n";
        }

        return $csv;
    }
}