<?php
/**
 * RFM Analysis Class
 *
 * Handles RFM (Recency, Frequency, Monetary) customer segmentation
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Reports
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RFM Analysis Class
 */
class WCAR_RFM {

    /**
     * RFM score thresholds
     */
    private $recency_thresholds = array( 7, 30, 90, 180, 365 ); // Days
    private $frequency_thresholds = array( 1, 2, 5, 10, 20 ); // Order count
    private $monetary_thresholds = array( 50, 150, 500, 1500, 5000 ); // Revenue

    /**
     * RFM segment definitions
     */
    private $segments = array(
        'champions' => array(
            'rfm_patterns' => array( '555', '554', '544', '545', '454', '455', '445' ),
            'description' => 'Bought recently, buy often and spend the most',
            'action' => 'Reward them. Can be early adopters for new products. Will promote your brand.',
            'color' => '#22c55e'
        ),
        'loyal' => array(
            'rfm_patterns' => array( '543', '444', '435', '355', '354', '345', '344', '335' ),
            'description' => 'Buy on a regular basis. Responsive to promotions.',
            'action' => 'Upsell higher value products. Ask for reviews.',
            'color' => '#10b981'
        ),
        'potential_loyalist' => array(
            'rfm_patterns' => array( '553', '551', '552', '541', '542', '533', '532', '531', '452', '451' ),
            'description' => 'Recent customers with average frequency',
            'action' => 'Offer membership or loyalty program. Keep them engaged.',
            'color' => '#06b6d4'
        ),
        'recent_customers' => array(
            'rfm_patterns' => array( '512', '511', '422', '421', '412', '411', '311' ),
            'description' => 'Bought most recently, but not often',
            'action' => 'Provide on-boarding support, give them early success, start building relationship.',
            'color' => '#0ea5e9'
        ),
        'promising' => array(
            'rfm_patterns' => array( '525', '524', '523', '522', '521', '515', '514', '513', '425', '424', '413', '414', '415', '315', '314', '313' ),
            'description' => 'Recent shoppers, but haven\'t spent much',
            'action' => 'Create brand awareness, offer free trials.',
            'color' => '#3b82f6'
        ),
        'needs_attention' => array(
            'rfm_patterns' => array( '535', '534', '443', '434', '343', '334', '325', '324' ),
            'description' => 'Above average recency, frequency and monetary values',
            'action' => 'Make limited time offers. Recommend based on past purchases.',
            'color' => '#8b5cf6'
        ),
        'about_to_sleep' => array(
            'rfm_patterns' => array( '331', '321', '312', '221', '213', '231', '241', '251' ),
            'description' => 'Below average recency and frequency',
            'action' => 'Share valuable resources. Recommend popular products. Offer discounts.',
            'color' => '#a855f7'
        ),
        'at_risk' => array(
            'rfm_patterns' => array( '255', '254', '245', '244', '253', '252', '243', '242', '235', '234', '225', '224', '153', '152', '145', '143', '142', '135', '134', '133', '125', '124' ),
            'description' => 'Spent big money and purchased often but long time ago',
            'action' => 'Send personalized emails to reconnect. Offer renewals and helpful products.',
            'color' => '#f59e0b'
        ),
        'cant_lose' => array(
            'rfm_patterns' => array( '155', '154', '144', '214', '215', '115', '114', '113' ),
            'description' => 'Made biggest purchases, but haven\'t returned for a long time',
            'action' => 'Win them back via renewals or newer products. Don\'t lose them.',
            'color' => '#ef4444'
        ),
        'hibernating' => array(
            'rfm_patterns' => array( '332', '322', '323', '222', '223', '233', '232', '132', '123', '122', '212', '211' ),
            'description' => 'Last purchase was long time ago, low spenders',
            'action' => 'Offer other relevant products and special discounts. Recreate brand value.',
            'color' => '#dc2626'
        ),
        'lost' => array(
            'rfm_patterns' => array( '111', '112', '121', '131', '141', '151' ),
            'description' => 'Lowest recency, frequency and monetary scores',
            'action' => 'Revive interest with reach out campaign. Ignore if not profitable.',
            'color' => '#991b1b'
        )
    );

    /**
     * Constructor
     */
    public function __construct() {
        // Initialize
    }

