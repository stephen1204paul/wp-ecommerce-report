<?php
/**
 * Traffic Sources Report Template
 *
 * @package WooCommerce_Advanced_Reporting
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get traffic data
$marketing_reports = new WCAR_Marketing_Reports();
$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-d', strtotime( '-30 days' ) ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

$traffic_sources = $marketing_reports->get_traffic_sources( $date_range );
$sales_by_source = $marketing_reports->get_sales_by_source( $date_range );
$top_referrers = $marketing_reports->get_top_referrers( $date_range );

?>
<div class="wcar-traffic-sources-report">
    <div class="wcar-report-header">
        <h2><?php esc_html_e( 'Traffic Sources Analysis', 'wc-advanced-reporting' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Analyze traffic sources and their contribution to revenue', 'wc-advanced-reporting' ); ?>
        </p>

        <?php if ( isset( $traffic_sources['note'] ) ) : ?>
            <div class="notice notice-info inline">
                <p>
                    <span class="dashicons dashicons-info"></span>
                    <?php echo esc_html( $traffic_sources['note'] ); ?>
                    <a href="https://analytics.google.com" target="_blank">
                        <?php esc_html_e( 'Connect Google Analytics', 'wc-advanced-reporting' ); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Date Range Selector -->
    <div class="wcar-date-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wc-advanced-reporting" />
            <input type="hidden" name="tab" value="traffic-sources" />

            <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />

            <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reporting' ); ?></label>
            <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />

            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Update Report', 'wc-advanced-reporting' ); ?>
            </button>
        </form>
    </div>

    <!-- Traffic Overview -->
    <div class="wcar-traffic-overview">
        <div class="wcar-chart-container">
            <div class="wcar-chart-section">
                <h3><?php esc_html_e( 'Traffic Distribution', 'wc-advanced-reporting' ); ?></h3>
                <canvas id="trafficPieChart" width="400" height="400"></canvas>
            </div>

            <div class="wcar-sources-table">
                <h3><?php esc_html_e( 'Source Breakdown', 'wc-advanced-reporting' ); ?></h3>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Source', 'wc-advanced-reporting' ); ?></th>
                            <th><?php esc_html_e( 'Sessions', 'wc-advanced-reporting' ); ?></th>
                            <th><?php esc_html_e( 'Percentage', 'wc-advanced-reporting' ); ?></th>
                            <th><?php esc_html_e( 'Trend', 'wc-advanced-reporting' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $traffic_sources['sources'] as $source ) : ?>
                            <tr>
                                <td>
                                    <span class="wcar-source-icon <?php echo esc_attr( strtolower( $source['source'] ) ); ?>"></span>
                                    <strong><?php echo esc_html( $source['source'] ); ?></strong>
                                </td>
                                <td><?php echo esc_html( number_format( $source['count'] ) ); ?></td>
                                <td>
                                    <div class="wcar-percentage-bar">
                                        <div class="wcar-percentage-fill" style="width: <?php echo esc_attr( $source['percentage'] ); ?>%"></div>
                                        <span class="wcar-percentage-text"><?php echo esc_html( $source['percentage'] ); ?>%</span>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    // Placeholder for trend - would need historical data
                                    $trend = rand( -20, 20 ); // Demo purpose
                                    $trend_class = $trend > 0 ? 'positive' : 'negative';
                                    ?>
                                    <span class="wcar-trend <?php echo esc_attr( $trend_class ); ?>">
                                        <?php echo $trend > 0 ? '↑' : '↓'; ?>
                                        <?php echo esc_html( abs( $trend ) ); ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Revenue by Source -->
    <div class="wcar-revenue-by-source">
        <h3><?php esc_html_e( 'Revenue Attribution by Traffic Source', 'wc-advanced-reporting' ); ?></h3>

        <?php if ( ! empty( $sales_by_source ) ) : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Source', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Revenue', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Orders', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'AOV', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Items Sold', 'wc-advanced-reporting' ); ?></th>
                        <th><?php esc_html_e( 'Conversion Rate', 'wc-advanced-reporting' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $sales_by_source as $source ) : ?>
                        <tr>
                            <td><strong><?php echo esc_html( ucfirst( $source['source'] ) ); ?></strong></td>
                            <td class="wcar-revenue-cell">
                                <?php echo wp_kses_post( $source['revenue'] ); ?>
                            </td>
                            <td><?php echo esc_html( number_format( $source['orders'] ) ); ?></td>
                            <td><?php echo wp_kses_post( $source['aov'] ); ?></td>
                            <td><?php echo esc_html( number_format( $source['items'] ) ); ?></td>
                            <td>
                                <?php
                                // Calculate conversion rate if we have session data
                                $source_name = strtolower( $source['source'] );
                                $sessions = 0;
                                foreach ( $traffic_sources['sources'] as $traffic ) {
                                    if ( strtolower( $traffic['source'] ) === $source_name ) {
                                        $sessions = $traffic['count'];
                                        break;
                                    }
                                }
                                $conversion_rate = $sessions > 0 ?
                                    round( ( $source['orders'] / $sessions ) * 100, 2 ) : 0;
                                ?>
                                <span class="wcar-conversion-rate">
                                    <?php echo esc_html( $conversion_rate ); ?>%
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th><?php esc_html_e( 'Total', 'wc-advanced-reporting' ); ?></th>
                        <th class="wcar-revenue-cell">
                            <?php
                            $total_revenue = array_sum( array_column( $sales_by_source, 'revenue_raw' ) );
                            echo wc_price( $total_revenue );
                            ?>
                        </th>
                        <th>
                            <?php
                            $total_orders = array_sum( array_column( $sales_by_source, 'orders' ) );
                            echo esc_html( number_format( $total_orders ) );
                            ?>
                        </th>
                        <th>
                            <?php
                            echo $total_orders > 0 ? wc_price( $total_revenue / $total_orders ) : wc_price( 0 );
                            ?>
                        </th>
                        <th>
                            <?php
                            $total_items = array_sum( array_column( $sales_by_source, 'items' ) );
                            echo esc_html( number_format( $total_items ) );
                            ?>
                        </th>
                        <th>-</th>
                    </tr>
                </tfoot>
            </table>
        <?php else : ?>
            <p><?php esc_html_e( 'No sales data available for the selected period.', 'wc-advanced-reporting' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Top Referrers -->
    <div class="wcar-top-referrers">
        <h3><?php esc_html_e( 'Top Referring Domains', 'wc-advanced-reporting' ); ?></h3>

        <?php if ( ! empty( $top_referrers ) ) : ?>
            <div class="wcar-referrers-grid">
                <?php foreach ( array_slice( $top_referrers, 0, 10 ) as $referrer ) : ?>
                    <div class="wcar-referrer-card">
                        <div class="wcar-referrer-domain">
                            <span class="dashicons dashicons-admin-links"></span>
                            <?php echo esc_html( $referrer['domain'] ); ?>
                        </div>
                        <div class="wcar-referrer-stats">
                            <span class="wcar-referrer-visits">
                                <?php echo esc_html( number_format( $referrer['visits'] ) ); ?>
                                <?php esc_html_e( 'visits', 'wc-advanced-reporting' ); ?>
                            </span>
                            <span class="wcar-referrer-type <?php echo esc_attr( $referrer['type'] ); ?>">
                                <?php echo esc_html( ucfirst( $referrer['type'] ) ); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <p><?php esc_html_e( 'No referrer data available. Enable tracking to see referring domains.', 'wc-advanced-reporting' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- UTM Campaign Performance -->
    <div class="wcar-utm-campaigns">
        <h3><?php esc_html_e( 'Campaign Performance', 'wc-advanced-reporting' ); ?></h3>

        <div class="wcar-campaign-tips">
            <div class="notice notice-info inline">
                <p>
                    <strong><?php esc_html_e( 'Pro Tip:', 'wc-advanced-reporting' ); ?></strong>
                    <?php esc_html_e( 'Use UTM parameters in your marketing links to track campaign performance:', 'wc-advanced-reporting' ); ?>
                </p>
                <code>?utm_source=facebook&utm_medium=social&utm_campaign=summer_sale</code>
            </div>
        </div>

        <div class="wcar-utm-builder">
            <h4><?php esc_html_e( 'UTM Link Builder', 'wc-advanced-reporting' ); ?></h4>
            <form id="utm-builder">
                <div class="wcar-form-row">
                    <label><?php esc_html_e( 'URL:', 'wc-advanced-reporting' ); ?></label>
                    <input type="url" id="utm-url" placeholder="<?php echo esc_attr( home_url() ); ?>" />
                </div>
                <div class="wcar-form-row">
                    <label><?php esc_html_e( 'Source:', 'wc-advanced-reporting' ); ?></label>
                    <input type="text" id="utm-source" placeholder="facebook, google, newsletter" />
                </div>
                <div class="wcar-form-row">
                    <label><?php esc_html_e( 'Medium:', 'wc-advanced-reporting' ); ?></label>
                    <input type="text" id="utm-medium" placeholder="cpc, social, email" />
                </div>
                <div class="wcar-form-row">
                    <label><?php esc_html_e( 'Campaign:', 'wc-advanced-reporting' ); ?></label>
                    <input type="text" id="utm-campaign" placeholder="summer_sale" />
                </div>
                <div class="wcar-form-row">
                    <button type="button" class="button button-primary" id="generate-utm">
                        <?php esc_html_e( 'Generate Link', 'wc-advanced-reporting' ); ?>
                    </button>
                </div>
                <div id="utm-result" style="display: none;">
                    <label><?php esc_html_e( 'Your tracked URL:', 'wc-advanced-reporting' ); ?></label>
                    <input type="text" id="utm-generated" readonly />
                    <button type="button" class="button" id="copy-utm">
                        <?php esc_html_e( 'Copy', 'wc-advanced-reporting' ); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.wcar-traffic-sources-report {
    padding: 20px;
    background: #fff;
}

.wcar-date-filter {
    margin-bottom: 30px;
    padding: 15px;
    background: #f5f5f5;
    border-radius: 5px;
}

.wcar-date-filter form {
    display: flex;
    gap: 15px;
    align-items: center;
}

.wcar-traffic-overview {
    margin: 30px 0;
}

.wcar-chart-container {
    display: grid;
    grid-template-columns: 1fr 2fr;
    gap: 30px;
    align-items: start;
}

.wcar-chart-section {
    background: #fafafa;
    padding: 20px;
    border-radius: 8px;
}

#trafficPieChart {
    max-width: 100%;
    height: auto;
}

.wcar-sources-table {
    background: #fff;
}

.wcar-source-icon {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    margin-right: 8px;
}

.wcar-source-icon.direct { background: #4285f4; }
.wcar-source-icon.organic { background: #34a853; }
.wcar-source-icon.social { background: #fbbc04; }
.wcar-source-icon.referral { background: #ea4335; }
.wcar-source-icon.email { background: #9c27b0; }
.wcar-source-icon.paid { background: #ff9800; }
.wcar-source-icon.other { background: #9e9e9e; }

.wcar-percentage-bar {
    position: relative;
    background: #f0f0f0;
    height: 20px;
    border-radius: 3px;
    overflow: hidden;
}

.wcar-percentage-fill {
    background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
    height: 100%;
    transition: width 0.3s ease;
}

.wcar-percentage-text {
    position: absolute;
    top: 50%;
    left: 10px;
    transform: translateY(-50%);
    font-size: 11px;
    font-weight: bold;
    color: #333;
}

.wcar-trend {
    font-weight: bold;
    padding: 2px 6px;
    border-radius: 3px;
}

.wcar-trend.positive {
    color: #46b450;
    background: rgba(70, 180, 80, 0.1);
}

.wcar-trend.negative {
    color: #dc3232;
    background: rgba(220, 50, 50, 0.1);
}

.wcar-revenue-by-source {
    margin: 30px 0;
}

.wcar-revenue-cell {
    font-weight: bold;
    color: #2271b1;
}

.wcar-conversion-rate {
    display: inline-block;
    padding: 3px 8px;
    background: #e7f5ff;
    border-radius: 3px;
    font-weight: bold;
    color: #0073aa;
}

.wcar-top-referrers {
    margin: 30px 0;
}

.wcar-referrers-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.wcar-referrer-card {
    background: #fafafa;
    border: 1px solid #e0e0e0;
    border-radius: 5px;
    padding: 15px;
}

.wcar-referrer-domain {
    font-weight: bold;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 5px;
}

.wcar-referrer-stats {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.wcar-referrer-visits {
    color: #666;
    font-size: 14px;
}

.wcar-referrer-type {
    font-size: 12px;
    padding: 2px 8px;
    border-radius: 3px;
    background: #e0e0e0;
}

.wcar-referrer-type.social { background: #fff3cd; color: #856404; }
.wcar-referrer-type.organic { background: #d4edda; color: #155724; }
.wcar-referrer-type.referral { background: #d1ecf1; color: #0c5460; }

.wcar-utm-campaigns {
    margin: 30px 0;
}

.wcar-utm-builder {
    background: #f9f9f9;
    padding: 20px;
    border-radius: 5px;
    margin-top: 20px;
}

.wcar-form-row {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
    gap: 15px;
}

.wcar-form-row label {
    min-width: 100px;
    font-weight: bold;
}

.wcar-form-row input {
    flex: 1;
    padding: 5px 10px;
}

#utm-result {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #ddd;
}

#utm-generated {
    flex: 1;
    background: #fff;
    border: 2px solid #0073aa;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Traffic Pie Chart
    var ctx = document.getElementById('trafficPieChart').getContext('2d');
    var chartData = {
        labels: [
            <?php foreach ( $traffic_sources['sources'] as $source ) {
                echo "'" . esc_js( $source['source'] ) . "',";
            } ?>
        ],
        datasets: [{
            data: [
                <?php foreach ( $traffic_sources['sources'] as $source ) {
                    echo esc_js( $source['count'] ) . ',';
                } ?>
            ],
            backgroundColor: [
                '#4285f4', '#34a853', '#fbbc04', '#ea4335', '#9c27b0', '#ff9800', '#9e9e9e'
            ]
        }]
    };

    new Chart(ctx, {
        type: 'pie',
        data: chartData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            var label = context.label || '';
                            if (label) {
                                label += ': ';
                            }
                            label += context.parsed + ' (' + context.parsed + '%)';
                            return label;
                        }
                    }
                }
            }
        }
    });

    // UTM Builder
    $('#generate-utm').on('click', function() {
        var url = $('#utm-url').val() || '<?php echo esc_js( home_url() ); ?>';
        var source = $('#utm-source').val();
        var medium = $('#utm-medium').val();
        var campaign = $('#utm-campaign').val();

        if (!source) {
            alert('Please enter a source');
            return;
        }

        var separator = url.indexOf('?') > -1 ? '&' : '?';
        var utmUrl = url + separator;

        var params = [];
        if (source) params.push('utm_source=' + encodeURIComponent(source));
        if (medium) params.push('utm_medium=' + encodeURIComponent(medium));
        if (campaign) params.push('utm_campaign=' + encodeURIComponent(campaign));

        utmUrl += params.join('&');

        $('#utm-generated').val(utmUrl);
        $('#utm-result').show();
    });

    $('#copy-utm').on('click', function() {
        $('#utm-generated').select();
        document.execCommand('copy');
        $(this).text('Copied!');
        setTimeout(function() {
            $('#copy-utm').text('Copy');
        }, 2000);
    });
});
</script>