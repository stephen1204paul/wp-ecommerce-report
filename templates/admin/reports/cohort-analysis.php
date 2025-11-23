<?php
/**
 * Cohort Analysis Template
 *
 * @package WooCommerce_Advanced_Reports
 * @subpackage Templates
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get cohort analysis instance
$cohort = new WCAR_Cohort();

// Get date range and period from filter
$date_range = array(
    'start' => isset( $_GET['start_date'] ) ? sanitize_text_field( $_GET['start_date'] ) : date( 'Y-m-01', strtotime( '-12 months' ) ),
    'end' => isset( $_GET['end_date'] ) ? sanitize_text_field( $_GET['end_date'] ) : date( 'Y-m-d' )
);

$period = isset( $_GET['period'] ) ? sanitize_text_field( $_GET['period'] ) : 'month';
$metric = isset( $_GET['metric'] ) ? sanitize_text_field( $_GET['metric'] ) : 'retention';

// Get cohort data
$cohort_data = $cohort->build_cohort_matrix( $date_range, $period );
$revenue_data = $cohort->get_revenue_by_cohort( $date_range, $period );
$cohort_comparison = $cohort->compare_cohorts( $date_range, $metric );
?>

<div class="wcar-cohort-analysis wrap">
    <h1><?php esc_html_e( 'Cohort Analysis', 'wc-advanced-reports' ); ?>
        <span class="wcar-tooltip">
            <span class="dashicons dashicons-info"></span>
            <span class="wcar-tooltip-content">
                <?php esc_html_e( 'Cohort analysis groups customers by their acquisition date and tracks their behavior over time. This helps identify trends in retention, revenue, and customer lifetime value.', 'wc-advanced-reports' ); ?>
            </span>
        </span>
    </h1>

    <!-- How to Read Cohort Table -->
    <div class="wcar-cohort-explanation">
        <h3><?php esc_html_e( 'How to Read the Cohort Table', 'wc-advanced-reports' ); ?></h3>
        <ul>
            <li><strong><?php esc_html_e( 'Rows:', 'wc-advanced-reports' ); ?></strong> <?php esc_html_e( 'Each row represents a cohort of customers who made their first purchase in that period', 'wc-advanced-reports' ); ?></li>
            <li><strong><?php esc_html_e( 'Columns:', 'wc-advanced-reports' ); ?></strong> <?php esc_html_e( 'Show retention percentage for each subsequent period after acquisition', 'wc-advanced-reports' ); ?></li>
            <li><strong><?php esc_html_e( 'Colors:', 'wc-advanced-reports' ); ?></strong> <?php esc_html_e( 'Darker colors indicate higher retention rates', 'wc-advanced-reports' ); ?></li>
            <li><strong><?php esc_html_e( 'Reading:', 'wc-advanced-reports' ); ?></strong> <?php esc_html_e( 'Read horizontally to see how a cohort\'s retention changes over time', 'wc-advanced-reports' ); ?></li>
        </ul>
    </div>

    <!-- Date and Period Filter -->
    <div class="wcar-cohort-filter">
        <form method="get" action="">
            <input type="hidden" name="page" value="wcar-cohort-analysis" />

            <div class="filter-group">
                <label for="start_date"><?php esc_html_e( 'Start Date:', 'wc-advanced-reports' ); ?></label>
                <input type="date" id="start_date" name="start_date" value="<?php echo esc_attr( $date_range['start'] ); ?>" />
            </div>

            <div class="filter-group">
                <label for="end_date"><?php esc_html_e( 'End Date:', 'wc-advanced-reports' ); ?></label>
                <input type="date" id="end_date" name="end_date" value="<?php echo esc_attr( $date_range['end'] ); ?>" />
            </div>

            <div class="filter-group">
                <label for="period"><?php esc_html_e( 'Period:', 'wc-advanced-reports' ); ?></label>
                <select id="period" name="period">
                    <option value="month" <?php selected( $period, 'month' ); ?>><?php esc_html_e( 'Monthly', 'wc-advanced-reports' ); ?></option>
                    <option value="week" <?php selected( $period, 'week' ); ?>><?php esc_html_e( 'Weekly', 'wc-advanced-reports' ); ?></option>
                    <option value="day" <?php selected( $period, 'day' ); ?>><?php esc_html_e( 'Daily', 'wc-advanced-reports' ); ?></option>
                </select>
            </div>

            <div class="filter-group">
                <label for="metric"><?php esc_html_e( 'Metric:', 'wc-advanced-reports' ); ?></label>
                <select id="metric" name="metric">
                    <option value="retention" <?php selected( $metric, 'retention' ); ?>><?php esc_html_e( 'Retention Rate', 'wc-advanced-reports' ); ?></option>
                    <option value="revenue" <?php selected( $metric, 'revenue' ); ?>><?php esc_html_e( 'Revenue', 'wc-advanced-reports' ); ?></option>
                    <option value="ltv" <?php selected( $metric, 'ltv' ); ?>><?php esc_html_e( 'Lifetime Value', 'wc-advanced-reports' ); ?></option>
                </select>
            </div>

            <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Filter', 'wc-advanced-reports' ); ?></button>
            <button type="button" class="button wcar-export-cohort">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e( 'Export Data', 'wc-advanced-reports' ); ?>
            </button>
        </form>
    </div>

    <!-- Cohort Retention Matrix -->
    <div class="wcar-cohort-matrix">
        <h2><?php esc_html_e( 'Customer Retention by Cohort', 'wc-advanced-reports' ); ?></h2>

        <div class="wcar-matrix-container">
            <table class="wcar-cohort-table">
                <thead>
                    <tr>
                        <th class="cohort-label"><?php esc_html_e( 'Cohort', 'wc-advanced-reports' ); ?></th>
                        <th class="cohort-size"><?php esc_html_e( 'Size', 'wc-advanced-reports' ); ?></th>
                        <?php foreach ( $cohort_data['periods'] as $period_key => $period_label ) : ?>
                            <th class="period-header"><?php echo esc_html( $period_label ); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $cohort_data['matrix'] as $cohort_key => $retention ) : ?>
                        <tr>
                            <td class="cohort-label"><?php echo esc_html( $cohort_key ); ?></td>
                            <td class="cohort-size"><?php echo number_format( $cohort_data['cohort_sizes'][ $cohort_key ] ?? 0 ); ?></td>
                            <?php foreach ( $cohort_data['periods'] as $period_key => $period_label ) : ?>
                                <?php
                                $retention_value = $retention[ $period_key ] ?? null;
                                $bg_opacity = $retention_value !== null ? min( $retention_value / 100, 1 ) : 0;
                                $text_color = $bg_opacity > 0.5 ? '#fff' : '#333';
                                ?>
                                <td class="retention-cell"
                                    style="background-color: rgba(34, 197, 94, <?php echo $bg_opacity; ?>);
                                           color: <?php echo $text_color; ?>;">
                                    <?php if ( $retention_value !== null ) : ?>
                                        <?php echo number_format( $retention_value, 1 ); ?>%
                                    <?php else : ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="wcar-cohort-legend">
            <span><?php esc_html_e( 'Retention Rate:', 'wc-advanced-reports' ); ?></span>
            <div class="legend-scale">
                <span class="legend-label">0%</span>
                <div class="legend-gradient"></div>
                <span class="legend-label">100%</span>
            </div>
        </div>
    </div>

    <!-- Cohort Revenue Chart -->
    <div class="wcar-cohort-revenue">
        <h2><?php esc_html_e( 'Revenue by Cohort Over Time', 'wc-advanced-reports' ); ?></h2>

        <div class="wcar-chart-container">
            <canvas id="cohortRevenueChart"></canvas>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var ctx = document.getElementById('cohortRevenueChart').getContext('2d');
                var revenueData = <?php echo json_encode( $revenue_data ); ?>;

                var datasets = [];
                var colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4', '#84cc16'];
                var colorIndex = 0;

                Object.keys(revenueData).forEach(function(cohortKey) {
                    var cohort = revenueData[cohortKey];
                    datasets.push({
                        label: cohort.label,
                        data: cohort.periods.map(function(p) { return p.revenue; }),
                        borderColor: colors[colorIndex % colors.length],
                        backgroundColor: colors[colorIndex % colors.length] + '20',
                        tension: 0.1
                    });
                    colorIndex++;
                });

                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: Object.keys(revenueData).length > 0
                            ? revenueData[Object.keys(revenueData)[0]].periods.map(function(p) { return p.period; })
                            : [],
                        datasets: datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                            },
                            title: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Revenue'
                                }
                            }
                        }
                    }
                });
            });
        </script>
    </div>

    <!-- Cohort Comparison -->
    <div class="wcar-cohort-comparison">
        <h2><?php esc_html_e( 'Cohort Performance Comparison', 'wc-advanced-reports' ); ?></h2>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Cohort', 'wc-advanced-reports' ); ?></th>
                    <th><?php esc_html_e( 'Size', 'wc-advanced-reports' ); ?></th>
                    <?php if ( $metric === 'retention' ) : ?>
                        <th><?php esc_html_e( 'Month 1', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Month 3', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Month 6', 'wc-advanced-reports' ); ?></th>
                    <?php elseif ( $metric === 'revenue' ) : ?>
                        <th><?php esc_html_e( 'Total Revenue', 'wc-advanced-reports' ); ?></th>
                        <th><?php esc_html_e( 'Revenue/Customer', 'wc-advanced-reports' ); ?></th>
                    <?php elseif ( $metric === 'ltv' ) : ?>
                        <th><?php esc_html_e( 'Average LTV', 'wc-advanced-reports' ); ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $cohort_comparison as $cohort_key => $data ) : ?>
                    <tr>
                        <td><?php echo esc_html( $cohort_key ); ?></td>
                        <td><?php echo number_format( $data['size'] ); ?></td>
                        <?php if ( $metric === 'retention' ) : ?>
                            <td>
                                <span class="retention-badge" style="background-color: rgba(34, 197, 94, <?php echo $data['month_1'] / 100; ?>);">
                                    <?php echo number_format( $data['month_1'], 1 ); ?>%
                                </span>
                            </td>
                            <td>
                                <span class="retention-badge" style="background-color: rgba(34, 197, 94, <?php echo $data['month_3'] / 100; ?>);">
                                    <?php echo number_format( $data['month_3'], 1 ); ?>%
                                </span>
                            </td>
                            <td>
                                <span class="retention-badge" style="background-color: rgba(34, 197, 94, <?php echo $data['month_6'] / 100; ?>);">
                                    <?php echo number_format( $data['month_6'], 1 ); ?>%
                                </span>
                            </td>
                        <?php elseif ( $metric === 'revenue' ) : ?>
                            <td><?php echo wc_price( $data['total_revenue'] ?? 0 ); ?></td>
                            <td><?php echo wc_price( $data['revenue_per_customer'] ?? 0 ); ?></td>
                        <?php elseif ( $metric === 'ltv' ) : ?>
                            <td><?php echo wc_price( $data['ltv'] ?? 0 ); ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Insights and Recommendations -->
    <div class="wcar-cohort-insights">
        <h2><?php esc_html_e( 'Key Insights', 'wc-advanced-reports' ); ?></h2>

        <div class="wcar-insights-grid">
            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Best Performing Cohort', 'wc-advanced-reports' ); ?></h3>
                <?php
                $best_cohort = '';
                $best_retention = 0;
                foreach ( $cohort_comparison as $cohort_key => $data ) {
                    if ( isset( $data['month_3'] ) && $data['month_3'] > $best_retention ) {
                        $best_retention = $data['month_3'];
                        $best_cohort = $cohort_key;
                    }
                }
                ?>
                <p><?php echo sprintf(
                    __( 'The %s cohort shows the highest 3-month retention at %s%%', 'wc-advanced-reports' ),
                    esc_html( $best_cohort ),
                    number_format( $best_retention, 1 )
                ); ?></p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Retention Trend', 'wc-advanced-reports' ); ?></h3>
                <p><?php esc_html_e( 'Monitor if newer cohorts are performing better than older ones to validate your retention strategies.', 'wc-advanced-reports' ); ?></p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Critical Drop-off', 'wc-advanced-reports' ); ?></h3>
                <p><?php esc_html_e( 'Identify the periods where most customers drop off to focus retention efforts.', 'wc-advanced-reports' ); ?></p>
            </div>

            <div class="wcar-insight-card">
                <h3><?php esc_html_e( 'Revenue Patterns', 'wc-advanced-reports' ); ?></h3>
                <p><?php esc_html_e( 'Track if customer spending increases or decreases over their lifecycle.', 'wc-advanced-reports' ); ?></p>
            </div>
        </div>
    </div>
</div>

<style>
.wcar-cohort-analysis {
    padding: 20px;
}

.wcar-cohort-explanation {
    background: #f0f8ff;
    padding: 20px;
    border-radius: 4px;
    margin-bottom: 30px;
    border-left: 4px solid #3b82f6;
}

.wcar-cohort-explanation h3 {
    margin-top: 0;
    color: #1e40af;
}

.wcar-cohort-filter {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.wcar-cohort-filter form {
    display: flex;
    align-items: end;
    gap: 15px;
    flex-wrap: wrap;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.filter-group label {
    font-size: 13px;
    color: #666;
}

.wcar-cohort-matrix {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.wcar-matrix-container {
    overflow-x: auto;
    margin-bottom: 20px;
}

.wcar-cohort-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 800px;
}

.wcar-cohort-table th,
.wcar-cohort-table td {
    padding: 10px;
    text-align: center;
    border: 1px solid #e5e5e5;
}

.wcar-cohort-table thead th {
    background: #f9fafb;
    font-weight: 500;
    font-size: 13px;
    color: #666;
}

.cohort-label {
    text-align: left !important;
    font-weight: 500;
    background: #f9fafb;
}

.cohort-size {
    background: #f9fafb;
    font-weight: 500;
}

.retention-cell {
    font-weight: 500;
    transition: background-color 0.3s;
}

.wcar-cohort-legend {
    display: flex;
    align-items: center;
    gap: 15px;
    justify-content: center;
}

.legend-scale {
    display: flex;
    align-items: center;
    gap: 10px;
}

.legend-gradient {
    width: 200px;
    height: 20px;
    background: linear-gradient(to right, rgba(34, 197, 94, 0), rgba(34, 197, 94, 1));
    border-radius: 4px;
}

.legend-label {
    font-size: 12px;
    color: #666;
}

.wcar-cohort-revenue {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.wcar-chart-container {
    height: 400px;
}

.wcar-cohort-comparison {
    background: #fff;
    padding: 20px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 30px;
}

.retention-badge {
    padding: 5px 10px;
    border-radius: 4px;
    color: #fff;
    font-weight: 500;
    display: inline-block;
}

.wcar-cohort-insights {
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
    width: 350px;
    background-color: #333;
    color: #fff;
    text-align: left;
    border-radius: 4px;
    padding: 10px;
    position: absolute;
    z-index: 1;
    bottom: 125%;
    left: 50%;
    margin-left: -175px;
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
    // Export cohort data
    $('.wcar-export-cohort').on('click', function() {
        var params = {
            action: 'wcar_export_cohort',
            start_date: $('#start_date').val(),
            end_date: $('#end_date').val(),
            period: $('#period').val(),
            metric: $('#metric').val()
        };
        var url = ajaxurl + '?' + $.param(params);
        window.location.href = url;
    });
});
</script>