    /**
     * Calculate RFM scores for all customers
     *
     * @return array Array of customers with RFM scores
     */
    public function calculate_rfm_scores() {
        global $wpdb;

        // Get customer purchase data
        $query = "
            SELECT
                posts.post_author as customer_id,
                u.display_name as customer_name,
                u.user_email as customer_email,
                MAX(posts.post_date) as last_order_date,
                COUNT(*) as order_count,
                SUM(meta.meta_value) as total_spent,
                DATEDIFF(NOW(), MAX(posts.post_date)) as recency_days
            FROM {$wpdb->posts} AS posts
            LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
            LEFT JOIN {$wpdb->users} AS u ON posts.post_author = u.ID
            WHERE posts.post_type = 'shop_order'
            AND posts.post_status IN ('wc-completed', 'wc-processing')
            AND meta.meta_key = '_order_total'
            GROUP BY posts.post_author
        ";

        $customers = $wpdb->get_results( $query, ARRAY_A );

        // Calculate RFM scores for each customer
        foreach ( $customers as &$customer ) {
            $customer['r_score'] = $this->calculate_recency_score( $customer['recency_days'] );
            $customer['f_score'] = $this->calculate_frequency_score( $customer['order_count'] );
            $customer['m_score'] = $this->calculate_monetary_score( $customer['total_spent'] );
            $customer['rfm_score'] = $customer['r_score'] . $customer['f_score'] . $customer['m_score'];
            $customer['segment'] = $this->get_segment_by_rfm( $customer['rfm_score'] );
        }

        return $customers;
    }

    /**
     * Calculate recency score (1-5)
     *
     * @param int $days Days since last purchase
     * @return int Score from 1 to 5
     */
    private function calculate_recency_score( $days ) {
        // Note: Lower days = higher score (more recent)
        if ( $days <= $this->recency_thresholds[0] ) {
            return 5;
        } elseif ( $days <= $this->recency_thresholds[1] ) {
            return 4;
        } elseif ( $days <= $this->recency_thresholds[2] ) {
            return 3;
        } elseif ( $days <= $this->recency_thresholds[3] ) {
            return 2;
        } else {
            return 1;
        }
    }

    /**
     * Calculate frequency score (1-5)
     *
     * @param int $count Number of orders
     * @return int Score from 1 to 5
     */
    private function calculate_frequency_score( $count ) {
        if ( $count >= $this->frequency_thresholds[4] ) {
            return 5;
        } elseif ( $count >= $this->frequency_thresholds[3] ) {
            return 4;
        } elseif ( $count >= $this->frequency_thresholds[2] ) {
            return 3;
        } elseif ( $count >= $this->frequency_thresholds[1] ) {
            return 2;
        } else {
            return 1;
        }
    }

    /**
     * Calculate monetary score (1-5)
     *
     * @param float $amount Total amount spent
     * @return int Score from 1 to 5
     */
    private function calculate_monetary_score( $amount ) {
        if ( $amount >= $this->monetary_thresholds[4] ) {
            return 5;
        } elseif ( $amount >= $this->monetary_thresholds[3] ) {
            return 4;
        } elseif ( $amount >= $this->monetary_thresholds[2] ) {
            return 3;
        } elseif ( $amount >= $this->monetary_thresholds[1] ) {
            return 2;
        } else {
            return 1;
        }
    }

    /**
     * Get segment by RFM score combination
     *
     * @param string $rfm_score RFM score (e.g., "555")
     * @return string Segment name
     */
    private function get_segment_by_rfm( $rfm_score ) {
        foreach ( $this->segments as $segment_name => $segment_data ) {
            if ( in_array( $rfm_score, $segment_data['rfm_patterns'] ) ) {
                return $segment_name;
            }
        }
        return 'other';
    }

    /**
     * Get all segments with customer counts and details
     *
     * @return array Segments with customer data
     */
    public function get_all_segments() {
        $customers = $this->calculate_rfm_scores();
        $segments_result = array();

        foreach ( $this->segments as $segment_name => $segment_data ) {
            $segments_result[ $segment_name ] = array(
                'name' => ucwords( str_replace( '_', ' ', $segment_name ) ),
                'description' => $segment_data['description'],
                'action' => $segment_data['action'],
                'color' => $segment_data['color'],
                'customers' => array(),
                'count' => 0,
                'total_value' => 0,
                'avg_value' => 0
            );
        }

        // Assign customers to segments
        foreach ( $customers as $customer ) {
            $segment = $customer['segment'];
            if ( isset( $segments_result[ $segment ] ) ) {
                $segments_result[ $segment ]['customers'][] = $customer;
                $segments_result[ $segment ]['count']++;
                $segments_result[ $segment ]['total_value'] += floatval( $customer['total_spent'] );
            }
        }

        // Calculate average values
        foreach ( $segments_result as &$segment ) {
            if ( $segment['count'] > 0 ) {
                $segment['avg_value'] = round( $segment['total_value'] / $segment['count'], 2 );
            }
        }

        return $segments_result;
    }

    /**
     * Get segment counts and trends
     *
     * @param array $date_range Optional date range for trend analysis
     * @return array Segment counts and trends
     */
    public function get_segment_trends( $date_range = null ) {
        $current_segments = $this->get_all_segments();
        $trends = array();

        foreach ( $current_segments as $segment_name => $segment_data ) {
            $trends[ $segment_name ] = array(
                'current_count' => $segment_data['count'],
                'current_value' => $segment_data['total_value'],
                'percentage' => 0,
                'trend' => 'stable'
            );
        }

        // Calculate percentages
        $total_customers = array_sum( array_column( $trends, 'current_count' ) );
        if ( $total_customers > 0 ) {
            foreach ( $trends as $segment_name => &$trend ) {
                $trend['percentage'] = round( ( $trend['current_count'] / $total_customers ) * 100, 2 );
            }
        }

        return $trends;
    }

