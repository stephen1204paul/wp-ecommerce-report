/**
 * WooCommerce Advanced Reporting - Charts JavaScript
 *
 * @package WooCommerce_Advanced_Reporting
 */

(function($) {
    'use strict';

    var WCARCharts = {
        charts: {},
        defaultColors: {
            primary: '#7C3AED',
            secondary: '#10B981',
            accent: '#F59E0B',
            danger: '#EF4444',
            success: '#10B981',
            info: '#3B82F6',
            warning: '#F59E0B',
            neutral: '#6B7280'
        },

        /**
         * Initialize charts
         */
        init: function() {
            this.setDefaultOptions();
            this.initAllCharts();
        },

        /**
         * Set default Chart.js options
         */
        setDefaultOptions: function() {
            if (typeof Chart !== 'undefined') {
                Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif';
                Chart.defaults.responsive = true;
                Chart.defaults.maintainAspectRatio = false;
                Chart.defaults.plugins.legend.position = 'top';
                Chart.defaults.plugins.legend.labels.usePointStyle = true;
                Chart.defaults.plugins.legend.labels.padding = 15;
            }
        },

        /**
         * Initialize all charts on page
         */
        initAllCharts: function() {
            // Sales main chart
            if ($('#sales-main-chart').length) {
                this.initSalesChart();
            }

            // Hourly sales chart
            if ($('#hourly-sales-chart').length) {
                this.initHourlySalesChart();
            }

            // Customer segments chart
            if ($('#customer-segments-chart').length) {
                this.initCustomerSegmentsChart();
            }

            // Top products chart
            if ($('#top-products-chart').length) {
                this.initTopProductsChart();
            }
        },

        /**
         * Create line chart
         */
        createLineChart: function(canvasId, data, options) {
            var ctx = document.getElementById(canvasId);
            if (!ctx) return null;

            var defaultOptions = {
                type: 'line',
                data: data,
                options: $.extend(true, {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        },
                        tooltip: {
                            callbacks: {
                                label: this.formatTooltipLabel
                            }
                        }
                    },
                    scales: {
                        x: {
                            display: true,
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            display: true,
                            position: 'left',
                            ticks: {
                                callback: this.formatCurrency
                            }
                        }
                    },
                    animation: {
                        duration: 750,
                        easing: 'easeInOutQuart'
                    }
                }, options || {})
            };

            // Destroy existing chart if it exists
            if (this.charts[canvasId]) {
                this.charts[canvasId].destroy();
            }

            this.charts[canvasId] = new Chart(ctx, defaultOptions);
            return this.charts[canvasId];
        },

        /**
         * Create bar chart
         */
        createBarChart: function(canvasId, data, options) {
            var ctx = document.getElementById(canvasId);
            if (!ctx) return null;

            var defaultOptions = {
                type: 'bar',
                data: data,
                options: $.extend(true, {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: this.formatTooltipLabel
                            }
                        }
                    },
                    scales: {
                        x: {
                            display: true,
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            display: true,
                            ticks: {
                                callback: this.formatCurrency
                            }
                        }
                    },
                    animation: {
                        duration: 750,
                        easing: 'easeInOutQuart'
                    }
                }, options || {})
            };

            // Destroy existing chart if it exists
            if (this.charts[canvasId]) {
                this.charts[canvasId].destroy();
            }

            this.charts[canvasId] = new Chart(ctx, defaultOptions);
            return this.charts[canvasId];
        },

        /**
         * Create pie/doughnut chart
         */
        createDoughnutChart: function(canvasId, data, options) {
            var ctx = document.getElementById(canvasId);
            if (!ctx) return null;

            var defaultOptions = {
                type: 'doughnut',
                data: data,
                options: $.extend(true, {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'right'
                        },
                        tooltip: {
                            callbacks: {
                                label: this.formatTooltipLabel
                            }
                        }
                    },
                    animation: {
                        animateScale: true,
                        animateRotate: true,
                        duration: 750,
                        easing: 'easeInOutQuart'
                    }
                }, options || {})
            };

            // Destroy existing chart if it exists
            if (this.charts[canvasId]) {
                this.charts[canvasId].destroy();
            }

            this.charts[canvasId] = new Chart(ctx, defaultOptions);
            return this.charts[canvasId];
        },

        /**
         * Create area chart
         */
        createAreaChart: function(canvasId, data, options) {
            // Modify data to have fill property
            if (data.datasets) {
                data.datasets.forEach(function(dataset) {
                    dataset.fill = true;
                    if (!dataset.backgroundColor && dataset.borderColor) {
                        dataset.backgroundColor = WCARCharts.hexToRgba(dataset.borderColor, 0.1);
                    }
                });
            }

            return this.createLineChart(canvasId, data, options);
        },

        /**
         * Render sales chart
         */
        renderSalesChart: function(canvasId, data, type) {
            type = type || 'line';

            switch(type) {
                case 'bar':
                    return this.createBarChart(canvasId, data);
                case 'area':
                    return this.createAreaChart(canvasId, data);
                default:
                    return this.createLineChart(canvasId, data);
            }
        },

        /**
         * Render hourly sales chart
         */
        renderHourlySales: function(canvasId, data) {
            var chartData = {
                labels: [],
                datasets: [{
                    label: 'Sales',
                    data: [],
                    borderColor: this.defaultColors.primary,
                    backgroundColor: this.hexToRgba(this.defaultColors.primary, 0.1),
                    tension: 0.4,
                    fill: true
                }]
            };

            // Process hourly data
            for (var i = 0; i < 24; i++) {
                var hourData = data.find(function(item) {
                    return parseInt(item.hour) === i;
                });

                chartData.labels.push(i + ':00');
                chartData.datasets[0].data.push(hourData ? parseFloat(hourData.total) : 0);
            }

            return this.createAreaChart(canvasId, chartData, {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            });
        },

        /**
         * Render top products chart
         */
        renderTopProductsChart: function(canvasId, data) {
            var chartData = {
                labels: [],
                datasets: [{
                    label: 'Revenue',
                    data: [],
                    backgroundColor: [],
                    borderWidth: 1
                }]
            };

            // Process product data
            data.slice(0, 5).forEach(function(product, index) {
                chartData.labels.push(product.product_name);
                chartData.datasets[0].data.push(parseFloat(product.revenue));
                chartData.datasets[0].backgroundColor.push(
                    WCARCharts.getColorFromPalette(index)
                );
            });

            return this.createDoughnutChart(canvasId, chartData);
        },

        /**
         * Render doughnut chart
         */
        renderDoughnutChart: function(canvasId, data) {
            return this.createDoughnutChart(canvasId, data);
        },

        /**
         * Update chart type
         */
        updateChartType: function(canvasId, newType) {
            var chart = this.charts[canvasId];
            if (!chart) return;

            var data = chart.data;
            chart.destroy();

            switch(newType) {
                case 'bar':
                    this.createBarChart(canvasId, data);
                    break;
                case 'area':
                    this.createAreaChart(canvasId, data);
                    break;
                case 'line':
                default:
                    this.createLineChart(canvasId, data);
                    break;
            }
        },

        /**
         * Export chart as image
         */
        exportChart: function(canvasId) {
            var chart = this.charts[canvasId];
            if (!chart) return;

            var canvas = document.getElementById(canvasId);
            var url = canvas.toDataURL('image/png');

            // Create download link
            var a = document.createElement('a');
            a.href = url;
            a.download = 'chart_' + Date.now() + '.png';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        },

        /**
         * Initialize widget charts
         */
        initWidgetCharts: function(widgetId) {
            var $widget = $('.wcar-widget[data-widget-id="' + widgetId + '"]');

            // Reinitialize any charts in the widget
            $widget.find('canvas').each(function() {
                var canvasId = $(this).attr('id');
                var chartType = $(this).data('chart-type') || 'line';

                // Get chart data from script tag or data attribute
                var dataScript = $(this).next('script[type="application/json"]');
                if (dataScript.length) {
                    var data = JSON.parse(dataScript.text());
                    WCARCharts.renderSalesChart(canvasId, data, chartType);
                }
            });
        },

        /**
         * Format currency
         */
        formatCurrency: function(value) {
            if (typeof wcar_dashboard_vars !== 'undefined') {
                var formatted = parseFloat(value).toFixed(wcar_dashboard_vars.decimals);
                var parts = formatted.split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, wcar_dashboard_vars.thousand_separator);
                formatted = parts.join(wcar_dashboard_vars.decimal_separator);

                var format = wcar_dashboard_vars.price_format;
                formatted = format.replace('%1$s', wcar_dashboard_vars.currency_symbol)
                                 .replace('%2$s', formatted);
                return formatted;
            }
            return '$' + value.toFixed(2);
        },

        /**
         * Format tooltip label
         */
        formatTooltipLabel: function(context) {
            var label = context.dataset.label || '';

            if (label) {
                label += ': ';
            }

            if (context.parsed.y !== null) {
                label += WCARCharts.formatCurrency(context.parsed.y);
            }

            return label;
        },

        /**
         * Get color from palette
         */
        getColorFromPalette: function(index) {
            var colors = Object.values(this.defaultColors);
            return colors[index % colors.length];
        },

        /**
         * Convert hex to rgba
         */
        hexToRgba: function(hex, alpha) {
            var r = parseInt(hex.slice(1, 3), 16);
            var g = parseInt(hex.slice(3, 5), 16);
            var b = parseInt(hex.slice(5, 7), 16);

            return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
        },

        /**
         * Update chart data
         */
        updateChartData: function(canvasId, newData) {
            var chart = this.charts[canvasId];
            if (!chart) return;

            chart.data = newData;
            chart.update();
        },

        /**
         * Destroy chart
         */
        destroyChart: function(canvasId) {
            if (this.charts[canvasId]) {
                this.charts[canvasId].destroy();
                delete this.charts[canvasId];
            }
        },

        /**
         * Destroy all charts
         */
        destroyAllCharts: function() {
            for (var canvasId in this.charts) {
                if (this.charts.hasOwnProperty(canvasId)) {
                    this.destroyChart(canvasId);
                }
            }
        },

        /**
         * Initialize sales chart
         */
        initSalesChart: function() {
            // This would be initialized with actual data passed from PHP
            // For now, it's a placeholder
        },

        /**
         * Initialize hourly sales chart
         */
        initHourlySalesChart: function() {
            // This would be initialized with actual data passed from PHP
            // For now, it's a placeholder
        },

        /**
         * Initialize customer segments chart
         */
        initCustomerSegmentsChart: function() {
            // This would be initialized with actual data passed from PHP
            // For now, it's a placeholder
        },

        /**
         * Initialize top products chart
         */
        initTopProductsChart: function() {
            // This would be initialized with actual data passed from PHP
            // For now, it's a placeholder
        },

        /**
         * Resize charts on window resize
         */
        handleResize: function() {
            for (var canvasId in this.charts) {
                if (this.charts.hasOwnProperty(canvasId)) {
                    this.charts[canvasId].resize();
                }
            }
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        if (typeof Chart !== 'undefined') {
            WCARCharts.init();
        }
    });

    // Handle window resize
    $(window).on('resize', function() {
        WCARCharts.handleResize();
    });

    // Make charts object globally accessible
    window.wcarCharts = WCARCharts;

})(jQuery);