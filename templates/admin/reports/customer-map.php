<?php
/**
 * Customer Geographic Distribution Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get customer reports instance
$customer_reports = new WCAR_Customer_Reports();

// Get location level from filter
$location_level = isset( $_GET['level'] ) ? sanitize_text_field( $_GET['level'] ) : 'country';

// Get customer location data
$location_data = $customer_reports->get_customers_by_location( $location_level );

// Prepare data for map visualization
$map_data = array();
$total_customers = 0;
$total_revenue = 0;

foreach ( $location_data as $location ) {
    $map_data[] = array(
        'location' => $location['location'],
        'location_name' => $location['location_name'] ?? $location['location'],
        'customers' => intval( $location['customer_count'] ),
        'revenue' => floatval( $location['total_revenue'] )
    );
    $total_customers += intval( $location['customer_count'] );
    $total_revenue += floatval( $location['total_revenue'] );
}

// Get top 10 locations
$top_locations = array_slice( $location_data, 0, 10 );
?>

<div class="wcar-customer-map wrap">
    <h1><?php esc_html_e( 'Customer Geographic Distribution', 'wc-advanced-reports' ); ?>
        <span class="wcar-tooltip">
            <span class="dashicons dashicons-info"></span>
            <span class="wcar-tooltip-content">
                <?php esc_html_e( 'View where your customers are located and analyze revenue by geographic region.', 'wc-advanced-reports' ); ?>
            </span>
        </span>
    </h1>

    <!-- Location Level Filter -->
    <div class="wcar-location-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-customer-map" />

            <label for="level"><?php esc_html_e( 'View by:', 'wc-advanced-reports' ); ?></label>
            <select id="level" name="level" onchange="this.form.submit()">
                <option value="country" <?php selected( $location_level, 'country' ); ?>><?php esc_html_e( 'Country', 'wc-advanced-reports' ); ?></option>
                <option value="state" <?php selected( $location_level, 'state' ); ?>><?php esc_html_e( 'State/Province', 'wc-advanced-reports' ); ?></option>
                <option value="city" <?php selected( $location_level, 'city' ); ?>><?php esc_html_e( 'City', 'wc-advanced-reports' ); ?></option>
            </select>

            <button type="button" class="button button-secondary wcar-export-locations">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e( 'Export Data', 'wc-advanced-reports' ); ?>
            </button>
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="wcar-location-summary">
        <div class="wcar-summary-card">
            <h3><?php esc_html_e( 'Total Locations', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-summary-value"><?php echo number_format( count( $location_data ) ); ?></div>
        </div>

        <div class="wcar-summary-card">
            <h3><?php esc_html_e( 'Total Customers', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-summary-value"><?php echo number_format( $total_customers ); ?></div>
        </div>

        <div class="wcar-summary-card">
            <h3><?php esc_html_e( 'Total Revenue', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-summary-value"><?php echo wc_price( $total_revenue ); ?></div>
        </div>

        <div class="wcar-summary-card">
            <h3><?php esc_html_e( 'Avg Revenue/Location', 'wc-advanced-reports' ); ?></h3>
            <div class="wcar-summary-value">
                <?php echo wc_price( count( $location_data ) > 0 ? $total_revenue / count( $location_data ) : 0 ); ?>
            </div>
        </div>
    </div>

    <!-- Map Visualization -->
    <div class="wcar-map-section">
        <h2><?php esc_html_e( 'Customer Distribution Map', 'wc-advanced-reports' ); ?></h2>

        <?php if ( $location_level === 'country' ) : ?>
            <div id="world-map" style="height: 500px;"></div>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    // Map data
                    var mapData = <?php echo json_encode( $map_data ); ?>;

                    // Prepare data for the map
                    var dataMap = {};
                    mapData.forEach(function(item) {
                        dataMap[item.location] = {
                            customers: item.customers,
                            revenue: item.revenue,
                            name: item.location_name
                        };
                    });

                    // Initialize map (simplified representation)
                    // In a real implementation, you would use a library like:
                    // - Leaflet with GeoJSON
                    // - Google Maps API
                    // - AmCharts Maps
                    // - D3.js with TopoJSON

                    // For now, we'll create a visual representation
                    var mapContainer = document.getElementById('world-map');
                    mapContainer.innerHTML = '<div class="map-placeholder">' +
                        '<p><?php esc_html_e( "Interactive map would be rendered here using a mapping library like Leaflet or Google Maps.", "wc-advanced-reports" ); ?></p>' +
                        '<p><?php esc_html_e( "The map would show customer density and revenue by country with hover tooltips and click interactions.", "wc-advanced-reports" ); ?></p>' +
                        '</div>';
                });
            </script>
        <?php else : ?>
            <div class="wcar-map-notice">
                <p><?php echo sprintf(
                    __( 'Map visualization is available for country level view. Showing %s data in table format below.', 'wc-advanced-reports' ),
                    esc_html( $location_level )
                ); ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Top Locations Chart -->
    <div class="wcar-charts-row">
        <div class="wcar-chart-container">
            <h2><?php esc_html_e( 'Top 10 Locations by Customers', 'wc-advanced-reports' ); ?></h2>
            <canvas id="topLocationsChart"></canvas>
        </div>

        <div class="wcar-chart-container">
            <h2><?php esc_html_e( 'Top 10 Locations by Revenue', 'wc-advanced-reports' ); ?></h2>
            <canvas id="topRevenueChart"></canvas>
        </div>
    </div>

    <!-- Location Details Table -->
    <div class="wcar-location-table">
        <h2><?php echo sprintf(
            __( 'Customer Distribution by %s', 'wc-advanced-reports' ),
            ucfirst( $location_level )
        ); ?></h2>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Rank', 'wc-advanced-reports' ); ?></th>
                    <th><?php echo ucfirst( $location_level ); ?></th>
                    <th><?php esc_html_e( 'Customers', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( '% of Total', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Total Revenue', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Avg Order Value', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Revenue Share', 'wc-advanced-reports' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                $rank = 1;
                foreach ( $location_data as $location ) :
                    $customer_percentage = $total_customers > 0
                        ? ( $location['customer_count'] / $total_customers ) * 100
                        : 0;
                    $revenue_percentage = $total_revenue > 0
                        ? ( $location['total_revenue'] / $total_revenue ) * 100
                        : 0;
                    $avg_order_value = $location['customer_count'] > 0
                        ? $location['total_revenue'] / $location['customer_count']
                        : 0;
                ?>
                    <tr>
                        <td><?php echo $rank++; ?></td>
                        <td>
                            <strong><?php echo esc_html( $location['location_name'] ?? $location['location'] ); ?></strong>
                            <?php if ( $location_level === 'country' ) : ?>
                                <span class="country-code">(<?php echo esc_html( $location['location'] ); ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo number_format( $location['customer_count'] ); ?></td>
                        <td>
                            <div class="percentage-bar">
                                <div class="percentage-fill" style="width: <?php echo $customer_percentage; ?>%;"></div>
                                <span class="percentage-text"><?php echo number_format( $customer_percentage, 1 ); ?>%</span>
                            </div>
                        </td>
                        <td><?php echo wc_price( $location['total_revenue'] ); ?></td>
                        <td><?php echo wc_price( $avg_order_value ); ?></td>
                        <td>
                            <div class="percentage-bar">
                                <div class="percentage-fill revenue" style="width: <?php echo $revenue_percentage; ?>%;"></div>
                                <span class="percentage-text"><?php echo number_format( $revenue_percentage, 1 ); ?>%</span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Geographic Insights -->
    <div class="wcar-geo-insights">
        <h2><?php esc_html_e( 'Geographic Insights & Recommendations', 'wc-advanced-reports' ); ?></h2>

        <div class="wcar-insights-grid">
            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Market Concentration', 'wc-advanced-reports' ); ?></h3>
                <?php
                $top_5_customers = array_sum( array_column( array_slice( $location_data, 0, 5 ), 'customer_count' ) );
                $concentration = $total_customers > 0 ? ( $top_5_customers / $total_customers ) * 100 : 0;
                ?>
                <p><?php echo sprintf(
                    __( 'Your top 5 %s represent %s%% of all customers. ', 'wc-advanced-reports' ),
                    $location_level === 'country' ? __( 'countries', 'wc-advanced-reports' ) : __( 'locations', 'wc-advanced-reports' ),
                    number_format( $concentration, 1 )
                ); ?>
                <?php if ( $concentration > 70 ) : ?>
                    <?php esc_html_e( 'Consider diversifying to reduce market risk.', 'wc-advanced-reports' ); ?>
                <?php else : ?>
                    <?php esc_html_e( 'Good market diversification.', 'wc-advanced-reports' ); ?>
                <?php endif; ?>
                </p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'High-Value Markets', 'wc-advanced-reports' ); ?></h3>
                <?php
                $high_value_locations = array_filter( $location_data, function( $loc ) use ( $total_revenue, $location_data ) {
                    $avg_revenue = $total_revenue / count( $location_data );
                    return $loc['total_revenue'] > $avg_revenue * 2;
                });
                ?>
                <p><?php echo sprintf(
                    __( '%d %s generate above-average revenue. Focus marketing efforts on these high-value markets.', 'wc-advanced-reports' ),
                    count( $high_value_locations ),
                    $location_level === 'country' ? __( 'countries', 'wc-advanced-reports' ) : __( 'locations', 'wc-advanced-reports' )
                ); ?></p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Expansion Opportunities', 'wc-advanced-reports' ); ?></h3>
                <p><?php esc_html_e( 'Consider targeted campaigns in neighboring regions to your top-performing locations to expand market reach.', 'wc-advanced-reports' ); ?></p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Localization Strategy', 'wc-advanced-reports' ); ?></h3>
                <p><?php esc_html_e( 'Customize your offerings, pricing, and marketing messages based on regional preferences and purchasing power.', 'wc-advanced-reports' ); ?></p>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-customer-map {
    padding: 20px;
}

.wcar-location-filter {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 20px;
}

.wcar-location-filter form {
    display: flex;
    align-items: center;
    gap: 15px;
}

.wcar-location-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-summary-card {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    text-align: center;
}

.wcar-summary-card h3 {
    margin: 0 0 10px 0;
    color: #666;
    font-size: 14px;
    font-weight: 500;
}

.wcar-summary-value {
    font-size: 28px;
    font-weight: bold;
    color: #333;
}

.wcar-map-section {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

#world-map {
    background: #f0f8ff;
    border: 1px solid #d1e7ff;
    border-radius: 4px;
}

.map-placeholder {
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    height: 100%;
    color: #666;
    text-align: center;
    padding: 20px;
}

.wcar-map-notice {
    background: #fff3cd;
    padding: 15px;
    border-radius: 4px;
    border-left: 4px solid #ffc107;
}

.wcar-charts-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

.wcar-chart-container {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.wcar-chart-container h2 {
    margin: 0 0 20px 0;
    font-size: 18px;
}

.wcar-chart-container canvas {
    max-height: 300px;
}

.wcar-location-table {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.country-code {
    color: #999;
    font-size: 12px;
}

.percentage-bar {
    position: relative;
    background: #f0f0f0;
    height: 20px;
    border-radius: 3px;
    overflow: hidden;
}

.percentage-fill {
    position: absolute;
    top: 0;
    left: 0;
    height: 100%;
    background: #3b82f6;
    transition: width 0.3s;
}

.percentage-fill.revenue {
    background: #22c55e;
}

.percentage-text {
    position: relative;
    z-index: 1;
    display: inline-block;
    padding: 0 5px;
    font-size: 12px;
    font-weight: 500;
}

.wcar-geo-insights {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.wcar-insights-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.wcar-insight-card {
    background: #f9fafb;
    padding: 20px;
    border-radius: 4px;
    border-left: 3px solid #3b82f6;
}

.wcar-insight-card h3 {
    margin: 0 0 10px 0;
    font-size: 16px;
    color: #333;
}

.wcar-insight-card p {
    margin: 0;
    font-size: 14px;
    color: #666;
    line-height: 1.5;
}

.wcar-tooltip {
    position: relative;
    display: inline-block;
    cursor: help;
}

.wcar-tooltip .dashicons {
    font-size: 16px;
    color: #999;
}

.wcar-tooltip-content {
    visibility: hidden;
    width: 250px;
    background-color: #333;
    color: #fff;
    text-align: left;
    border-radius: 4px;
    padding: 10px;
    position: absolute;
    z-index: 1;
    bottom: 125%;
    left: 50%;
    margin-left: -125px;
    opacity: 0;
    transition: opacity 0.3s;
    font-size: 12px;
}

.wcar-tooltip:hover .wcar-tooltip-content {
    visibility: visible;
    opacity: 1;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Export locations data
    $('.wcar-export-locations').on('click', function() {
        var level = $('#level').val();
        var url = ajaxurl + '?action=wcar_export_locations&level=' + level;
        window.location.href = url;
    });

    // Top locations chart
    var topLocationsData = <?php echo json_encode( array_slice( array_map( function( $loc ) {
        return array(
            'name' => $loc['location_name'] ?? $loc['location'],
            'customers' => intval( $loc['customer_count'] )
        );
    }, $top_locations ), 0, 10 ) ); ?>;

    if (document.getElementById('topLocationsChart')) {
        var ctx = document.getElementById('topLocationsChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: topLocationsData.map(function(item) { return item.name; }),
                datasets: [{
                    label: 'Customers',
                    data: topLocationsData.map(function(item) { return item.customers; }),
                    backgroundColor: '#3b82f6',
                    borderColor: '#2563eb',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Customers'
                        }
                    }
                }
            }
        });
    }

    // Top revenue chart
    var topRevenueData = <?php echo json_encode( array_slice( array_map( function( $loc ) {
        return array(
            'name' => $loc['location_name'] ?? $loc['location'],
            'revenue' => floatval( $loc['total_revenue'] )
        );
    }, $top_locations ), 0, 10 ) ); ?>;

    if (document.getElementById('topRevenueChart')) {
        var ctx = document.getElementById('topRevenueChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: topRevenueData.map(function(item) { return item.name; }),
                datasets: [{
                    label: 'Revenue',
                    data: topRevenueData.map(function(item) { return item.revenue; }),
                    backgroundColor: '#22c55e',
                    borderColor: '#16a34a',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Revenue'
                        },
                        ticks: {
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>