    /**
     * Get individual customer RFM details
     *
     * @param int $customer_id Customer ID
     * @return array Customer RFM details
     */
    public function get_customer_rfm_details( $customer_id ) {
        global $wpdb;

        $query = $wpdb->prepare( "
            SELECT
                posts.post_author as customer_id,
                u.display_name as customer_name,
                u.user_email as customer_email,
                MAX(posts.post_date) as last_order_date,
                COUNT(*) as order_count,
                SUM(meta.meta_value) as total_spent,
                DATEDIFF(NOW(), MAX(posts.post_date)) as recency_days
            FROM {$wpdb->posts} AS posts
            LEFT JOIN {$wpdb->postmeta} AS meta ON posts.ID = meta.post_id
            LEFT JOIN {$wpdb->users} AS u ON posts.post_author = u.ID
            WHERE posts.post_type = 'shop_order'
            AND posts.post_status IN ('wc-completed', 'wc-processing')
            AND meta.meta_key = '_order_total'
            AND posts.post_author = %d
            GROUP BY posts.post_author
        ", $customer_id );

        $customer = $wpdb->get_row( $query, ARRAY_A );

        if ( $customer ) {
            $customer['r_score'] = $this->calculate_recency_score( $customer['recency_days'] );
            $customer['f_score'] = $this->calculate_frequency_score( $customer['order_count'] );
            $customer['m_score'] = $this->calculate_monetary_score( $customer['total_spent'] );
            $customer['rfm_score'] = $customer['r_score'] . $customer['f_score'] . $customer['m_score'];
            $customer['segment'] = $this->get_segment_by_rfm( $customer['rfm_score'] );

            // Add segment details
            $segment_name = $customer['segment'];
            if ( isset( $this->segments[ $segment_name ] ) ) {
                $customer['segment_details'] = $this->segments[ $segment_name ];
            }

            // Add score explanations
            $customer['score_explanations'] = array(
                'recency' => $this->get_recency_explanation( $customer['r_score'] ),
                'frequency' => $this->get_frequency_explanation( $customer['f_score'] ),
                'monetary' => $this->get_monetary_explanation( $customer['m_score'] )
            );
        }

        return $customer;
    }

    /**
     * Get recency score explanation
     *
     * @param int $score Recency score
     * @return string Explanation
     */
    private function get_recency_explanation( $score ) {
        $explanations = array(
            5 => 'Very recent purchase (within 7 days)',
            4 => 'Recent purchase (within 30 days)',
            3 => 'Moderately recent (within 90 days)',
            2 => 'Some time ago (within 180 days)',
            1 => 'Long time ago (over 180 days)'
        );
        return $explanations[ $score ] ?? '';
    }

    /**
     * Get frequency score explanation
     *
     * @param int $score Frequency score
     * @return string Explanation
     */
    private function get_frequency_explanation( $score ) {
        $explanations = array(
            5 => 'Very frequent buyer (20+ orders)',
            4 => 'Frequent buyer (10-19 orders)',
            3 => 'Regular buyer (5-9 orders)',
            2 => 'Occasional buyer (2-4 orders)',
            1 => 'One-time buyer (1 order)'
        );
        return $explanations[ $score ] ?? '';
    }

    /**
     * Get monetary score explanation
     *
     * @param int $score Monetary score
     * @return string Explanation
     */
    private function get_monetary_explanation( $score ) {
        $explanations = array(
            5 => 'Very high spender ($5000+)',
            4 => 'High spender ($1500-$4999)',
            3 => 'Medium spender ($500-$1499)',
            2 => 'Low spender ($150-$499)',
            1 => 'Very low spender (under $150)'
        );
        return $explanations[ $score ] ?? '';
    }

    /**
     * Export segment customer lists
     *
     * @param string $segment_name Segment to export
     * @return array Customer list for export
     */
    public function export_segment_customers( $segment_name ) {
        $segments = $this->get_all_segments();

        if ( ! isset( $segments[ $segment_name ] ) ) {
            return array();
        }

        $export_data = array();
        foreach ( $segments[ $segment_name ]['customers'] as $customer ) {
            $export_data[] = array(
                'customer_id' => $customer['customer_id'],
                'name' => $customer['customer_name'],
                'email' => $customer['customer_email'],
                'rfm_score' => $customer['rfm_score'],
                'last_order' => $customer['last_order_date'],
                'order_count' => $customer['order_count'],
                'total_spent' => $customer['total_spent']
            );
        }

        return $export_data;
    }
}